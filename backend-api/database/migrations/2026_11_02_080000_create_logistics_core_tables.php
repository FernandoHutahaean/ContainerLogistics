<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role', 24)->default('admin')->index();
            }
            if (! Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->index();
            }
        });

        Schema::table('units', function (Blueprint $table) {
            if (! Schema::hasColumn('units', 'code')) {
                $table->string('code', 30)->nullable()->unique();
                $table->string('license_plate', 20)->nullable()->unique();
                $table->string('supported_container_size', 10)->default('40ft');
                $table->string('administrative_status', 20)->default('active')->index();
                $table->unsignedBigInteger('odometer_km')->default(0);
                $table->date('inspection_valid_until')->nullable();
                $table->date('registration_valid_until')->nullable();
            }
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 160);
            $table->text('billing_address');
            $table->string('phone', 25);
            $table->string('email')->nullable();
            $table->string('tax_number', 64)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('employee_code', 30)->unique();
            $table->string('phone', 25);
            $table->string('license_number', 64)->unique();
            $table->string('license_type', 20);
            $table->date('license_expires_at');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('containers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('size', 10);
            $table->string('condition_status', 20)->default('good')->index();
            $table->string('current_location', 160)->nullable();
            $table->string('qr_token_hash', 64)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('type', 24);
            $table->string('period', 6);
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['type', 'period']);
        });

        Schema::create('delivery_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('number', 40)->unique();
            $table->date('order_date');
            $table->string('origin_name', 150);
            $table->text('origin_address');
            $table->string('destination_name', 150);
            $table->text('destination_address');
            $table->dateTime('planned_start_at');
            $table->dateTime('planned_end_at');
            $table->string('status', 24)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'order_date']);
        });

        Schema::create('delivery_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_id')->constrained()->restrictOnDelete();
            $table->string('cargo_type', 120);
            $table->string('container_size', 10);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 18, 2);
            $table->timestamps();
            $table->index(['delivery_order_id', 'container_size']);
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_item_id')->constrained()->restrictOnDelete();
            $table->string('number', 40)->unique();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            $table->foreignId('container_id')->constrained()->restrictOnDelete();
            $table->dateTime('planned_start_at');
            $table->dateTime('planned_end_at');
            $table->string('status', 24)->default('assigned')->index();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('assignment_version')->default(1);
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->text('close_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['unit_id', 'status', 'planned_start_at', 'planned_end_at']);
            $table->index(['driver_id', 'status', 'planned_start_at', 'planned_end_at']);
            $table->index(['container_id', 'status', 'planned_start_at', 'planned_end_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
        Schema::dropIfExists('delivery_order_items');
        Schema::dropIfExists('delivery_orders');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('containers');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('customers');
        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['code', 'license_plate', 'supported_container_size', 'administrative_status', 'odometer_km', 'inspection_valid_until', 'registration_valid_until']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active']);
        });
    }
};