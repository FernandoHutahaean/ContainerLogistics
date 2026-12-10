<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportExport;
use App\Models\ReportExport;
use App\Support\ApiException;
use App\Support\Idempotency;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReportExportController extends Controller
{
    public function store(Request $request, Idempotency $idempotency)
    {
        $input = $request->validate([
            'report_type' => ['required', 'in:operations,receivables'],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:assigned,accepted,in_transit,arrived,completed,cancelled,failed'],
        ]);
        $allowed = ['super_admin', 'admin'];
        if (! in_array($request->user()->role, $allowed, true)) {
            throw new ApiException('Role akun tidak dapat mengekspor laporan ini.', 'FORBIDDEN', 403);
        }
        if (CarbonImmutable::parse($input['date_from'])->diffInDays(CarbonImmutable::parse($input['date_to'])) > 366) {
            throw new ApiException('Rentang ekspor maksimal 366 hari.', 'REPORT_PERIOD_TOO_LONG', 422);
        }
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key)) {
            throw new ApiException('Header Idempotency-Key wajib berupa UUID.', 'IDEMPOTENCY_KEY_REQUIRED', 422);
        }

        [$status, $body] = $idempotency->run($request->user(), 'reports.export', $key, $input, function () use ($request, $input) {
            $export = ReportExport::create([
                'user_id' => $request->user()->id,
                'report_type' => $input['report_type'],
                'filters' => array_filter($input, fn ($value) => $value !== null),
                'status' => 'queued',
                'expires_at' => now()->addDays(7),
            ]);
            GenerateReportExport::dispatch($export->id)->afterCommit();
            return [202, ['data' => $this->present($export)]];
        });

        return response()->json($body, $status);
    }

    public function show(Request $request, ReportExport $export)
    {
        $this->authorizeOwner($request, $export);
        return response()->json(['data' => $this->present($export->fresh())]);
    }

    public function download(Request $request, ReportExport $export)
    {
        $this->authorizeOwner($request, $export);
        abort_unless($export->status === 'completed' && $export->expires_at->isFuture()
            && $export->private_path && Storage::disk('local')->exists($export->private_path), 404);

        return response()->download(Storage::disk('local')->path($export->private_path), 'laporan-'.$export->report_type.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeOwner(Request $request, ReportExport $export): void
    {
        abort_unless($export->user_id === $request->user()->id, 404);
    }

    private function present(ReportExport $export): array
    {
        return [
            'id' => $export->id,
            'report_type' => $export->report_type,
            'status' => $export->status,
            'filters' => $export->filters,
            'failure_message' => $export->failure_message,
            'created_at' => $export->created_at?->toISOString(),
            'expires_at' => $export->expires_at->toISOString(),
            'download_url' => $export->status === 'completed' && $export->expires_at->isFuture()
                ? route('api.exports.download', $export)
                : null,
        ];
    }
}
