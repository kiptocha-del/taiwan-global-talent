<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class CertificateVerificationController extends Controller
{
    /**
     * Public page behind the QR code: confirms a certificate is genuine.
     */
    public function __invoke(Request $request, string $uuid): Response
    {
        $certificate = Str::isUuid($uuid)
            ? Certificate::query()->with(['user', 'module.category'])->where('uuid', $uuid)->first()
            : null;

        $response = Inertia::render('Certificate/Verify', [
            'certificate' => $certificate ? [
                'code' => $certificate->certificate_code,
                'name' => $certificate->user->name,
                'module' => $certificate->module->title,
                'course' => $certificate->module->category?->name,
                'level' => $certificate->module->level,
                'issued_at' => $certificate->issued_at->toDateString(),
            ] : null,
        ])->toResponse($request);

        return $response->setStatusCode($certificate ? 200 : 404);
    }
}
