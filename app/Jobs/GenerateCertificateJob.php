<?php

namespace App\Jobs;

use App\Models\Module;
use App\Models\User;
use App\Services\CertificateIssuer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateCertificateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $user;

    public $module;

    // Generous timeout: the Google API round trip can be slow
    public $timeout = 120;

    public function __construct(User $user, Module $module)
    {
        $this->user = $user;
        $this->module = $module;
    }

    public function handle(CertificateIssuer $issuer): void
    {
        try {
            $issuer->issueFor($this->user, $this->module);
        } catch (\Throwable $e) {
            Log::error("Certificate generation failed for user {$this->user->id}: ".$e->getMessage());
        }
    }
}
