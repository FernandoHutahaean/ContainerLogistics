<?php

namespace App\Jobs;

use App\Http\Controllers\Api\V1\ReportController;
use App\Models\ReportExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;

class GenerateReportExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $exportId) {}

    public function handle(ReportController $reports): void
    {
        $export = ReportExport::query()->whereKey($this->exportId)->whereIn('status', ['queued', 'processing'])->first();
        if (! $export) {
            return;
        }
        $export->update(['status' => 'processing']);

        $request = Request::create('/api/v1/reports/'.$export->report_type, 'GET', [
            ...$export->filters,
            'format' => 'csv',
        ]);
        $request->setUserResolver(fn () => $export->user);
        $response = $export->report_type === 'operations'
            ? $reports->operations($request)
            : $reports->receivables($request, app(\App\Services\InvoiceService::class));

        ob_start();
        try {
            $response->sendContent();
            $contents = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        $path = 'exports/report-'.$export->id.'.csv';
        Storage::disk('local')->put($path, $contents);
        $saved = ReportExport::query()->whereKey($export->id)->where('status', 'processing')
            ->where('expires_at', '>', now())->update(['status' => 'completed', 'private_path' => $path]);
        if (! $saved) {
            Storage::disk('local')->delete($path);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        ReportExport::query()->whereKey($this->exportId)->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed',
            'failure_message' => 'Ekspor gagal diproses. Silakan buat permintaan baru.',
        ]);
    }
}
