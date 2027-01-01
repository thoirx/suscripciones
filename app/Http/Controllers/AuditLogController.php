<?php

namespace App\Http\Controllers;

use App\Services\AccessAudit;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Limita el historial administrativo y su descarga a la misma proyección de lectura. */
final class AuditLogController extends Controller
{
    public function index(Request $request, AccessAudit $audit): Response
    {
        $filters = $this->filters($request);
        $events = $audit->eventRows($filters['q'] ?? '', $filters['type'] ?? null)
            ->paginate(10)->appends($filters)->through(fn (object $event) => $audit->presentEvent($event));

        return response()->view('admin.audit', ['events'=>$events, 'types'=>AccessAudit::types(), 'filters'=>$filters])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Conserva los filtros y el orden del listado sin limitar la descarga a la página actual. */
    public function export(Request $request, AccessAudit $audit): StreamedResponse
    {
        $filters = $this->filters($request);

        return response()->streamDownload(static function () use ($audit, $filters): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('admin_audit.utc'), __('admin_audit.type'), __('admin_audit.event'),
                __('admin_audit.actor'), __('admin_audit.result')], ';', escape: '', eol: "\r\n");
            foreach ($audit->eventRows($filters['q'] ?? '', $filters['type'] ?? null)->cursor() as $row) {
                $event = $audit->presentEvent($row);
                fputcsv($out, array_map(Csv::spreadsheetText(...), [
                    $event['date']->toIso8601ZuluString(), __('admin_audit.types.'.$event['type']),
                    $event['title'], $event['actor'], $event['result'],
                ]), ';', escape: '', eol: "\r\n");
            }
            fclose($out);
        }, 'zanevspace-auditoria.csv', [
            'Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(AccessAudit::types())],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return collect($data)->only(['q', 'type'])->filter(fn ($value) => $value !== null && $value !== '')->all();
    }
}
