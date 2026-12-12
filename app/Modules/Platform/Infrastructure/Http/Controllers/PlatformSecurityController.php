<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Models\Platform\PlatformIncident;
use App\Models\Student\AcademicAudit;
use App\Modules\Platform\Application\PlatformIncidents;
use App\Modules\Platform\Application\SecurityCenter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Centre de sécurité : connexions, événements, audit scellé et incidents ; export CSV audité. */
final class PlatformSecurityController
{
    public function index(Request $request, SecurityCenter $center)
    {
        $filters = $center->filters($request->query());

        return Inertia::render('dashboard/platform/Security', [
            'filters' => $filters,
            'rows' => $center->page($filters),
            'summary' => $center->summary(),
            'choices' => $center->choices(),
            'incidents' => PlatformIncident::with(['acknowledger:id,first_name,last_name', 'resolver:id,first_name,last_name'])
                ->orderByRaw("case status when 'open' then 0 when 'acknowledged' then 1 else 2 end")->latest('last_seen_at')->limit(30)->get()
                ->map(fn (PlatformIncident $incident) => [
                    'id' => $incident->id, 'title' => $incident->title, 'severity' => $incident->severity, 'status' => $incident->status,
                    'source' => $incident->source, 'occurrences' => $incident->occurrences, 'notes' => $incident->notes,
                    'opened_at' => $incident->opened_at->toIso8601String(), 'last_seen_at' => $incident->last_seen_at->toIso8601String(),
                    'handled_by' => ($incident->resolver ?? $incident->acknowledger)?->full_name,
                ]),
            'retentionMonths' => (int) config('security.monitoring.retention_months'),
        ]);
    }

    public function export(Request $request, SecurityCenter $center): StreamedResponse
    {
        $data = $request->validate([
            'full' => 'boolean',
            'reason' => ['nullable', 'string', 'max:500', Rule::requiredIf($request->boolean('full')), 'min:8'],
        ]);
        $filters = $center->filters($request->input());
        $full = (bool) ($data['full'] ?? false);
        $audit = $filters['tab'] === 'audit';
        $query = ($audit ? $center->auditQuery($filters) : $center->eventQuery($filters))->limit(SecurityCenter::EXPORT_LIMIT);
        $total = (clone $query)->count();

        AcademicAudit::create([
            'actor_id' => $request->user()->id, 'action' => $full ? 'platform_security_exported_full' : 'platform_security_exported',
            'entity_type' => $audit ? 'academic_audits' : 'security_events', 'entity_id' => 0,
            'reason' => $data['reason'] ?? 'Export avec adresses IP masquées.', 'data' => ['filters' => $filters, 'rows' => $total, 'full_ip' => $full],
        ]);

        $name = 'usk-'.($audit ? 'audit' : ($filters['tab'] === 'logins' ? 'connexions' : 'evenements')).'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query, $audit, $full) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $audit ? ['id', 'date', 'action', 'compte', 'objet', 'motif'] : ['id', 'date', 'événement', 'gravité', 'compte', 'adresse IP', 'requête', 'navigateur'], ';');
            foreach ($query->cursor() as $row) {
                $date = Carbon::parse($row->created_at)->toIso8601String();
                fputcsv($out, array_map([self::class, 'cell'], $audit
                    ? [$row->id, $date, $row->action, $row->actor_email ?? 'Système', $row->entity_type.' #'.$row->entity_id, $row->reason]
                    : [$row->id, $date, $row->event, $row->severity, $row->user_email ?? $row->identifier, $full ? $row->ip : SecurityCenter::maskIp($row->ip),
                        trim(($row->method ?? '').' '.($row->path ?? '')), $row->user_agent]), ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function incident(Request $request, PlatformIncident $incident, PlatformIncidents $incidents)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([PlatformIncidents::ACKNOWLEDGED, PlatformIncidents::RESOLVED])],
            'note' => 'required|string|min:8|max:1000',
        ]);
        $incidents->transition($incident, $data['status'], $data['note'], $request->user());

        return back(303)->with('success', $data['status'] === PlatformIncidents::RESOLVED ? 'Incident résolu.' : 'Incident pris en charge.');
    }

    /** Neutralise les formules dans un tableur (=, +, -, @ en tête de cellule). */
    private static function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
