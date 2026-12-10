<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class DocumentNumber
{
    public function next(string $type): string
    {
        $period = now('UTC')->format('Y');
        $table = match ($type) {
            'DO' => 'delivery_orders',
            'INV' => 'invoices',
            'SRV' => 'maintenances',
            'TRP', 'SJ-PJL' => 'trips',
            default => throw new \InvalidArgumentException('Jenis nomor dokumen tidak dikenal.'),
        };
        $numberColumn = $type === 'SJ-PJL' ? 'no_surat_jalan_pjl' : 'number';
        DB::table('document_sequences')->insertOrIgnore([
            'type' => $type,
            'period' => $period,
            'last_number' => 0,
        ]);

        $sequence = DB::table('document_sequences')
            ->where('type', $type)
            ->where('period', $period)
            ->lockForUpdate()
            ->first();

        $pattern = '/^'.preg_quote($type, '/').'-'.$period.'-(\d+)$/';
        $existingMaximum = DB::table($table)->where($numberColumn, 'like', $type.'-'.$period.'-%')->pluck($numberColumn)
            ->reduce(function (int $maximum, string $number) use ($pattern): int {
                return preg_match($pattern, $number, $matches) ? max($maximum, (int) $matches[1]) : $maximum;
            }, 0);
        $next = max((int) $sequence->last_number, $existingMaximum) + 1;
        DB::table('document_sequences')->where('id', $sequence->id)->update(['last_number' => $next]);

        return sprintf('%s-%s-%04d', $type, $period, $next);
    }
}
