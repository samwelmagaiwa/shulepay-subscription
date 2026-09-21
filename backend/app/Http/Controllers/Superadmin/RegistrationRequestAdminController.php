<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\SchoolRegistrationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Superadmin management of school registration requests.
 */
final class RegistrationRequestAdminController extends Controller
{
    /**
     * GET /superadmin/registration-requests
     */
    public function index(Request $request): JsonResponse
    {
        $query = SchoolRegistrationRequest::with(['reviewer:id,name', 'school:id,name,slug'])
            ->orderByRaw("FIELD(status,'pending','approved','rejected')")
            ->orderByDesc('created_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('school_name', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")
                    ->orWhere('contact_phone', 'like', "%{$search}%");
            });
        }

        return response()->json(['data' => $query->get()->map(fn ($r) => $this->format($r))]);
    }

    /**
     * POST /superadmin/registration-requests/{request}/approve
     * Mark as approved (superadmin will then provision manually).
     */
    public function approve(Request $request, SchoolRegistrationRequest $registrationRequest): JsonResponse
    {
        $data = $request->validate(['review_notes' => 'nullable|string|max:500']);

        $registrationRequest->update([
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_notes' => $data['review_notes'] ?? null,
        ]);

        return response()->json(['data' => $this->format($registrationRequest->fresh(['reviewer', 'school']))]);
    }

    /**
     * POST /superadmin/registration-requests/{request}/reject
     */
    public function reject(Request $request, SchoolRegistrationRequest $registrationRequest): JsonResponse
    {
        $data = $request->validate(['review_notes' => 'nullable|string|max:500']);

        $registrationRequest->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_notes' => $data['review_notes'] ?? null,
        ]);

        return response()->json(['data' => $this->format($registrationRequest->fresh(['reviewer', 'school']))]);
    }

    private function format(SchoolRegistrationRequest $r): array
    {
        return [
            'id' => $r->id,
            'reference' => 'REQ-'.str_pad($r->id, 5, '0', STR_PAD_LEFT),
            'school_name' => $r->school_name,
            'school_level' => $r->school_level,
            'contact_name' => $r->contact_name,
            'contact_phone' => $r->contact_phone,
            'contact_email' => $r->contact_email,
            'contact_role' => $r->contact_role,
            'region' => $r->region,
            'district' => $r->district,
            'address' => $r->address,
            'approx_students' => $r->approx_students,
            'preferred_plan' => $r->preferred_plan,
            'notes' => $r->notes,
            'status' => $r->status,
            'reviewer' => $r->reviewer?->name,
            'review_notes' => $r->review_notes,
            'reviewed_at' => $r->reviewed_at?->toDateTimeString(),
            'school' => $r->school ? ['id' => $r->school->id, 'name' => $r->school->name] : null,
            'created_at' => $r->created_at->toDateTimeString(),
        ];
    }
}
