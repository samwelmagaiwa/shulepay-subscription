<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\TenancyManager;
use App\Support\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/private-file — sends a private upload. An <img> cannot say which school it belongs to, so the signed
 * address does; the session cookie then has to belong to the very person the address was made for.
 */
class PrivateFileController extends Controller
{
    public function __construct(private readonly TenancyManager $tenancy) {}

    public function __invoke(Request $request): StreamedResponse
    {
        // The signature covers every parameter, so none of them can be changed.
        abort_unless($request->hasValidRelativeSignature(), 403);

        $path = (string) $request->query('path');
        abort_unless(PrivateFiles::isAllowed($path), 404);
        $this->authorizeViewer($request);

        $disk = PrivateFiles::diskFor($path);
        abort_unless($disk, 404);

        $headers = [
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ];
        // Opened as a page, an uploaded file runs nothing. (Not for PDFs: Chrome will not show a PDF in a sandbox.)
        if (! str_ends_with(strtolower($path), '.pdf')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox";
        }

        return Storage::disk($disk)->response($path, null, $headers);
    }

    private function authorizeViewer(Request $request): void
    {
        $school = $request->filled('school') ? School::findOrFail($request->integer('school')) : null;
        $own = $request->boolean('own');
        abort_if($own && ! $school, 403);

        if ($own) {
            $this->tenancy->initialize($school);
        }

        try {
            // Anything resolved before the right database was chosen is discarded.
            auth()->forgetGuards();
            $user = auth('sanctum')->user();
            abort_unless($user && (int) $user->getAuthIdentifier() === $request->integer('by'), 401);
            abort_unless($user->is_active, 403);
            // A central account may have lost the school since the address was made.
            abort_unless($own || ! $school || $user->canAccessSchool((int) $school->id), 403);
        } finally {
            if ($own) {
                $this->tenancy->end();
            }
        }
    }
}
