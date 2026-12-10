<?php

use App\Enums\AccountStatus;
use App\Enums\PhotoStage;
use App\Enums\Role;
use App\Enums\UnitStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $allowed = [
            ['users', 'role', Role::values()],
            ['users', 'status', array_column(AccountStatus::cases(), 'value')],
            ['drivers', 'status_tugas', ['standby', 'bertugas', 'nonaktif']],
            ['units', 'status', array_column(UnitStatus::cases(), 'value')],
            ['delivery_orders', 'ukuran_kontainer', ['20ft', '40ft']],
            ['do_photos', 'tahap_foto', PhotoStage::values()],
            ['maintenance_details', 'kategori', ['sparepart', 'jasa']],
            ['invoices', 'status_pembayaran', ['belum_dibayar', 'lunas']],
        ];

        foreach ($allowed as [$table, $column, $values]) {
            $unexpected = DB::table($table)->whereNotIn($column, $values)->orWhereNull($column)->distinct()->pluck($column);
            if ($unexpected->isNotEmpty()) {
                throw new RuntimeException('Nilai '.$table.'.'.$column.' di luar ENUM baku: '.$unexpected->implode(', '));
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', Role::values())->default(Role::Supir->value)->change();
            $table->enum('status', array_column(AccountStatus::cases(), 'value'))->default(AccountStatus::Pending->value)->change();
        });
        Schema::table('drivers', fn (Blueprint $table) => $table->enum('status_tugas', ['standby', 'bertugas', 'nonaktif'])->default('standby')->change());
        Schema::table('units', fn (Blueprint $table) => $table->enum('status', array_column(UnitStatus::cases(), 'value'))->default(UnitStatus::Available->value)->change());
        Schema::table('delivery_orders', fn (Blueprint $table) => $table->enum('ukuran_kontainer', ['20ft', '40ft'])->default('40ft')->change());
        Schema::table('do_photos', fn (Blueprint $table) => $table->enum('tahap_foto', PhotoStage::values())->change());
        Schema::table('maintenance_details', fn (Blueprint $table) => $table->enum('kategori', ['sparepart', 'jasa'])->change());
        Schema::table('invoices', fn (Blueprint $table) => $table->enum('status_pembayaran', ['belum_dibayar', 'lunas'])->default('belum_dibayar')->change());
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 24)->default('supir')->change();
            $table->string('status', 16)->default('pending')->change();
        });
        Schema::table('drivers', fn (Blueprint $table) => $table->string('status_tugas', 16)->default('standby')->change());
        Schema::table('units', fn (Blueprint $table) => $table->string('status', 24)->default('tersedia')->change());
        Schema::table('delivery_orders', fn (Blueprint $table) => $table->string('ukuran_kontainer', 10)->default('40ft')->change());
        Schema::table('do_photos', fn (Blueprint $table) => $table->string('tahap_foto', 24)->change());
        Schema::table('maintenance_details', fn (Blueprint $table) => $table->string('kategori', 20)->change());
        Schema::table('invoices', fn (Blueprint $table) => $table->string('status_pembayaran', 20)->default('belum_dibayar')->change());
    }
};
