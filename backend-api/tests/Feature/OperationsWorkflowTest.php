<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Trip;
use App\Models\TripProof;
use App\Models\ReportExport;
use App\Models\Unit;
use App\Models\User;
use App\Jobs\GenerateReportExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OperationsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatch_enforces_order_quantity(): void
    {
        $fixture = $this->makeTrip(quantity: 2);
        $fixture['trip']->delete();
        $dispatcher = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $path = '/api/v1/delivery-order-items/'.$fixture['item']->id.'/assignments';
        $start = now()->addDays(5)->startOfHour();

        foreach ([1, 2] as $number) {
            $resources = $this->makeResources($number);
            $response = $this->actingAs($dispatcher, 'sanctum')->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($path, [
                'unit_id' => $resources['unit']->id, 'driver_id' => $resources['driver']->id,
                'container_id' => $resources['container']->id,
                'planned_start_at' => $start->toISOString(), 'planned_end_at' => $start->copy()->addHours(5)->toISOString(),
                'expected_do_version' => $fixture['order']->fresh()->version,
            ]);
            $response->assertCreated();
            $this->assertMatchesRegularExpression('/^SJ-PJL-\d{4}-\d{4}$/', $response->json('data.no_surat_jalan_pjl'));
            $this->assertDatabaseHas('trips', [
                'delivery_order_item_id' => $fixture['item']->id,
                'status_sj_pjl' => 'terbit_ke_supir',
            ]);
        }

        $resources = $this->makeResources(3);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($path, [
            'unit_id' => $resources['unit']->id, 'driver_id' => $resources['driver']->id,
            'container_id' => $resources['container']->id,
            'planned_start_at' => $start->toISOString(), 'planned_end_at' => $start->copy()->addHours(5)->toISOString(),
            'expected_do_version' => $fixture['order']->fresh()->version,
        ])->assertConflict()->assertJsonPath('code', 'DO_QUANTITY_EXHAUSTED');

        $this->assertDatabaseCount('trips', 2);
    }

    public function test_billable_trip_is_claimed_once_and_totals_are_server_calculated(): void
    {
        $fixture = $this->makeTrip(status: 'completed');
        TripProof::create([
            'trip_id' => $fixture['trip']->id, 'uploaded_by' => $fixture['driver_user']->id,
            'kind' => 'pod', 'private_path' => 'proofs/test/pod.jpg', 'mime_type' => 'image/jpeg',
            'size_bytes' => 100, 'sha256' => hash('sha256', 'proof'), 'state' => 'ready',
            'recipient_name' => 'Penerima', 'client_event_id' => (string) Str::uuid(),
        ]);
        $finance = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($finance, 'sanctum')->getJson('/api/v1/invoices/billable-sources')
            ->assertOk()->assertJsonCount(1, 'data');

        $key = (string) Str::uuid();
        $payload = [
            'delivery_order_id' => $fixture['order']->id, 'trip_ids' => [$fixture['trip']->id],
            'due_date' => now()->addDays(30)->toDateString(), 'discount_amount' => '0.00', 'tax_rate_bps' => 1100,
        ];
        $created = $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/invoices', $payload)
            ->assertCreated()->assertJsonPath('data.subtotal', '1250000.00')->assertJsonPath('data.total', '1387500.00');
        $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/invoices', $payload)
            ->assertCreated()->assertJsonPath('data.id', $created->json('data.id'));
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/invoices', $payload)
            ->assertConflict()->assertJsonPath('code', 'BILLING_SOURCE_ALREADY_CLAIMED');

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('billing_source_claims', 1);

        $invoiceId = $created->json('data.id');
        $this->postJson('/api/v1/invoices/'.$invoiceId.'/issue', ['version' => 1])
            ->assertOk()->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('data.billing_snapshot.total', '1387500.00')
            ->assertJsonPath('data.billing_snapshot.items.0.line_total', '1250000.00');
        $this->get('/api/v1/invoices/'.$invoiceId.'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($finance, 'web')->get('/admin/invoices/'.$invoiceId.'/pdf')
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($superAdmin, 'web')->get('/admin/invoices/'.$invoiceId.'/pdf')
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $mechanic = User::factory()->create(['role' => 'mekanik', 'is_active' => true]);
        $this->actingAs($mechanic, 'web')->get('/admin/invoices/'.$invoiceId.'/pdf')->assertForbidden();
        $fixture['customer']->update(['name' => 'Nama Customer Berubah']);
        $this->getJson('/api/v1/invoices/'.$invoiceId)
            ->assertOk()->assertJsonPath('data.billing_snapshot.customer.name', 'Customer Test');

        $paymentKey = (string) Str::uuid();
        $paymentPayload = [
            'amount' => '500000.00', 'paid_at' => now()->toISOString(), 'method' => 'bank_transfer',
            'reference' => 'TEST-PAYMENT-001',
        ];
        $payment = $this->withHeader('Idempotency-Key', $paymentKey)->postJson('/api/v1/invoices/'.$invoiceId.'/payments', $paymentPayload)
            ->assertCreated()->assertJsonPath('data.invoice.payment_status', 'partially_paid')
            ->assertJsonPath('data.invoice.outstanding', '887500.00');
        $this->withHeader('Idempotency-Key', $paymentKey)->postJson('/api/v1/invoices/'.$invoiceId.'/payments', $paymentPayload)->assertCreated();

        $this->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/payments/'.$payment->json('data.payment.id').'/reversals', [
                'amount' => '100000.00', 'reason' => 'Koreksi pembayaran demo',
            ])->assertCreated()->assertJsonPath('data.invoice.outstanding', '987500.00');

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $this->actingAs($finance, 'sanctum')
            ->getJson('/api/v1/reports/receivables?date_from='.$monthStart.'&date_to='.$monthEnd)
            ->assertOk()->assertJsonPath('data.invoices.0.aging_bucket', 'not_due')
            ->assertJsonPath('data.invoices.0.outstanding', '987500.00');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/invoices')->assertOk()
            ->assertJsonMissingPath('data.0.billing_snapshot')
            ->assertJsonMissingPath('data.0.items')
            ->assertJsonMissingPath('data.0.payments');
    }

    public function test_admin_can_access_invoices_but_mechanic_cannot(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/invoices')->assertOk();
        $this->getJson('/api/v1/invoices/billable-sources')->assertOk();

        $mechanic = User::factory()->create(['role' => 'mekanik', 'is_active' => true]);
        $this->actingAs($mechanic, 'sanctum')->getJson('/api/v1/invoices')
            ->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->getJson('/api/v1/customers')->assertForbidden();
        $this->getJson('/api/v1/delivery-orders')->assertForbidden();
        $this->getJson('/api/v1/maintenances')->assertOk();
    }

    public function test_web_invoice_pdf_renders_issued_invoice_without_billing_snapshot(): void
    {
        $fixture = $this->makeTrip();
        $invoice = Invoice::create([
            'delivery_order_id' => $fixture['order']->id,
            'number' => 'INV-LEGACY-'.Str::upper(Str::random(8)),
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'issued',
            'subtotal' => '1250000.00',
            'discount_amount' => '0.00',
            'tax_rate_bps' => 0,
            'tax_amount' => '0.00',
            'total' => '1250000.00',
            'billing_snapshot' => null,
            'created_by' => $fixture['order']->created_by,
        ]);
        $invoice->items()->create([
            'description' => 'Barang umum',
            'quantity' => '1.00',
            'unit_price' => '1250000.00',
            'line_total' => '1250000.00',
        ]);
        $admin = User::findOrFail($fixture['order']->created_by);

        $this->actingAs($admin, 'web')
            ->get('/admin/invoices/'.$invoice->id.'/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($superAdmin, 'web')->get('/admin/invoices/'.$invoice->id.'/pdf')
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $invoice->update(['status' => 'draft']);
        $this->get('/admin/invoices/'.$invoice->id.'/pdf')->assertNotFound();
    }

    public function test_web_dashboard_supplies_revenue_and_fleet_insights_without_exposing_financials_to_mechanics(): void
    {
        $fixture = $this->makeTrip(status: 'completed');
        $today = now(config('company.timezone'))->toDateString();
        $fixture['order']->update(['order_date' => $today]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $invoiceNumber = 'INV-'.Str::upper(Str::random(10));

        Invoice::create([
            'delivery_order_id' => $fixture['order']->id,
            'number' => $invoiceNumber,
            'issue_date' => $today,
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'issued',
            'subtotal' => '100000.00',
            'total' => '100000.00',
            'created_by' => $admin->id,
            'nomor_invoice' => $invoiceNumber,
            'customer_id' => $fixture['customer']->id,
            'tanggal_terbit' => $today,
            'jatuh_tempo' => now()->addDays(30)->toDateString(),
            'total_tagihan' => '100000.00',
            'status_pembayaran' => 'lunas',
        ]);
        $fixture['unit']->update(['status' => 'terkunci_servis']);

        $this->actingAs($admin)->getJson('/admin/dashboard-data?period=7d')
            ->assertOk()
            ->assertJsonPath('data.revenue_chart.orders_total', 1)
            ->assertJsonPath('data.order_status.confirmed', 1)
            ->assertJsonPath('data.revenue_chart.paid_revenue_total', 100000)
            ->assertJsonPath('data.revenue_chart.points.6.date', $today)
            ->assertJsonPath('data.revenue_chart.points.6.paid_revenue', 100000)
            ->assertJsonPath('data.fleet_status.terkunci_servis', 1);

        $mechanic = User::factory()->create(['role' => 'mekanik', 'is_active' => true]);
        $this->actingAs($mechanic)->getJson('/admin/dashboard-data?period=7d')
            ->assertOk()
            ->assertJsonMissingPath('data.revenue_chart')
            ->assertJsonMissingPath('data.fleet_status');
    }
    public function test_dashboard_roles_only_request_resources_they_can_read(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/dashboard/summary')->assertOk();
        $this->getJson('/api/v1/trips')->assertOk();
        $this->getJson('/api/v1/drivers')->assertOk();
        $this->getJson('/api/v1/customers')->assertOk();

        $maintenance = User::factory()->create(['role' => 'mekanik', 'is_active' => true]);
        $this->actingAs($maintenance, 'sanctum')->getJson('/api/v1/dashboard/summary')->assertOk();
        $this->getJson('/api/v1/trips')->assertForbidden();
        $this->getJson('/api/v1/drivers')->assertForbidden();
        $this->getJson('/api/v1/units')->assertOk();
        $this->getJson('/api/v1/maintenances')->assertOk();
    }

    public function test_delivery_order_list_supports_operational_filters(): void
    {
        $selected = $this->makeTrip();
        $selected['order']->update(['order_date' => now()->subDays(3)->toDateString()]);
        $other = $this->makeTrip();
        $other['order']->update(['status' => 'completed', 'order_date' => now()->toDateString()]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/delivery-orders?'.http_build_query([
            'status' => 'confirmed',
            'date_from' => now()->subDays(4)->toDateString(),
            'date_to' => now()->subDays(2)->toDateString(),
            'customer_id' => $selected['customer']->id,
            'driver_id' => $selected['driver']->id,
        ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $selected['order']->id);
    }

    public function test_maintenance_rejects_trip_overlap_and_totals_completed_work_items(): void
    {
        $fixture = $this->makeTrip();
        $unit = $fixture['unit'];
        $actor = User::factory()->create(['role' => 'mekanik', 'is_active' => true]);
        $tripStart = $fixture['trip']->planned_start_at;

        $this->actingAs($actor, 'sanctum')->postJson('/api/v1/maintenances', [
            'unit_id' => $unit->id, 'type' => 'preventive',
            'scheduled_start_at' => $tripStart->toISOString(),
            'scheduled_end_at' => $tripStart->copy()->addHours(2)->toISOString(),
            'complaint' => 'Servis berkala', 'estimated_cost' => '300000.00',
        ])->assertConflict()->assertJsonPath('code', 'MAINTENANCE_SCHEDULE_CONFLICT');

        $available = $this->makeResources(9);
        $start = now()->addDays(8)->startOfHour();
        $maintenance = $this->postJson('/api/v1/maintenances', [
            'unit_id' => $available['unit']->id, 'type' => 'corrective',
            'scheduled_start_at' => $start->toISOString(), 'scheduled_end_at' => $start->copy()->addHours(4)->toISOString(),
            'complaint' => 'Perbaikan rem', 'estimated_cost' => '500000.00',
        ])->assertCreated()->assertJsonPath('data.status', 'scheduled');
        $id = $maintenance->json('data.id');
        $this->assertSame('terkunci_servis', $available['unit']->fresh()->status);

        $this->postJson('/api/v1/maintenances/'.$id.'/start', ['version' => 1, 'odometer_km' => 12000])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->putJson('/api/v1/maintenances/'.$id.'/items', [
            'version' => 2,
            'items' => [[
                'work_description' => 'Ganti kampas rem', 'spare_part_name' => 'Kampas rem',
                'quantity' => '2.00', 'parts_unit_price' => '150000.00', 'labor_cost' => '80000.00',
            ]],
        ])->assertOk()->assertJsonPath('data.version', 3);
        $this->postJson('/api/v1/maintenances/'.$id.'/complete', [
            'version' => 3, 'release_check_passed' => true, 'odometer_km' => 12000,
        ])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.actual_cost', '380000.00');
        $this->assertSame('tersedia', $available['unit']->fresh()->status);

        $filters = [
            'status' => 'completed', 'unit_id' => $available['unit']->id,
            'date_from' => now(config('company.timezone'))->toDateString(), 'date_to' => now(config('company.timezone'))->toDateString(), 'category' => 'sparepart',
        ];
        $this->getJson('/api/v1/maintenances?'.http_build_query($filters))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/maintenances?'.http_build_query([...$filters, 'category' => 'jasa']))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_operations_report_supports_csv_and_escapes_formula_cells(): void
    {
        $fixture = $this->makeTrip();
        $fixture['order']->update(['origin_name' => '=2+2']);
        $owner = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $date = $fixture['trip']->planned_start_at->timezone(config('company.timezone'))->toDateString();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/operations?date_from='.$date.'&date_to='.$date)
            ->assertOk()->assertJsonPath('data.trips.0.origin', '=2+2');

        $csv = $this->get('/api/v1/reports/operations?date_from='.$date.'&date_to='.$date.'&format=csv')
            ->assertOk()->assertDownload('laporan-operasional.csv')->streamedContent();
        $this->assertStringContainsString(chr(39).'=2+2', $csv);
    }

    public function test_export_job_is_queued_private_and_account_scoped(): void
    {
        Storage::fake('local');
        Queue::fake();
        $fixture = $this->makeTrip();
        $owner = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $date = $fixture['trip']->planned_start_at->toDateString();
        $key = (string) Str::uuid();

        $queued = $this->actingAs($owner, 'sanctum')->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/exports', ['report_type' => 'operations', 'date_from' => $date, 'date_to' => $date])
            ->assertAccepted()->assertJsonPath('data.status', 'queued');
        Queue::assertPushed(GenerateReportExport::class);

        $id = $queued->json('data.id');
        $this->getJson('/api/v1/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'queued');
        $this->app->call([new GenerateReportExport($id), 'handle']);
        $this->getJson('/api/v1/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'completed');
        Storage::disk('local')->assertExists('exports/report-'.$id.'.csv');

        $other = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/exports/'.$id)->assertNotFound();
    }

    public function test_expired_report_exports_are_cleaned_without_deleting_the_audit_record(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $path = 'exports/report-900.csv';
        Storage::disk('local')->put($path, 'private report');
        $export = ReportExport::create([
            'user_id' => $owner->id,
            'report_type' => 'operations',
            'filters' => [],
            'status' => 'completed',
            'private_path' => $path,
            'expires_at' => now()->subMinute(),
        ]);

        $this->artisan('report-exports:prune')->assertExitCode(0);

        $this->assertDatabaseHas('report_exports', [
            'id' => $export->id,
            'status' => 'expired',
            'private_path' => null,
        ]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_expired_report_export_does_not_expose_download_url_before_pruning(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $export = ReportExport::create([
            'user_id' => $owner->id,
            'report_type' => 'operations',
            'filters' => [],
            'status' => 'completed',
            'private_path' => 'exports/expired.csv',
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/exports/'.$export->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.download_url', null);

        $this->getJson('/api/v1/exports/'.$export->id.'/download')->assertNotFound();
    }

    public function test_role_boundaries_allow_super_admin_and_restrict_admin_and_mechanic(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/accounts/pending')->assertForbidden();
        $this->getJson('/api/v1/maintenances')->assertForbidden();

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/v1/accounts/pending')->assertOk();
        $this->getJson('/api/v1/maintenances')->assertOk();
        $this->getJson('/api/v1/invoices')->assertOk();
    }

    public function test_web_waybill_uses_standard_filename_and_shows_draft_warning_for_missing_container(): void
    {
        Storage::fake('public');
        $fixture = $this->makeTrip();
        $fixture['order']->update([
            'nomor_do' => 'DO-2026-0042',
            'nomor_kontainer' => null,
            'catatan_muatan' => 'Kirim sebelum pukul 15.00',
        ]);
        $order = $fixture['order']->fresh(['customer', 'unit', 'assignedDriver.user']);
        $html = view('pdf.waybill', ['order' => $order, 'trip' => null, 'logoPath' => null])->render();

        $this->assertStringContainsString('SURAT JALAN', $html);
        $this->assertStringContainsString('DIKIRIM KEPADA', $html);
        $this->assertStringContainsString('Party:', $html);
        $this->assertStringContainsString('Kirim sebelum pukul 15.00', $html);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $response = $this->actingAs($admin)->get('/admin/delivery-orders/'.$order->id.'/waybill');

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString(
            'SuratJalan_DO-2026-0042.pdf',
            (string) $response->headers->get('Content-Disposition'),
        );

        $this->actingAs($admin, 'web')->get('/admin/trips/'.$fixture['trip']->id.'/waybill')
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $fixture['trip']->refresh();
        Storage::disk('public')->assertExists($fixture['trip']->file_sj_pjl_pdf);
    }

    public function test_delivery_order_upload_persists_company_metadata_and_external_document(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $customer = Customer::create([
            'code' => 'CUS-'.Str::upper(Str::random(8)), 'name' => 'Customer Upload Test',
            'billing_address' => 'Alamat customer', 'phone' => '02112345678', 'is_active' => true,
        ]);
        $start = now()->addDays(2)->startOfHour();

        $response = $this->actingAs($admin, 'sanctum')->post('/api/v1/delivery-orders', [
            'customer_id' => $customer->id,
            'order_date' => now()->addDay()->toDateString(),
            'origin_name' => 'UTC 1', 'origin_address' => 'Jakarta Utara',
            'destination_name' => 'Bekasi', 'destination_address' => 'Kawasan Industri Bekasi',
            'planned_start_at' => $start->toISOString(), 'planned_end_at' => $start->copy()->addHours(4)->toISOString(),
            'sumber_do' => 'perusahaan_pengirim', 'lokasi_pickup_depo' => 'UTC 1', 'kota_tujuan' => 'Bekasi',
            'no_do_perusahaan' => 'FWD-2026-0001', 'nama_kapal' => 'KM Samudra', 'tgl_tiba' => now()->toDateString(),
            'no_bl' => 'BL-1001', 'no_aju' => 'AJU-1001', 'party_kontainer' => '1X40',
            'qty_packages' => 20, 'qty_metric_ton' => '12.50',
            'items' => [['cargo_type' => 'Barang umum', 'container_size' => '40ft', 'quantity' => 1, 'unit_price' => '0']],
            'file_do_perusahaan' => UploadedFile::fake()->create('surat-jalan.pdf', 100, 'application/pdf'),
        ]);

        $response->assertCreated()->assertJsonPath('data.sumber_do', 'perusahaan_pengirim')
            ->assertJsonPath('data.no_do_perusahaan', 'FWD-2026-0001')
            ->assertJsonPath('data.party_kontainer', '1X40');
        Storage::disk('public')->assertExists($response->json('data.file_do_perusahaan'));
        $this->assertDatabaseHas('delivery_orders', [
            'id' => $response->json('data.id'), 'lokasi_pickup_depo' => 'UTC 1', 'kota_tujuan' => 'Bekasi',
            'no_bl' => 'BL-1001', 'qty_packages' => 20,
        ]);
    }

    public function test_driver_receives_signed_company_do_and_waybill_links(): void
    {
        Storage::fake('public');
        $fixture = $this->makeTrip();
        $externalPath = 'external-dos/company-do.pdf';
        Storage::disk('public')->put($externalPath, '%PDF-1.4 company document');
        $fixture['order']->update([
            'driver_id' => $fixture['driver']->id, 'status_mobile' => 'siap_berangkat',
            'sumber_do' => 'perusahaan_pengirim', 'no_do_perusahaan' => 'FWD-2026-0002',
            'file_do_perusahaan' => $externalPath, 'nama_kapal' => 'KM Samudra',
            'no_bl' => 'BL-2002', 'no_aju' => 'AJU-2002',
        ]);
        $fixture['trip']->update([
            'no_surat_jalan_pjl' => 'SJ-PJL-2026-0001', 'status_sj_pjl' => 'terbit_ke_supir',
        ]);

        Sanctum::actingAs($fixture['driver_user'], ['driver:jobs']);
        $response = $this->getJson('/api/driver/orders/'.$fixture['order']->id)
            ->assertOk()->assertJsonPath('data.no_do_perusahaan', 'FWD-2026-0002')
            ->assertJsonPath('data.no_bl', 'BL-2002')
            ->assertJsonPath('data.no_aju', 'AJU-2002')
            ->assertJsonPath('data.nama_kapal', 'KM Samudra')
            ->assertJsonPath('data.no_surat_jalan_pjl', 'SJ-PJL-2026-0001');

        $this->get($response->json('data.external_do_url'))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get($response->json('data.waybill_pdf_url'))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        Storage::disk('public')->assertExists('waybills/sj-pjl-2026-0001.pdf');
        $this->assertDatabaseHas('trips', [
            'id' => $fixture['trip']->id, 'file_sj_pjl_pdf' => 'waybills/sj-pjl-2026-0001.pdf',
        ]);
    }

    private function transition(Trip $trip, string $target, int $version)
    {
        $key = (string) Str::uuid();

        return $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/driver/jobs/'.$trip->id.'/status', [
            'to_status' => $target, 'version' => $version, 'client_event_id' => $key,
        ]);
    }

    private function uploadProof(Trip $trip, string $kind, ?string $recipient = null): void
    {
        $key = (string) Str::uuid();
        $fields = ['kind' => $kind, 'client_event_id' => $key, 'file' => UploadedFile::fake()->create('proof.jpg', 10, 'image/jpeg')];
        if ($recipient !== null) {
            $fields['recipient_name'] = $recipient;
        }

        $this->withHeader('Accept', 'application/json')->withHeader('Idempotency-Key', $key)
            ->post('/api/v1/driver/jobs/'.$trip->id.'/proofs', $fields)->assertCreated();
    }

    private function makeTrip(string $status = 'assigned', int $quantity = 1): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $driverUser = User::factory()->create(['role' => 'supir', 'is_active' => true]);
        $driver = Driver::create([
            'user_id' => $driverUser->id, 'employee_code' => 'DRV-'.Str::upper(Str::random(8)),
            'phone' => '081234567890', 'license_number' => 'SIM-'.Str::upper(Str::random(8)),
            'license_type' => 'B2', 'license_expires_at' => now()->addYears(2)->toDateString(), 'is_active' => true,
        ]);
        $customer = Customer::create([
            'code' => 'CUS-'.Str::upper(Str::random(8)), 'name' => 'Customer Test',
            'billing_address' => 'Alamat test', 'phone' => '02112345678', 'is_active' => true,
        ]);
        $order = DeliveryOrder::create([
            'customer_id' => $customer->id, 'number' => 'DO-'.Str::upper(Str::random(10)),
            'order_date' => now()->toDateString(), 'origin_name' => 'Depo Jakarta', 'origin_address' => 'Jakarta',
            'destination_name' => 'Gudang Surabaya', 'destination_address' => 'Surabaya',
            'planned_start_at' => now()->addDays(2), 'planned_end_at' => now()->addDays(3),
            'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $item = DeliveryOrderItem::create([
            'delivery_order_id' => $order->id, 'cargo_type' => 'Barang umum', 'container_size' => '40ft',
            'quantity' => $quantity, 'unit_price' => '1250000.00',
        ]);
        $resources = $this->makeResources(1, $driver);
        $trip = Trip::create([
            'delivery_order_item_id' => $item->id, 'number' => 'TRP-'.Str::upper(Str::random(10)),
            'unit_id' => $resources['unit']->id, 'driver_id' => $driver->id, 'container_id' => $resources['container']->id,
            'planned_start_at' => now()->addDays(2), 'planned_end_at' => now()->addDays(2)->addHours(5),
            'status' => $status, 'created_by' => $admin->id,
            'accepted_at' => $status === 'accepted' ? now() : null,
            'completed_at' => $status === 'completed' ? now() : null,
        ]);

        return [...$resources, 'driver_user' => $driverUser, 'customer' => $customer, 'order' => $order, 'item' => $item, 'trip' => $trip];
    }

    private function makeResources(int $number, ?Driver $driver = null): array
    {
        if (! $driver) {
            $driverUser = User::factory()->create(['role' => 'supir', 'is_active' => true]);
            $driver = Driver::create([
                'user_id' => $driverUser->id, 'employee_code' => 'DRV-'.Str::upper(Str::random(8)),
                'phone' => '081234567890', 'license_number' => 'SIM-'.Str::upper(Str::random(8)),
                'license_type' => 'B2', 'license_expires_at' => now()->addYears(2)->toDateString(), 'is_active' => true,
            ]);
        }
        $unit = Unit::create([
            'code' => 'TRK-'.Str::upper(Str::random(8)), 'license_plate' => 'B '.random_int(1000, 9999).' XYZ',
            'supported_container_size' => '40ft', 'administrative_status' => 'active', 'odometer_km' => 10000,
            'inspection_valid_until' => now()->addYear()->toDateString(), 'registration_valid_until' => now()->addYear()->toDateString(),
        ]);
        $container = Container::create([
            'number' => 'CONT-'.Str::upper(Str::random(8)), 'size' => '40ft', 'condition_status' => 'good',
            'is_active' => true,
        ]);

        return ['unit' => $unit, 'driver' => $driver, 'container' => $container];
    }
}
