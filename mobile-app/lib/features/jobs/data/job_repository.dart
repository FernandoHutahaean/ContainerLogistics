import 'dart:convert';

import 'package:geolocator/geolocator.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:uuid/uuid.dart';

import '../../../core/api/api_client.dart';
import '../../../core/sync/outbox_repository.dart';
import 'job.dart';

class OrderPage {
  const OrderPage({
    required this.orders,
    this.offline = false,
    this.currentPage = 1,
    this.lastPage = 1,
  });

  final List<DriverOrder> orders;
  final bool offline;
  final int currentPage;
  final int lastPage;

  bool get hasMore => currentPage < lastPage;
}

class MutationResult {
  const MutationResult({required this.synced, this.data});

  final bool synced;
  final Map<String, dynamic>? data;
}

class NotificationPage {
  const NotificationPage({
    required this.notifications,
    this.currentPage = 1,
    this.lastPage = 1,
  });

  final List<Map<String, dynamic>> notifications;
  final int currentPage;
  final int lastPage;

  bool get hasMore => currentPage < lastPage;
}

class JobRepository {
  JobRepository(this.api, this.outbox);

  final ApiClient api;
  final OutboxRepository outbox;
  static const _uuid = Uuid();

  Future<OrderPage> list(
    int ownerId, {
    String scope = 'active',
    String? status,
    String? search,
    int page = 1,
  }) async {
    final effectiveStatus = status ?? (scope == 'history' ? 'selesai' : null);
    final normalizedSearch = search?.trim() ?? '';
    final query = <String, String>{'page': '$page', 'per_page': '50'};
    if (effectiveStatus != null && effectiveStatus.isNotEmpty)
      query['status'] = effectiveStatus;
    if (normalizedSearch.isNotEmpty) query['search'] = normalizedSearch;
    final cacheKey = _cacheKey(
      ownerId,
      scope,
      effectiveStatus,
      normalizedSearch,
      page,
    );
    try {
      final response = await api.getJson(
        '/driver/orders?${Uri(queryParameters: query).query}',
      );
      final orders = (response['data'] as List? ?? const [])
          .whereType<Map>()
          .map(
            (order) => DriverOrder.fromJson(Map<String, dynamic>.from(order)),
          )
          .toList();
      final meta = response['meta'] is Map
          ? Map<String, dynamic>.from(response['meta'] as Map)
          : const <String, dynamic>{};
      final currentPage = _pageNumber(meta['current_page'], page);
      final lastPage = _pageNumber(meta['last_page'], currentPage);
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(cacheKey, jsonEncode(orders.map(_toJson).toList()));
      return OrderPage(
        orders: orders,
        currentPage: currentPage,
        lastPage: lastPage,
      );
    } on ApiFailure catch (error) {
      if (error.status == 401 || error.status == 403) rethrow;
      final encoded = (await SharedPreferences.getInstance()).getString(
        cacheKey,
      );
      if (encoded == null) rethrow;
      return OrderPage(
        orders: (jsonDecode(encoded) as List)
            .whereType<Map>()
            .map(
              (order) => DriverOrder.fromJson(Map<String, dynamic>.from(order)),
            )
            .toList(),
        offline: true,
        currentPage: page,
      );
    }
  }

  int _pageNumber(dynamic value, int fallback) => switch (value) {
    int number => number,
    String text => int.tryParse(text) ?? fallback,
    _ => fallback,
  };

  Future<DriverOrder> get(int id) async {
    final response = await api.getJson('/driver/orders/$id');
    return DriverOrder.fromJson(
      Map<String, dynamic>.from(response['data'] as Map),
    );
  }

  Future<DriverOrder> start(
    DriverOrder order,
    String container,
    Position position, {
    String? seal,
  }) async {
    final response = await api.postJson('/driver/orders/${order.id}/start', {
      'nomor_kontainer': container.trim().toUpperCase(),
      if (seal != null && seal.trim().isNotEmpty) 'nomor_segel': seal.trim(),
      'latitude': position.latitude,
      'longitude': position.longitude,
    });
    return DriverOrder.fromJson(
      Map<String, dynamic>.from(response['data'] as Map),
    );
  }

  Future<MutationResult> uploadPhoto({
    required DriverOrder order,
    required int ownerId,
    required String stage,
    required String proofKind,
    required String filePath,
    required Position position,
    required DateTime capturedAt,
  }) async {
    final key = _uuid.v4();
    final fields = <String, String>{
      'tahap_foto': stage,
      'jenis_bukti': proofKind,
      'latitude': '${position.latitude}',
      'longitude': '${position.longitude}',
      'captured_at': capturedAt.toUtc().toIso8601String(),
    };
    try {
      final response = await api.uploadFile(
        '/driver/orders/${order.id}/upload-photo',
        filePath,
        fields,
        idempotencyKey: key,
      );
      return MutationResult(
        synced: true,
        data: response['data'] is Map
            ? Map<String, dynamic>.from(response['data'] as Map)
            : null,
      );
    } on ApiFailure catch (error) {
      if (!error.isRetryable) rethrow;
      await outbox.enqueueUpload(
        ownerId: ownerId,
        tripId: order.id,
        path: '/driver/orders/${order.id}/upload-photo',
        fields: fields,
        filePath: filePath,
        key: key,
      );
      return const MutationResult(synced: false);
    }
  }

  Future<DriverOrder> checkInCheckpoint(
    int id,
    String code,
    Position position, {
    int? ownerId,
    DriverOrder? currentOrder,
    String? photoPath,
    String? notes,
  }) async {
    final nowUtc = DateTime.now().toUtc().toIso8601String();
    final key = 'cp_${id}_$code';
    final payload = <String, dynamic>{
      'kode_checkpoint': code,
      'latitude': position.latitude,
      'longitude': position.longitude,
      'accuracy_m': position.accuracy,
      'is_mock_location': position.isMocked,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      'checked_in_at': nowUtc,
    };
    try {
      Map<String, dynamic> response;
      if (photoPath != null && photoPath.isNotEmpty) {
        final fields = <String, String>{
          'kode_checkpoint': code,
          'latitude': '${position.latitude}',
          'longitude': '${position.longitude}',
          'accuracy_m': '${position.accuracy}',
          'is_mock_location': position.isMocked ? '1' : '0',
          if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
          'checked_in_at': nowUtc,
        };
        response = await api.uploadFile(
          '/driver/orders/$id/checkpoints',
          photoPath,
          fields,
          idempotencyKey: key,
        );
      } else {
        response = await api.postJson(
          '/driver/orders/$id/checkpoints',
          payload,
          idempotencyKey: key,
        );
      }
      return DriverOrder.fromJson(
        Map<String, dynamic>.from(response['data'] as Map),
      );
    } on ApiFailure catch (error) {
      if (!error.isRetryable || ownerId == null || currentOrder == null) {
        rethrow;
      }
      if (photoPath != null && photoPath.isNotEmpty) {
        await outbox.enqueueUpload(
          ownerId: ownerId,
          tripId: id,
          path: '/driver/orders/$id/checkpoints',
          fields: {
            'kode_checkpoint': code,
            'latitude': '${position.latitude}',
            'longitude': '${position.longitude}',
            'accuracy_m': '${position.accuracy}',
            'is_mock_location': position.isMocked ? '1' : '0',
            if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
            'checked_in_at': nowUtc,
          },
          filePath: photoPath,
          key: key,
        );
      } else {
        await outbox.enqueueJson(
          ownerId: ownerId,
          tripId: id,
          path: '/driver/orders/$id/checkpoints',
          payload: payload,
          key: key,
        );
      }
      final updatedCheckpoints = [
        ...currentOrder.checkpoints,
        {
          'kode_checkpoint': code,
          'latitude': position.latitude,
          'longitude': position.longitude,
          'accuracy_m': position.accuracy,
          'is_mock_location': position.isMocked,
          if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
          'checked_in_at': nowUtc,
          'pending_sync': true,
        },
      ];
      final updatedJson = _toJson(currentOrder);
      updatedJson['checkpoints'] = updatedCheckpoints;
      if (code == 'CP6_SELESAI') {
        updatedJson['status'] = 'selesai';
      }
      return DriverOrder.fromJson(updatedJson);
    }
  }

  Future<DriverOrder> complete(int id) async {
    final response = await api.postJson(
      '/driver/orders/$id/complete',
      const {},
    );
    return DriverOrder.fromJson(
      Map<String, dynamic>.from(response['data'] as Map),
    );
  }

  Future<bool> sendLocation(
    DriverOrder order,
    Position point,
    int ownerId,
  ) async {
    final key = _uuid.v4();
    final payload = <String, dynamic>{
      'delivery_order_id': order.id,
      'points': [
        {
          'latitude': point.latitude,
          'longitude': point.longitude,
          'speed': point.speed >= 0 ? point.speed * 3.6 : null,
          'recorded_at': point.timestamp.toUtc().toIso8601String(),
        },
      ],
    };
    try {
      await api.postJson('/driver/gps-logs', payload, idempotencyKey: key);
      return true;
    } on ApiFailure catch (error) {
      if (error.status == 409) rethrow;
      if (!error.isRetryable) rethrow;
      await outbox.enqueueJson(
        ownerId: ownerId,
        tripId: order.id,
        path: '/driver/gps-logs',
        payload: payload,
        key: key,
      );
      return false;
    }
  }

  Future<Map<String, dynamic>> unitStatus() async {
    final response = await api.getJson('/driver/unit-status');
    return Map<String, dynamic>.from(response['data'] as Map);
  }

  Future<String> updateDutyStatus(String status) async {
    final response = await api.postJson('/driver/duty-status', {
      'status_tugas': status,
    });
    final data = response['data'] is Map
        ? Map<String, dynamic>.from(response['data'] as Map)
        : const <String, dynamic>{};
    return '${data['status_tugas'] ?? status}';
  }

  Future<Map<String, dynamic>> reportUnitIssue({
    required String category,
    required String severity,
    required String description,
    String? photoPath,
  }) async {
    final key = _uuid.v4();
    if (photoPath != null && photoPath.isNotEmpty) {
      final response = await api.uploadFile(
        '/driver/unit-issues',
        photoPath,
        {
          'category': category,
          'severity': severity,
          'description': description.trim(),
        },
        idempotencyKey: key,
      );
      return response['data'] is Map
          ? Map<String, dynamic>.from(response['data'] as Map)
          : const {};
    }
    final response = await api.postJson('/driver/unit-issues', {
      'category': category,
      'severity': severity,
      'description': description.trim(),
    }, idempotencyKey: key);
    return response['data'] is Map
        ? Map<String, dynamic>.from(response['data'] as Map)
        : const {};
  }

  Future<List<Map<String, dynamic>>> fetchLocations() async {
    final response = await api.getJson('/locations');
    return (response['data'] as List? ?? const [])
        .whereType<Map>()
        .map((item) => Map<String, dynamic>.from(item))
        .toList();
  }

  Future<NotificationPage> notifications({int page = 1}) async {
    final query = Uri(queryParameters: {'page': '$page', 'per_page': '20'});
    final response = await api.getJson('/driver/notifications?$query');
    final meta = response['meta'] is Map
        ? Map<String, dynamic>.from(response['meta'] as Map)
        : const <String, dynamic>{};
    final currentPage = _pageNumber(meta['current_page'], page);
    return NotificationPage(
      notifications: (response['data'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(),
      currentPage: currentPage,
      lastPage: _pageNumber(meta['last_page'], currentPage),
    );
  }

  Future<void> markNotificationRead(String id) async =>
      api.postJson('/driver/notifications/$id/read', const {});

  Future<void> markAllNotificationsRead() async =>
      api.postJson('/driver/notifications/read-all', const {});

  Future<SyncReport> sync(int ownerId) => outbox.sync(ownerId, api);

  Future<int> pendingCount(int ownerId) => outbox.pendingCount(ownerId);

  String repositoryUrl(String value) => api.resolveStorageUrl(value);

  String applicationUrl(String value) => api.resolveApplicationUrl(value);

  String _cacheKey(
    int ownerId,
    String scope,
    String? status,
    String search,
    int page,
  ) {
    final statusKey = status ?? 'all';
    final searchKey = Uri.encodeComponent(search.toLowerCase());
    return 'driver_orders_${ownerId}_${scope}_${statusKey}_${searchKey}_$page';
  }

  Map<String, dynamic> _toJson(DriverOrder order) => {
    'id': order.id,
    'nomor_do': order.number,
    'status': order.status,
    'customer': order.customer,
    'unit': order.unit,
    'nomor_kontainer': order.containerNumber,
    'ukuran_kontainer': order.containerSize,
    'nomor_segel': order.sealNumber,
    'nomor_npe': order.npeNumber,
    'sumber_do': order.sourceDo,
    'no_do_perusahaan': order.companyDoNumber,
    'no_bl': order.billOfLading,
    'no_aju': order.customsReference,
    'nama_kapal': order.vesselName,
    'external_do_url': order.externalDoUrl,
    'waybill_pdf_url': order.waybillPdfUrl,
    'no_surat_jalan_pjl': order.waybillNumber,
    'catatan_muatan': order.cargoNotes,
    'lokasi_depo_asal': order.origin,
    'depo_kembali': order.returnDepot,
    'lokasi_tujuan': order.destination,
    'tanggal_muat': order.loadDate,
    'waktu_mulai_gps': order.startedAt,
    'waktu_selesai': order.completedAt,
    'photos': order.photos,
    'checkpoints': order.checkpoints,
  };
}
