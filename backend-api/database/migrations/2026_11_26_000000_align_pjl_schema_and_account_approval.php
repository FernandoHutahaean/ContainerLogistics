<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'no_hp')) $table->string('no_hp', 20)->nullable();
            if (! Schema::hasColumn('users', 'status')) $table->string('status', 16)->default('pending')->index('users_status_index');
            if (! Schema::hasColumn('users', 'approved_by')) $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            if (! Schema::hasColumn('users', 'approved_at')) $table->timestamp('approved_at')->nullable();
            if (! Schema::hasColumn('users', 'must_change_password')) $table->boolean('must_change_password')->default(false);
            if (! Schema::hasColumn('users', 'rejection_reason')) $table->text('rejection_reason')->nullable();
        });
        if (! Schema::hasIndex('users', 'idx_users_role_status')) {
            Schema::table('users', fn (Blueprint $table) => $table->index(['role', 'status'], 'idx_users_role_status'));
        }
        $this->mapLegacyRoles();
        $this->addDriverColumns();
        $this->addUnitColumns();
        $this->addCustomerColumns();
        $this->addDeliveryOrderColumns();
        $this->addMaintenanceColumns();
        $this->addInvoiceColumns();
        $this->createPhotoAndGpsTables();
        $this->backfillAliases();
        $this->normalizeLegacyContainerSizes();
    }

    private function mapLegacyRoles(): void
    {
        $roles = ['owner' => 'super_admin', 'super_admin' => 'super_admin', 'admin' => 'admin', 'dispatcher' => 'admin', 'finance' => 'admin', 'maintenance' => 'mekanik', 'mekanik' => 'mekanik', 'driver' => 'supir', 'supir' => 'supir'];
        DB::table('users')->orderBy('id')->chunkById(250, function ($users) use ($roles): void {
            foreach ($users as $user) {
                $oldRole = (string) $user->role;
                $known = array_key_exists($oldRole, $roles);
                $status = ! $known ? 'rejected' : ((bool) $user->is_active ? 'active' : 'pending');
                DB::table('users')->where('id', $user->id)->update([
                    'role' => $roles[$oldRole] ?? 'supir', 'status' => $status, 'is_active' => $status === 'active',
                ]);
            }
        });
    }

    private function addDriverColumns(): void
    {
        Schema::table('drivers', function (Blueprint $table): void {
            if (! Schema::hasColumn('drivers', 'nomor_sim')) $table->string('nomor_sim', 30)->nullable();
            if (! Schema::hasColumn('drivers', 'masa_berlaku_sim')) $table->date('masa_berlaku_sim')->nullable();
            if (! Schema::hasColumn('drivers', 'alamat')) $table->text('alamat')->nullable();
            if (! Schema::hasColumn('drivers', 'foto_profil')) $table->string('foto_profil')->nullable();
            if (! Schema::hasColumn('drivers', 'status_tugas')) $table->string('status_tugas', 16)->default('standby');
        });
        Schema::table('drivers', function (Blueprint $table): void {
            $table->string('employee_code', 30)->nullable()->change();
            $table->string('license_number', 64)->nullable()->change();
            $table->string('license_type', 20)->nullable()->change();
            $table->date('license_expires_at')->nullable()->change();
        });
    }

    private function addUnitColumns(): void
    {
        Schema::table('units', function (Blueprint $table): void {
            if (! Schema::hasColumn('units', 'kode_unit')) $table->string('kode_unit', 30)->nullable()->unique();
            if (! Schema::hasColumn('units', 'nomor_polisi')) $table->string('nomor_polisi', 20)->nullable()->unique();
            if (! Schema::hasColumn('units', 'merk')) $table->string('merk', 80)->nullable();
            if (! Schema::hasColumn('units', 'jenis_kendaraan')) $table->string('jenis_kendaraan', 80)->nullable();
            if (! Schema::hasColumn('units', 'tahun')) $table->unsignedSmallInteger('tahun')->nullable();
            if (! Schema::hasColumn('units', 'status')) $table->string('status', 24)->default('tersedia')->index('idx_units_status');
        });
    }

    private function addCustomerColumns(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'nama_perusahaan')) $table->string('nama_perusahaan', 180)->nullable();
            if (! Schema::hasColumn('customers', 'pic_name')) $table->string('pic_name', 120)->default('Belum diatur');
            if (! Schema::hasColumn('customers', 'no_telp')) $table->string('no_telp', 20)->nullable();
            if (! Schema::hasColumn('customers', 'alamat_penagihan')) $table->text('alamat_penagihan')->nullable();
            if (! Schema::hasColumn('customers', 'npwp')) $table->string('npwp', 25)->nullable();
        });
    }

    private function addDeliveryOrderColumns(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('delivery_orders', 'nomor_do')) $table->string('nomor_do', 40)->nullable()->unique();
            if (! Schema::hasColumn('delivery_orders', 'status_mobile')) $table->string('status_mobile', 24)->nullable()->index('delivery_orders_mobile_status_index');
            if (! Schema::hasColumn('delivery_orders', 'driver_id')) $table->foreignId('driver_id')->nullable()->constrained('drivers')->restrictOnDelete();
            if (! Schema::hasColumn('delivery_orders', 'unit_id')) $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            if (! Schema::hasColumn('delivery_orders', 'nomor_kontainer')) $table->string('nomor_kontainer', 15)->nullable();
            if (! Schema::hasColumn('delivery_orders', 'ukuran_kontainer')) $table->string('ukuran_kontainer', 10)->default('40ft');
            if (! Schema::hasColumn('delivery_orders', 'nomor_segel')) $table->string('nomor_segel', 40)->nullable();
            if (! Schema::hasColumn('delivery_orders', 'nomor_npe')) $table->string('nomor_npe', 40)->nullable();
            if (! Schema::hasColumn('delivery_orders', 'catatan_muatan')) $table->text('catatan_muatan')->nullable();
            if (! Schema::hasColumn('delivery_orders', 'lokasi_depo_asal')) $table->string('lokasi_depo_asal', 200)->nullable();
            if (! Schema::hasColumn('delivery_orders', 'lokasi_tujuan')) $table->string('lokasi_tujuan', 255)->nullable();
            if (! Schema::hasColumn('delivery_orders', 'tanggal_muat')) $table->date('tanggal_muat')->nullable();
            if (! Schema::hasColumn('delivery_orders', 'tarif_pengiriman')) $table->decimal('tarif_pengiriman', 15, 2)->default(0);
            if (! Schema::hasColumn('delivery_orders', 'waktu_mulai_gps')) $table->dateTime('waktu_mulai_gps')->nullable();
            if (! Schema::hasColumn('delivery_orders', 'waktu_selesai')) $table->dateTime('waktu_selesai')->nullable();
        });
        if (! Schema::hasIndex('delivery_orders', 'idx_do_status_tanggal')) {
            Schema::table('delivery_orders', fn (Blueprint $table) => $table->index(['status', 'order_date'], 'idx_do_status_tanggal'));
        }
        if (! Schema::hasIndex('delivery_orders', 'idx_do_driver_status')) {
            Schema::table('delivery_orders', fn (Blueprint $table) => $table->index(['driver_id', 'status'], 'idx_do_driver_status'));
        }
    }

    private function addMaintenanceColumns(): void
    {
        Schema::table('maintenances', function (Blueprint $table): void {
            if (! Schema::hasColumn('maintenances', 'kode_servis')) $table->string('kode_servis', 40)->nullable()->unique();
            if (! Schema::hasColumn('maintenances', 'mekanik_id')) $table->foreignId('mekanik_id')->nullable()->constrained('users')->restrictOnDelete();
            if (! Schema::hasColumn('maintenances', 'tanggal_masuk')) $table->date('tanggal_masuk')->nullable();
            if (! Schema::hasColumn('maintenances', 'tanggal_selesai')) $table->date('tanggal_selesai')->nullable();
            if (! Schema::hasColumn('maintenances', 'keluhan_kerusakan')) $table->text('keluhan_kerusakan')->nullable();
            if (! Schema::hasColumn('maintenances', 'total_biaya')) $table->decimal('total_biaya', 15, 2)->default(0);
            if (! Schema::hasColumn('maintenances', 'status_mobile')) $table->string('status_mobile', 24)->nullable()->index('maintenances_mobile_status_index');
        });
    }

    private function addInvoiceColumns(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'nomor_invoice')) $table->string('nomor_invoice', 40)->nullable()->unique();
            if (! Schema::hasColumn('invoices', 'customer_id')) $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            if (! Schema::hasColumn('invoices', 'tanggal_terbit')) $table->date('tanggal_terbit')->nullable();
            if (! Schema::hasColumn('invoices', 'jatuh_tempo')) $table->date('jatuh_tempo')->nullable();
            if (! Schema::hasColumn('invoices', 'total_tagihan')) $table->decimal('total_tagihan', 15, 2)->default(0);
            if (! Schema::hasColumn('invoices', 'status_pembayaran')) $table->string('status_pembayaran', 20)->default('belum_dibayar');
        });
    }

    private function createPhotoAndGpsTables(): void
    {
        if (! Schema::hasTable('do_photos')) {
            Schema::create('do_photos', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
                $table->string('tahap_foto', 24);
                $table->string('file_path');
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->dateTime('uploaded_at');
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('verified_at')->nullable();
                $table->timestamps();
                $table->unique(['delivery_order_id', 'tahap_foto'], 'uq_do_photo_tahap');
            });
        }
        if (! Schema::hasTable('gps_logs')) {
            Schema::create('gps_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->decimal('speed', 6, 2)->nullable();
                $table->dateTime('recorded_at');
                $table->index(['delivery_order_id', 'recorded_at'], 'idx_gps_do_time');
            });
        }
        if (! Schema::hasTable('maintenance_details')) {
            Schema::create('maintenance_details', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('maintenance_id')->constrained()->cascadeOnDelete();
                $table->string('kategori', 20);
                $table->string('nama_item', 180);
                $table->unsignedInteger('qty')->default(1);
                $table->decimal('harga_satuan', 15, 2);
                $table->decimal('subtotal', 15, 2);
                $table->timestamps();
            });
        }
    }

    private function backfillAliases(): void
    {
        DB::table('drivers')->orderBy('id')->chunkById(250, function ($drivers): void {
            foreach ($drivers as $driver) DB::table('drivers')->where('id', $driver->id)->update([
                'nomor_sim' => $driver->license_number,
                'masa_berlaku_sim' => $driver->license_expires_at,
                'status_tugas' => $driver->is_active ? 'standby' : 'nonaktif',
                'foto_profil' => $driver->profile_photo_path,
            ]);
        });
        DB::table('units')->orderBy('id')->chunkById(250, function ($units): void {
            foreach ($units as $unit) DB::table('units')->where('id', $unit->id)->update([
                'kode_unit' => $unit->code,
                'nomor_polisi' => $unit->license_plate,
                'jenis_kendaraan' => $unit->supported_container_size === '20ft' ? 'Truk Kontainer 20ft' : 'Head Truck Trailer',
            ]);
        });
        DB::table('customers')->orderBy('id')->chunkById(250, function ($customers): void {
            foreach ($customers as $customer) DB::table('customers')->where('id', $customer->id)->update([
                'nama_perusahaan' => $customer->name,
                'no_telp' => $customer->phone,
                'alamat_penagihan' => $customer->billing_address,
                'npwp' => $customer->tax_number,
            ]);
        });
        DB::table('delivery_orders')->orderBy('id')->chunkById(250, function ($orders): void {
            foreach ($orders as $order) {
                $item = DB::table('delivery_order_items')->where('delivery_order_id', $order->id)->orderBy('id')->first();
                $trip = DB::table('trips')->whereIn('delivery_order_item_id', DB::table('delivery_order_items')->select('id')->where('delivery_order_id', $order->id))->orderBy('id')->first();
                $containerNumber = $trip ? DB::table('containers')->where('id', $trip->container_id)->value('number') : null;
                $tariff = DB::table('delivery_order_items')->where('delivery_order_id', $order->id)->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as amount')->value('amount');
                DB::table('delivery_orders')->where('id', $order->id)->update([
                    'nomor_do' => $order->number,
                    'status_mobile' => match ($order->status) { 'completed' => 'selesai', 'cancelled' => 'dibatalkan', 'in_progress' => 'dalam_perjalanan', 'confirmed' => 'siap_berangkat', default => null },
                    'driver_id' => $trip?->driver_id,
                    'unit_id' => $trip?->unit_id,
                    'nomor_kontainer' => $containerNumber,
                    'ukuran_kontainer' => in_array($item?->container_size, ['20ft', '40ft'], true) ? $item->container_size : '40ft',
                    'catatan_muatan' => $order->notes,
                    'lokasi_depo_asal' => $order->origin_name,
                    'lokasi_tujuan' => $order->destination_name,
                    'tanggal_muat' => $order->order_date,
                    'tarif_pengiriman' => $tariff,
                    'waktu_mulai_gps' => $trip?->started_at,
                    'waktu_selesai' => $trip?->completed_at,
                ]);
            }
        });
        DB::table('maintenances')->orderBy('id')->chunkById(250, function ($records): void {
            foreach ($records as $record) DB::table('maintenances')->where('id', $record->id)->update([
                'kode_servis' => $record->number,
                'status_mobile' => in_array($record->status, ['scheduled', 'in_progress', 'sedang_servis'], true) ? 'sedang_servis' : ($record->status === 'completed' || $record->status === 'selesai' ? 'selesai' : null),
                'mekanik_id' => $record->created_by,
                'tanggal_masuk' => substr($record->scheduled_start_at, 0, 10),
                'tanggal_selesai' => $record->actual_end_at ? substr($record->actual_end_at, 0, 10) : null,
                'keluhan_kerusakan' => $record->complaint,
                'total_biaya' => $record->actual_cost,
            ]);
        });
        DB::table('maintenance_items')->orderBy('id')->chunkById(250, function ($items): void {
            foreach ($items as $item) {
                $quantity = max(1, (int) round((float) $item->quantity));
                $partName = trim((string) $item->spare_part_name);
                if ($partName !== '') {
                    $subtotal = number_format($quantity * (float) $item->parts_unit_price, 2, '.', '');
                    $exists = DB::table('maintenance_details')->where('maintenance_id', $item->maintenance_id)
                        ->where('kategori', 'sparepart')->where('nama_item', $partName)->where('qty', $quantity)
                        ->where('harga_satuan', $item->parts_unit_price)->where('subtotal', $subtotal)->exists();
                    if (! $exists) {
                        DB::table('maintenance_details')->insert([
                            'maintenance_id' => $item->maintenance_id, 'kategori' => 'sparepart',
                            'nama_item' => $partName, 'qty' => $quantity, 'harga_satuan' => $item->parts_unit_price,
                            'subtotal' => $subtotal, 'created_at' => $item->created_at ?? now(), 'updated_at' => $item->updated_at ?? now(),
                        ]);
                    }
                }
                $work = trim((string) $item->work_description);
                $labor = (string) $item->labor_cost;
                if ($work !== '') {
                    $exists = DB::table('maintenance_details')->where('maintenance_id', $item->maintenance_id)
                        ->where('kategori', 'jasa')->where('nama_item', $work)->where('qty', 1)
                        ->where('harga_satuan', $labor)->where('subtotal', $labor)->exists();
                    if (! $exists) {
                        DB::table('maintenance_details')->insert([
                            'maintenance_id' => $item->maintenance_id, 'kategori' => 'jasa',
                            'nama_item' => $work, 'qty' => 1, 'harga_satuan' => $labor,
                            'subtotal' => $labor, 'created_at' => $item->created_at ?? now(), 'updated_at' => $item->updated_at ?? now(),
                        ]);
                    }
                }
            }
        });
        DB::table('invoices')->orderBy('id')->chunkById(250, function ($invoices): void {
            foreach ($invoices as $invoice) {
                $customerId = DB::table('delivery_orders')->where('id', $invoice->delivery_order_id)->value('customer_id');
                $paid = (float) DB::table('payments')->where('invoice_id', $invoice->id)->sum('amount')
                    - (float) DB::table('payment_reversals')->whereIn('payment_id', DB::table('payments')->select('id')->where('invoice_id', $invoice->id))->sum('amount');
                DB::table('invoices')->where('id', $invoice->id)->update([
                    'nomor_invoice' => $invoice->number,
                    'customer_id' => $customerId,
                    'tanggal_terbit' => $invoice->issue_date,
                    'jatuh_tempo' => $invoice->due_date,
                    'total_tagihan' => $invoice->total,
                    'status_pembayaran' => $paid >= (float) $invoice->total && (float) $invoice->total > 0 ? 'lunas' : 'belum_dibayar',
                ]);
            }
        });

        DB::table('units')->whereIn('id', DB::table('trips')->select('unit_id')->whereNotIn('status', ['completed', 'cancelled', 'failed']))
            ->update(['status' => 'dalam_perjalanan']);
        DB::table('units')->whereIn('id', DB::table('maintenances')->select('unit_id')->whereIn('status', ['scheduled', 'in_progress', 'sedang_servis']))
            ->update(['status' => 'terkunci_servis']);
    }

    private function normalizeLegacyContainerSizes(): void
    {
        foreach ([
            ['units', 'supported_container_size'],
            ['containers', 'size'],
            ['delivery_order_items', 'container_size'],
            ['delivery_orders', 'ukuran_kontainer'],
        ] as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::table($table)->where($column, '40hc')->update([$column => '40ft']);
            }
        }
    }
    public function down(): void
    {
        throw new \LogicException('Schema alignment migration is irreversible to protect operational data.');
    }
};
