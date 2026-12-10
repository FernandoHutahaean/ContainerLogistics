<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('locations')) {
            Schema::create('locations', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 32)->unique();
                $table->string('name', 160);
                $table->string('island', 40)->index(); // Jawa | Sumatra
                $table->string('type', 40)->default('port'); // port | industrial | depot
                $table->string('province', 80)->nullable();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->unsignedInteger('geofence_radius_m')->default(500);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('do_checkpoints')) {
            Schema::table('do_checkpoints', function (Blueprint $table): void {
                if (! Schema::hasColumn('do_checkpoints', 'accuracy_m')) {
                    $table->decimal('accuracy_m', 8, 2)->nullable()->after('longitude');
                }
                if (! Schema::hasColumn('do_checkpoints', 'is_mock_location')) {
                    $table->boolean('is_mock_location')->default(false)->after('accuracy_m');
                }
                if (! Schema::hasColumn('do_checkpoints', 'proof_photo_path')) {
                    $table->string('proof_photo_path', 255)->nullable()->after('is_mock_location');
                }
                if (! Schema::hasColumn('do_checkpoints', 'notes')) {
                    $table->text('notes')->nullable()->after('proof_photo_path');
                }
                if (! Schema::hasColumn('do_checkpoints', 'synced_at')) {
                    $table->timestamp('synced_at')->nullable()->after('checked_in_at');
                }
            });
        }

        if (Schema::hasTable('units')) {
            Schema::table('units', function (Blueprint $table): void {
                if (! Schema::hasColumn('units', 'oli_pct')) {
                    $table->unsignedTinyInteger('oli_pct')->default(85)->after('odometer_km');
                }
                if (! Schema::hasColumn('units', 'ban_pct')) {
                    $table->unsignedTinyInteger('ban_pct')->default(90)->after('oli_pct');
                }
                if (! Schema::hasColumn('units', 'rem_pct')) {
                    $table->unsignedTinyInteger('rem_pct')->default(95)->after('ban_pct');
                }
            });
        }

        if (! Schema::hasTable('chat_conversations')) {
            Schema::create('chat_conversations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
                $table->foreignId('delivery_order_id')->nullable()->constrained('delivery_orders')->nullOnDelete();
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();
                $table->unique('driver_id');
            });
        }

        if (! Schema::hasTable('chat_messages')) {
            Schema::create('chat_messages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
                $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('sender_role', 20); // driver | admin | system
                $table->string('message_type', 30)->default('text'); // text | image | location | checkpoint_card
                $table->text('body')->nullable();
                $table->string('attachment_path', 255)->nullable();
                $table->json('metadata_json')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['conversation_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('vehicle_issue_reports')) {
            Schema::create('vehicle_issue_reports', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
                $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
                $table->string('category', 80);
                $table->string('severity', 30)->default('tinggi'); // normal | tinggi | darurat
                $table->text('description');
                $table->string('photo_path', 255)->nullable();
                $table->string('status', 30)->default('open'); // open | in_review | resolved
                $table->boolean('auto_lock_triggered')->default(false);
                $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_issue_reports');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
        Schema::dropIfExists('locations');
    }
};
