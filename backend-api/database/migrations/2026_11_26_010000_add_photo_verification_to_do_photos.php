<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('do_photos', function (Blueprint $table): void {
            if (! Schema::hasColumn('do_photos', 'status_verifikasi')) {
                $table->enum('status_verifikasi', ['menunggu', 'terverifikasi', 'ditolak'])->default('menunggu')->index();
            }
            if (! Schema::hasColumn('do_photos', 'catatan_penolakan')) {
                $table->text('catatan_penolakan')->nullable();
            }
        });

        DB::table('do_photos')->whereNotNull('verified_at')->update(['status_verifikasi' => 'terverifikasi']);
    }

    public function down(): void
    {
        throw new LogicException('Photo review history is retained to protect operational audit data.');
    }
};