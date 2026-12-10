<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->dateTime('client_occurred_at')->nullable();
            $table->text('reason')->nullable();
            $table->uuid('client_event_id');
            $table->unique(['trip_id', 'client_event_id']);
            $table->timestamps();
        });

        Schema::create('trip_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->string('kind', 32);
            $table->string('location_label', 180)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_event_id');
            $table->unique(['trip_id', 'client_event_id']);
            $table->timestamps();
        });

        Schema::create('trip_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->decimal('speed_kph', 8, 2)->nullable();
            $table->dateTime('recorded_at');
            $table->dateTime('received_at');
            $table->uuid('client_event_id');
            $table->unique(['trip_id', 'client_event_id']);
            $table->index(['trip_id', 'recorded_at']);
        });

        Schema::create('qr_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->foreignId('container_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('assignment_version');
            $table->dateTime('verified_at');
            $table->string('method', 24)->default('scan');
            $table->text('exception_reason')->nullable();
            $table->unique(['trip_id', 'assignment_version']);
        });

        Schema::create('trip_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('private_path', 255);
            $table->string('mime_type', 80);
            $table->unsignedInteger('size_bytes');
            $table->string('sha256', 64);
            $table->string('state', 16)->default('ready')->index();
            $table->string('recipient_name', 100)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('client_event_id')->nullable();
            $table->timestamps();
            $table->unique(['trip_id', 'client_event_id']);
            $table->index(['trip_id', 'kind', 'state']);
        });

        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('number', 40)->unique();
            $table->string('type', 20);
            $table->dateTime('scheduled_start_at');
            $table->dateTime('scheduled_end_at');
            $table->dateTime('actual_start_at')->nullable();
            $table->dateTime('actual_end_at')->nullable();
            $table->text('complaint');
            $table->string('status', 24)->default('scheduled')->index();
            $table->decimal('estimated_cost', 18, 2)->default(0);
            $table->decimal('actual_cost', 18, 2)->default(0);
            $table->unsignedBigInteger('odometer_km')->nullable();
            $table->date('next_due_date')->nullable();
            $table->unsignedBigInteger('next_due_odometer_km')->nullable();
            $table->boolean('release_check_passed')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['unit_id', 'status', 'scheduled_start_at']);
        });

        Schema::create('maintenance_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_id')->constrained()->restrictOnDelete();
            $table->string('work_description', 180);
            $table->string('spare_part_name', 160)->nullable();
            $table->decimal('quantity', 12, 2);
            $table->decimal('parts_unit_price', 18, 2)->default(0);
            $table->decimal('labor_cost', 18, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_id')->constrained()->restrictOnDelete();
            $table->string('number', 40)->nullable()->unique();
            $table->date('issue_date')->nullable();
            $table->date('due_date');
            $table->string('status', 16)->default('draft')->index();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->unsignedSmallInteger('tax_rate_bps')->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->json('billing_snapshot')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['delivery_order_id', 'status']);
        });

        Schema::create('billable_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 180);
            $table->decimal('amount', 18, 2);
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('approved_at');
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('billable_charge_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 180);
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('line_total', 18, 2);
            $table->timestamps();
        });

        Schema::create('billing_source_claims', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->dateTime('paid_at');
            $table->string('method', 32);
            $table->string('reference', 120)->nullable()->unique();
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->text('reason');
            $table->foreignId('reversed_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('reversed_at');
            $table->uuid('idempotency_key')->unique();
            $table->timestamps();
        });

        Schema::create('idempotency_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('route_scope', 120);
            $table->uuid('key');
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_json')->nullable();
            $table->string('state', 16)->default('processing');
            $table->dateTime('expires_at')->index();
            $table->timestamps();
            $table->unique(['user_id', 'route_scope', 'key']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('subject_type', 120);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('safe_before')->nullable();
            $table->json('safe_after')->nullable();
            $table->text('reason')->nullable();
            $table->string('request_id', 64)->nullable()->index();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('idempotency_requests');
        Schema::dropIfExists('payment_reversals');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('billing_source_claims');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('billable_charges');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('maintenance_items');
        Schema::dropIfExists('maintenances');
        Schema::dropIfExists('trip_proofs');
        Schema::dropIfExists('qr_verifications');
        Schema::dropIfExists('trip_locations');
        Schema::dropIfExists('trip_events');
        Schema::dropIfExists('trip_status_histories');
    }
};
