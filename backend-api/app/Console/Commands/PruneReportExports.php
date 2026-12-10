<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneReportExports extends Command
{
    protected $signature = 'report-exports:prune';

    protected $description = 'Prune expired private report exports';

    public function handle(): int
    {
        $now = now();
        $removed = 0;
        ReportExport::query()->where('expires_at', '<=', $now)->where('status', 'queued')->update([
            'status' => 'failed',
            'failure_message' => 'Ekspor kedaluwarsa sebelum sempat diproses.',
            'updated_at' => $now,
        ]);
        ReportExport::query()->where('expires_at', '<=', $now)
            ->whereIn('status', ['completed', 'failed', 'processing'])
            ->orderBy('id')->chunkById(100, function ($exports) use (&$removed): void {
                foreach ($exports as $export) {
                    $path = $export->private_path;
                    if ($path && str_starts_with($path, 'exports/')) {
                        Storage::disk('local')->delete($path);
                    }
                    $export->update(['status' => 'expired', 'private_path' => null]);
                    $removed++;
                }
            });
        return self::SUCCESS;
    }
}
