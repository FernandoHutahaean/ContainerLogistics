import 'package:intl/intl.dart';

const driverCheckpointStages = <(String, String)>[
  ('CP1_BERANGKAT', 'Berangkat dari Pool'),
  ('CP2_TIBA_DEPO', 'Tiba di Depo Pengambilan'),
  ('CP3_KELUAR_DEPO', 'Keluar Depo menuju Customer'),
  ('CP4_TIBA_TUJUAN', 'Tiba & bongkar di Gudang Customer'),
  ('CP5_KEMBALI_DEPO', 'Kembali ke Depo Pengembalian'),
  ('CP6_SELESAI', 'Selesai drop kontainer kosong'),
];

class DriverOrder {
  DriverOrder.fromJson(Map<String, dynamic> json)
    : id = int.tryParse('${json['id'] ?? 0}') ?? 0,
      number = '${json['nomor_do'] ?? '-'}',
      status = '${json['status'] ?? 'siap_berangkat'}',
      customer = _map(json['customer']),
      unit = _map(json['unit']),
      containerNumber = '${json['nomor_kontainer'] ?? ''}',
      containerSize = '${json['ukuran_kontainer'] ?? '-'}',
      sealNumber = '${json['nomor_segel'] ?? ''}',
      npeNumber = '${json['nomor_npe'] ?? ''}',
      sourceDo = '${json['sumber_do'] ?? 'perusahaan_pengirim'}',
      companyDoNumber = '${json['no_do_perusahaan'] ?? ''}',
      billOfLading = '${json['no_bl'] ?? ''}',
      customsReference = '${json['no_aju'] ?? ''}',
      vesselName = '${json['nama_kapal'] ?? ''}',
      arrivalDate = json['tgl_tiba']?.toString() ?? '',
      externalDoUrl = json['external_do_url']?.toString() ?? '',
      waybillPdfUrl = json['waybill_pdf_url']?.toString() ?? '',
      waybillNumber = '${json['no_surat_jalan_pjl'] ?? ''}',
      cargoNotes = '${json['catatan_muatan'] ?? ''}',
      origin = '${json['lokasi_depo_asal'] ?? json['lokasi_pickup_depo'] ?? '-'}',
      returnDepot = '${json['depo_kembali'] ?? json['lokasi_pickup_depo'] ?? json['lokasi_depo_asal'] ?? '-'}',
      destination = '${json['lokasi_tujuan'] ?? '-'}',
      loadDate = '${json['tanggal_muat'] ?? ''}',
      startedAt = '${json['waktu_mulai_gps'] ?? ''}',
      completedAt = '${json['waktu_selesai'] ?? ''}',
      gpsIntervalSeconds = int.tryParse('${json['gps_interval_seconds'] ?? 15}') ?? 15,
      photos = (json['photos'] as List? ?? const [])
          .whereType<Map>()
          .map((photo) => Map<String, dynamic>.from(photo))
          .toList(growable: false),
      checkpoints = (json['checkpoints'] as List? ?? const [])
          .whereType<Map>()
          .map((checkpoint) => Map<String, dynamic>.from(checkpoint))
          .toList(growable: false);

  final int id;
  final String number;
  final String status;
  final Map<String, dynamic> customer;
  final Map<String, dynamic> unit;
  final String containerNumber;
  final String containerSize;
  final String sealNumber;
  final String npeNumber;
  final String sourceDo;
  final String companyDoNumber;
  final String billOfLading;
  final String customsReference;
  final String vesselName;
  final String arrivalDate;
  final String externalDoUrl;
  final String waybillPdfUrl;
  final String waybillNumber;
  final String cargoNotes;
  final String origin;
  final String returnDepot;
  final String destination;
  final String loadDate;
  final String startedAt;
  final String completedAt;
  final int gpsIntervalSeconds;
  final List<Map<String, dynamic>> photos;
  final List<Map<String, dynamic>> checkpoints;

  String get customerName => '${customer['nama_perusahaan'] ?? '-'}';
  String get plateNumber => '${unit['nomor_polisi'] ?? '-'}';
  bool get isInTransit => status == 'dalam_perjalanan';
  bool get isComplete => status == 'selesai';
  bool get canStart => status == 'siap_berangkat';
  int get photoCount => photos.length;
  int get completedCheckpointCount => checkpoints.length;
  bool get hasAllCustomerProofs =>
      photoAt('foto_kontainer') != null &&
      photoAt('foto_segel') != null &&
      photoAt('surat_jalan_ttd') != null;
  String? get nextCheckpointCode {
    for (final checkpoint in driverCheckpointStages) {
      if (!hasCheckpoint(checkpoint.$1)) return checkpoint.$1;
    }
    return null;
  }

  String get arrivalDateLabel {
    final date = DateTime.tryParse(arrivalDate);
    return date == null ? '-' : DateFormat('d MMMM yyyy', 'id_ID').format(date);
  }

  bool hasCheckpoint(String code) =>
      checkpoints.any((checkpoint) => checkpoint['kode_checkpoint'] == code);

  Map<String, dynamic>? photoAt(String kind) {
    const oldStages = {
      'foto_kontainer': 'ambil_depo',
      'foto_segel': 'tiba_tujuan',
      'surat_jalan_ttd': 'kembali_depo',
    };
    for (final photo in photos) {
      if (photo['jenis_bukti'] == kind ||
          photo['tahap_foto'] == kind ||
          photo['tahap_foto'] == oldStages[kind]) {
        return photo;
      }
    }
    return null;
  }

  static Map<String, dynamic> _map(Object? value) => value is Map
      ? Map<String, dynamic>.from(value)
      : const <String, dynamic>{};
}

String orderStatusLabel(String status) => switch (status) {
  'siap_berangkat' => 'Siap Berangkat',
  'dalam_perjalanan' => 'Dalam Perjalanan',
  'selesai' => 'Selesai',
  'dibatalkan' => 'Dibatalkan',
  _ => status,
};