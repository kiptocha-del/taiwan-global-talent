<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CertificateIssuer
{
    /**
     * Seconds a caller waits for another issue of the same certificate to finish.
     */
    private const WAIT_SECONDS = 60;

    /**
     * Seconds the lock is held before it is released automatically.
     */
    private const LOCK_SECONDS = 120;

    public function __construct(private PDFGeneratorService $generator) {}

    /**
     * Return the student's certificate for the module, generating it on first request.
     *
     * The background job and the download button both come through here, so a
     * student only ever gets one certificate and one PDF per module.
     */
    public function issueFor(User $user, Module $module): Certificate
    {
        return Cache::lock("certificate:{$user->id}:{$module->id}", self::LOCK_SECONDS)
            ->block(self::WAIT_SECONDS, function () use ($user, $module): Certificate {
                $existing = Certificate::query()
                    ->where('user_id', $user->id)
                    ->where('module_id', $module->id)
                    ->first();

                if ($existing) {
                    return $existing;
                }

                // The uuid and code are fixed before rendering because both are printed on the PDF.
                $certificate = new Certificate([
                    'uuid' => (string) Str::uuid(),
                    'certificate_code' => 'CERT-'.strtoupper(Str::random(12)),
                    'user_id' => $user->id,
                    'module_id' => $module->id,
                    'issued_at' => now(),
                ]);
                $certificate->setRelation('user', $user);
                $certificate->setRelation('module', $module);

                $certificate->pdf_path = $this->generator->generate($certificate);
                $certificate->save();

                Enrollment::query()
                    ->where('user_id', $user->id)
                    ->where('module_id', $module->id)
                    ->update(['certificate_path' => $certificate->pdf_path]);

                return $certificate;
            });
    }
}
