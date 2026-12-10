<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table): void {
            $table->enum('sumber_do', ['perusahaan_pengirim', 'internal_pjl'])->default('perusahaan_pengirim');
            $table->string('lokasi_pickup_depo', 200)->nullable();
            $table->string('kota_tujuan', 150)->nullable();
            $table->string('no_do_perusahaan', 100)->nullable();
            $table->string('file_do_perusahaan', 255)->nullable();
            $table->string('nama_kapal', 120)->nullable();
            $table->date('tgl_tiba')->nullable();
            $table->string('no_bl', 100)->nullable();
            $table->string('no_aju', 100)->nullable();
            $table->string('party_kontainer', 50)->nullable();
            $table->unsignedInteger('qty_packages')->nullable();
            $table->decimal('qty_metric_ton', 10, 2)->nullable();
        });

        Schema::table('trips', function (Blueprint $table): void {
            $table->string('no_surat_jalan_pjl', 50)->nullable()->unique();
            $table->string('file_sj_pjl_pdf', 255)->nullable();
            $table->enum('status_sj_pjl', ['draft', 'terbit_ke_supir', 'selesai_ttd'])->default('draft');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->dropUnique(['no_surat_jalan_pjl']);
            $table->dropColumn(['no_surat_jalan_pjl', 'file_sj_pjl_pdf', 'status_sj_pjl']);
        });

        Schema::table('delivery_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'sumber_do', 'lokasi_pickup_depo', 'kota_tujuan', 'no_do_perusahaan', 'file_do_perusahaan', 'nama_kapal', 'tgl_tiba',
                'no_bl', 'no_aju', 'party_kontainer', 'qty_packages', 'qty_metric_ton',
            ]);
        });
    }
};
