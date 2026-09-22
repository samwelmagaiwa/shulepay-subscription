<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\School;
use App\Models\User;
use App\Services\TenancyManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // Highest privilege wins when a user has multiple Spatie roles
    private const ROLE_PRIORITY = [
        'superadmin', 'admin', 'accountant',
        'head_teacher', 'headmaster', 'academic_pri', 'academic_sec',
        'teacher_pri', 'teacher_sec', 'teacher',
        'parent',
    ];

    private function primaryRole(User $user): string
    {
        $names = $user->getRoleNames()->all();
        foreach (self::ROLE_PRIORITY as $role) {
            if (in_array($role, $names)) {
                return $role;
            }
        }

        return $names[0] ?? 'unknown';
    }

    /** Public endpoint --" returns schools list for login dropdown */
    public function schools(): JsonResponse
    {
        $schools = School::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'level', 'settings']);

        return response()->json($schools->map(function ($school) {
            $branding = ($school->settings ?? [])['branding'] ?? [];
            $logoPath = $branding['logo_path'] ?? null;
            if ($logoPath) {
                $logoPath = preg_replace('#^public/#', '', $logoPath);
            }

            return [
                'id' => $school->id,
                'name' => $school->name,
                'slug' => $school->slug,
                'level' => $school->level instanceof \BackedEnum ? $school->level->value : $school->level,
                'branding' => [
                    'app_name' => $branding['app_name'] ?? $school->name,
                    'app_tagline' => $branding['app_tagline'] ?? null,
                    'logo_url' => $logoPath ? '/storage/'.$logoPath : null,
                ],
            ];
        }));
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'school_id' => 'nullable|integer|exists:schools,id,is_active,1',
        ]);

        // When a school is selected, staff users live in the tenant DB — switch to it
        // before Auth::attempt so credentials are checked against the right connection.
        $tenancy = app(TenancyManager::class);
        $school = null;

        if ($request->filled('school_id')) {
            $school = School::where('id', $request->school_id)
                ->where('is_active', true)
                ->where('is_provisioned', true)
                ->first();

            if ($school) {
                $tenancy->initialize($school);
            }
        }

        $foundUser = User::where('email', $request->email)->first();

        if (! Auth::attempt($request->only('email', 'password'))) {
            $this->recordLogin($foundUser?->id, $request, 'failed');

            throw ValidationException::withMessages([
                'email' => ['Barua pepe au neno la siri si sahihi.'],
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();
            $this->recordLogin($user->id, $request, 'failed');

            throw ValidationException::withMessages([
                'email' => ['Akaunti yako imezuiwa. Wasiliana na msimamizi.'],
            ]);
        }

        $this->recordLogin($user->id, $request, 'success');

        if ($user->{'2fa_enabled'}) {
            Auth::logout();

            return response()->json(['requires_2fa' => true, 'user_id' => $user->id]);
        }

        $token = $user->createToken('shulepay')->plainTextToken;

        $selectedSchoolId = $request->filled('school_id')
            ? (int) $request->school_id
            : $user->school_id ?? null;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $this->primaryRole($user),
                'school_id' => $selectedSchoolId,
                'permissions' => $user->effectivePermissions(),
                'accessible_school_ids' => $user->hasRole('superadmin') ? null : $user->allAccessibleSchoolIds(),
                'must_change_password' => (bool) $user->must_change_password,
            ],
        ]);
    }

    private function recordLogin(?int $userId, Request $request, string $status): void
    {
        LoginHistory::create([
            'user_id' => $userId,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => $status,
            'attempted_at' => now(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Umefanikiwa kutoka.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('school');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $this->primaryRole($user),
            'school_id' => $user->school_id,
            'school' => $user->school?->only(['id', 'name', 'level']),
            'permissions' => $user->effectivePermissions(),
            'accessible_school_ids' => $user->hasRole('superadmin') ? null : $user->allAccessibleSchoolIds(),
            'must_change_password' => (bool) $user->must_change_password,
        ]);
    }
}
