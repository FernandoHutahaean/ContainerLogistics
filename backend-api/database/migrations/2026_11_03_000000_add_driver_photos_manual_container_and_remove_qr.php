<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->string('profile_photo_path')->nullable();
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dateTime('container_number_confirmed_at')->nullable();
        });

        Schema::dropIfExists('qr_verifications');

        Schema::table('containers', function (Blueprint $table) {
            $table->dropUnique(['qr_token_hash']);
            $table->dropColumn('qr_token_hash');
        });
    }

    public function down(): void
    {
        throw new LogicException('This migration removes QR credential storage. Rollback is disabled to prevent restoring QR operations.');
    }
};
