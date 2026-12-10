import 'package:container_driver/features/jobs/data/job.dart';
import 'package:container_driver/features/jobs/data/job_repository.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  test('parses driver order contract and proof stages', () {
    final order = DriverOrder.fromJson({
      'id': 5,
      'nomor_do': 'DO-2026-0005',
      'status': 'dalam_perjalanan',
      'customer': {'nama_perusahaan': 'PT Contoh'},
      'unit': {'nomor_polisi': 'B 9127 PJL'},
      'ukuran_kontainer': '20ft',
      'lokasi_depo_asal': 'Depo Marunda',
      'lokasi_tujuan': 'Bandung',
      'sumber_do': 'perusahaan_pengirim',
      'no_do_perusahaan': 'FWD-2026-0001',
      'no_bl': 'BL-1001',
      'no_aju': 'AJU-1001',
      'nama_kapal': 'KM Samudra',
      'tgl_tiba': '2026-11-23',
      'external_do_url': '/driver/documents/delivery-orders/5/external?signature=test',
      'waybill_pdf_url': '/driver/documents/trips/9/waybill?signature=test',
      'photos': [
        {'tahap_foto': 'ambil_depo', 'status_verifikasi': 'terverifikasi'},
        {'tahap_foto': 'tiba_tujuan', 'status_verifikasi': 'menunggu'},
      ],
    });

    expect(order.id, 5);
    expect(order.isInTransit, isTrue);
    expect(order.customerName, 'PT Contoh');
    expect(order.plateNumber, 'B 9127 PJL');
    expect(order.companyDoNumber, 'FWD-2026-0001');
    expect(order.billOfLading, 'BL-1001');
    expect(order.customsReference, 'AJU-1001');
    expect(order.vesselName, 'KM Samudra');
    expect(order.arrivalDateLabel, '23 November 2026');
    expect(order.externalDoUrl, contains('/driver/documents/'));
    expect(order.waybillPdfUrl, contains('/waybill?signature='));
    expect(order.photoAt('ambil_depo')?['status_verifikasi'], 'terverifikasi');
    expect(order.photoAt('kembali_depo'), isNull);
  });

  test('parses return depot and checkpoint progress', () {
    final order = DriverOrder.fromJson({
      'id': 6,
      'lokasi_pickup_depo': 'Depo Cakung',
      'depo_kembali': 'Depo Marunda',
      'checkpoints': [
        {'kode_checkpoint': 'CP1_BERANGKAT'},
        {'kode_checkpoint': 'CP2_TIBA_DEPO'},
      ],
      'photos': [
        {'jenis_bukti': 'foto_kontainer'},
        {'jenis_bukti': 'foto_segel'},
        {'jenis_bukti': 'surat_jalan_ttd'},
      ],
    });

    expect(order.returnDepot, 'Depo Marunda');
    expect(order.nextCheckpointCode, 'CP3_KELUAR_DEPO');
    expect(order.hasAllCustomerProofs, isTrue);
  });

  test('pagination models expose whether more results are available', () {
    const orders = OrderPage(orders: [], currentPage: 1, lastPage: 2);
    const notifications = NotificationPage(
      notifications: [],
      currentPage: 2,
      lastPage: 2,
    );

    expect(orders.hasMore, isTrue);
    expect(notifications.hasMore, isFalse);
  });
}
