<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PurgeDemoData extends Command
{
    protected $signature = 'demo:purge {--force : Delete records carrying known demo identifiers} {--dry-run : Report matching records without deleting them}';

    protected $description = 'Remove synthetic demo records by their fixed demo identifiers.';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Demo cleanup is disabled in production.');
            return self::FAILURE;
        }

        $ids = [
            'users' => DB::table('users')->where('email', 'like', '%@demo.test')->pluck('id'),
            'customers' => DB::table('customers')->where('code', 'like', 'CUS-DEMO-%')->pluck('id'),
            'units' => DB::table('units')->where('code', 'like', 'TRK-DEMO-%')->pluck('id'),
            'drivers' => DB::table('drivers')->where('employee_code', 'like', 'DRV-DEMO-%')->pluck('id'),
            'containers' => DB::table('containers')->where('number', 'like', 'CONT-DEMO-%')->pluck('id'),
            'orders' => DB::table('delivery_orders')->where('number', 'like', 'DO-DEMO-%')->pluck('id'),
            'maintenance' => DB::table('maintenances')->where('number', 'like', 'MNT-DEMO-%')->pluck('id'),
        ];
        $ids['items'] = DB::table('delivery_order_items')->whereIn('delivery_order_id', $ids['orders'])->pluck('id');
        $ids['trips'] = DB::table('trips')->where('number', 'like', 'TRIP-DEMO-%')->orWhereIn('delivery_order_item_id', $ids['items'])->pluck('id');
        $ids['invoices'] = DB::table('invoices')->whereIn('delivery_order_id', $ids['orders'])->pluck('id');
        $ids['charges'] = DB::table('billable_charges')->whereIn('delivery_order_id', $ids['orders'])->orWhereIn('trip_id', $ids['trips'])->pluck('id');
        $ids['payments'] = DB::table('payments')->whereIn('invoice_id', $ids['invoices'])->pluck('id');
        $photoPaths = Schema::hasColumn('drivers', 'profile_photo_path')
            ? DB::table('drivers')->whereIn('id', $ids['drivers'])->whereNotNull('profile_photo_path')->pluck('profile_photo_path')->all()
            : [];

        $tables = [
            'users' => 'users', 'customers' => 'customers', 'units' => 'units', 'drivers' => 'drivers',
            'containers' => 'containers', 'delivery_orders' => 'orders', 'delivery_order_items' => 'items',
            'trips' => 'trips', 'maintenances' => 'maintenance', 'invoices' => 'invoices',
            'billable_charges' => 'charges', 'payments' => 'payments',
        ];
        foreach ($tables as $table => $key) $this->line(sprintf('%-24s %d', $table, $ids[$key]->count()));

        $blocked = $this->findCrossReferences($ids);
        if ($blocked) {
            $this->warn('blocked: '.implode(', ', $blocked));
            $this->line('No records were deleted. Review these references before retrying.');
            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->info('No cross-references to non-demo rows found.');
            return self::SUCCESS;
        }
        if (! $this->option('force')) {
            $this->error('Use --dry-run to inspect or --force to delete matching records.');
            return self::FAILURE;
        }

        $proofPaths = DB::table('trip_proofs')->whereIn('trip_id', $ids['trips'])->pluck('private_path')->all();
        $exportPaths = DB::table('report_exports')->whereIn('user_id', $ids['users'])->pluck('private_path')->all();

        DB::transaction(function () use ($ids) {
            DB::table('payment_reversals')->whereIn('payment_id', $ids['payments'])->delete();
            DB::table('trip_proofs')->whereIn('trip_id', $ids['trips'])->delete();
            DB::table('trip_events')->whereIn('trip_id', $ids['trips'])->delete();
            DB::table('trip_locations')->whereIn('trip_id', $ids['trips'])->delete();
            DB::table('trip_status_histories')->whereIn('trip_id', $ids['trips'])->delete();

            DB::table('maintenance_items')->whereIn('maintenance_id', $ids['maintenance'])->delete();
            DB::table('invoice_items')->whereIn('invoice_id', $ids['invoices'])->delete();
            DB::table('billing_source_claims')->whereIn('invoice_id', $ids['invoices'])->delete();
            DB::table('payments')->whereIn('id', $ids['payments'])->delete();
            DB::table('billable_charges')->whereIn('id', $ids['charges'])->delete();
            DB::table('invoices')->whereIn('id', $ids['invoices'])->delete();
            DB::table('maintenances')->whereIn('id', $ids['maintenance'])->delete();
            DB::table('trips')->whereIn('id', $ids['trips'])->delete();
            DB::table('delivery_order_items')->whereIn('id', $ids['items'])->delete();
            DB::table('delivery_orders')->whereIn('id', $ids['orders'])->delete();
            DB::table('drivers')->whereIn('id', $ids['drivers'])->delete();
            DB::table('customers')->whereIn('id', $ids['customers'])->delete();
            DB::table('units')->whereIn('id', $ids['units'])->delete();
            DB::table('containers')->whereIn('id', $ids['containers'])->delete();
            DB::table('notifications')->where('notifiable_type', 'App\\Models\\User')->whereIn('notifiable_id', $ids['users'])->delete();
            foreach ($ids['trips'] as $tripId) {
                DB::table('notifications')->where('notifiable_type', 'App\\Models\\User')
                    ->where('type', 'trip_assigned')->whereJsonContains('data->trip_id', $tripId)->delete();
            }
            DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\User')->whereIn('tokenable_id', $ids['users'])->delete();
            DB::table('idempotency_requests')->whereIn('user_id', $ids['users'])->delete();
            DB::table('report_exports')->whereIn('user_id', $ids['users'])->delete();
            if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                DB::table('sessions')->whereIn('user_id', $ids['users'])->delete();
            }
            if (Schema::hasTable('password_reset_tokens')) {
                $emails = DB::table('users')->whereIn('id', $ids['users'])->pluck('email');
                DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
            }
            $demoSubjects = [
                'delivery_order' => $ids['orders'], 'trip' => $ids['trips'],
                'maintenance' => $ids['maintenance'], 'invoice' => $ids['invoices'],
                'payment' => $ids['payments'], 'billable_charge' => $ids['charges'],
            ];
            foreach ($demoSubjects as $type => $subjectIds) {
                DB::table('audit_logs')->where('subject_type', $type)->whereIn('subject_id', $subjectIds)->delete();
            }
            DB::table('audit_logs')->whereIn('actor_id', $ids['users'])->update(['actor_id' => null]);
            DB::table('users')->whereIn('id', $ids['users'])->delete();
        });

        Storage::disk('local')->delete([...$proofPaths, ...$exportPaths, ...$photoPaths]);
        $this->info('Matching demo records removed. Other records were not touched.');

        return self::SUCCESS;
    }

    private function findCrossReferences(array $ids): array
    {
        $checks = [
            'delivery_orders.customer_id' => DB::table('delivery_orders')->whereIn('customer_id', $ids['customers'])->whereNotIn('id', $ids['orders'])->exists(),
            'trips.unit_id' => DB::table('trips')->whereIn('unit_id', $ids['units'])->whereNotIn('id', $ids['trips'])->exists(),
            'trips.driver_id' => DB::table('trips')->whereIn('driver_id', $ids['drivers'])->whereNotIn('id', $ids['trips'])->exists(),
            'trips.container_id' => DB::table('trips')->whereIn('container_id', $ids['containers'])->whereNotIn('id', $ids['trips'])->exists(),
            'maintenances.unit_id' => DB::table('maintenances')->whereIn('unit_id', $ids['units'])->whereNotIn('id', $ids['maintenance'])->exists(),
            'trips.delivery_order_id' => DB::table('trips')->join('delivery_order_items', 'delivery_order_items.id', '=', 'trips.delivery_order_item_id')
                ->whereIn('trips.id', $ids['trips'])->whereNotIn('delivery_order_items.delivery_order_id', $ids['orders'])->exists(),
            'invoice_items.trip_id' => DB::table('invoice_items')->whereIn('trip_id', $ids['trips'])->whereNotIn('invoice_id', $ids['invoices'])->exists(),
            'invoice_items.billable_charge_id' => DB::table('invoice_items')->whereIn('billable_charge_id', $ids['charges'])->whereNotIn('invoice_id', $ids['invoices'])->exists(),
            'billing_source_claims.trip' => DB::table('billing_source_claims')->where('source_type', 'trip')
                ->whereIn('source_id', $ids['trips'])->whereNotIn('invoice_id', $ids['invoices'])->exists(),
            'billing_source_claims.billable_charge' => DB::table('billing_source_claims')->where('source_type', 'billable_charge')
                ->whereIn('source_id', $ids['charges'])->whereNotIn('invoice_id', $ids['invoices'])->exists(),
            'drivers.user_id' => DB::table('drivers')->whereIn('id', $ids['drivers'])->whereNotIn('user_id', $ids['users'])->exists(),
        ];
        $userReferences = [
            'drivers' => ['user_id', 'id', $ids['drivers']],
            'delivery_orders' => ['created_by', 'id', $ids['orders']],
            'trips' => ['created_by', 'id', $ids['trips']],
            'trip_status_histories' => ['actor_id', 'trip_id', $ids['trips']],
            'trip_events' => ['actor_id', 'trip_id', $ids['trips']],
            'trip_proofs' => ['uploaded_by', 'trip_id', $ids['trips']],
            'maintenances' => ['created_by', 'id', $ids['maintenance']],
            'invoices' => ['created_by', 'id', $ids['invoices']],
            'billable_charges' => ['approved_by', 'id', $ids['charges']],
            'payments' => ['verified_by', 'id', $ids['payments']],
            'payment_reversals' => ['reversed_by', 'payment_id', $ids['payments']],
        ];

        foreach ($userReferences as $table => [$userColumn, $ownedColumn, $ownedIds]) {
            $checks['users.'.$table] = DB::table($table)
                ->whereIn($userColumn, $ids['users'])
                ->whereNotIn($ownedColumn, $ownedIds)
                ->exists();
        }

        return array_keys(array_filter($checks));
    }
}
