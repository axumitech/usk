<?php

namespace App\Http\Middleware;

use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Support\Antivirus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lot F : tout fichier téléversé passe par ClamAV avant d'atteindre un contrôleur (preuves de paiement, pièces
 * d'admission, justificatifs, documents). Point de contrôle unique : les formulaires futurs sont couverts d'office.
 * Antivirus configuré mais injoignable : le dépôt est refusé (`fail_closed`) et l'équipe de sécurité alertée.
 */
final class ScanUploadedFiles
{
    public function __construct(private Antivirus $antivirus, private SecurityMonitor $monitor) {}

    public function handle(Request $request, Closure $next)
    {
        $files = Arr::dot($request->allFiles());
        if ($files === [] || ! $this->antivirus->enabled()) {
            return $next($request);
        }
        foreach ($files as $field => $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            try {
                $signature = $this->antivirus->scan($file->getRealPath());
            } catch (Throwable $exception) {
                $this->monitor->record('antivirus_unavailable', SecurityMonitor::CRITICAL, $request->user(), ['message' => $exception->getMessage()], request: $request);
                if (! config('security.antivirus.fail_closed', true)) {
                    continue;
                }
                throw ValidationException::withMessages([$field => 'Le contrôle antivirus est momentanément indisponible. Réessayez dans quelques minutes.']);
            }
            if ($signature !== null) {
                @unlink($file->getRealPath());
                $this->monitor->record('malware_blocked', SecurityMonitor::CRITICAL, $request->user(),
                    ['field' => $field, 'signature' => $signature, 'name' => mb_substr($file->getClientOriginalName(), 0, 120)], request: $request);
                throw ValidationException::withMessages([$field => 'Ce fichier a été refusé par le contrôle antivirus.']);
            }
        }

        return $next($request);
    }
}
