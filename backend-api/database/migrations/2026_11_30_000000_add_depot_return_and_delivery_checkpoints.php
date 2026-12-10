<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('delivery_orders', 'depo_kembali')) {
            Schema::table('delivery_orders', function (Blueprint $table): void {
                $table->string('depo_kembali', 150)->nullable();
            });
        }

        if (! Schema::hasTable('do_checkpoints')) {
            Schema::create('do_checkpoints', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
                $table->string('kode_checkpoint', 32);
                $table->string('lokasi', 180)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->dateTime('checked_in_at');
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['delivery_order_id', 'kode_checkpoint'], 'uq_do_checkpoint_code');
                $table->index(['delivery_order_id', 'checked_in_at'], 'idx_do_checkpoint_time');
            });
        }

        if (! Schema::hasColumn('do_photos', 'jenis_bukti')) {
            Schema::table('do_photos', fn (Blueprint $table) => $table->string('jenis_bukti', 32)->nullable());
        }

        DB::table('do_photos')->whereNull('jenis_bukti')->orderBy('id')->chunkById(200, function ($photos): void {
            foreach ($photos as $photo) {
                $kind = match ($photo->tahap_foto) {
                    'ambil_depo' => 'foto_kontainer',
                    'tiba_tujuan' => 'foto_segel',
                    'kembali_depo' => 'surat_jalan_ttd',
                    default => null,
                };
                if ($kind !== null) {
                    DB::table('do_photos')->where('id', $photo->id)->update(['jenis_bukti' => $kind]);
                }
            }
        });

        DB::table('delivery_orders')->where('status_mobile', 'dalam_perjalanan')->orderBy('id')->chunkById(200, function ($orders): void {
            foreach ($orders as $order) {
                $location = DB::table('gps_logs')->where('delivery_order_id', $order->id)->orderBy('recorded_at')->first();
                DB::table('do_checkpoints')->insertOrIgnore([
                    'delivery_order_id' => $order->id,
                    'kode_checkpoint' => 'CP1_BERANGKAT',
                    'latitude' => $location?->latitude,
                    'longitude' => $location?->longitude,
                    'checked_in_at' => $order->waktu_mulai_gps ?: $location?->recorded_at ?: now(),
                    'recorded_by' => DB::table('drivers')->where('id', $order->driver_id)->value('user_id'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('do_checkpoints');

        if (Schema::hasColumn('do_photos', 'jenis_bukti')) {
            Schema::table('do_photos', fn (Blueprint $table) => $table->dropColumn('jenis_bukti'));
        }

        if (Schema::hasColumn('delivery_orders', 'depo_kembali')) {
            Schema::table('delivery_orders', fn (Blueprint $table) => $table->dropColumn('depo_kembali'));
        }
    }
};
