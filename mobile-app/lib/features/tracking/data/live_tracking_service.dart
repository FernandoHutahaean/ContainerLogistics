import 'dart:async';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';

import '../../../core/api/api_client.dart';
import '../../../core/sync/outbox_repository.dart';
import '../../jobs/data/job.dart';
import '../../jobs/data/job_repository.dart';

class LocationAccessFailure implements Exception {
  const LocationAccessFailure(
    this.message, {
    this.openSettings = false,
    this.openLocationSettings = false,
  });

  final String message;
  final bool openSettings;
  final bool openLocationSettings;

  @override
  String toString() => message;
}

class LiveTrackingService extends ChangeNotifier {
  LiveTrackingService(this.repository);

  final JobRepository repository;
  DriverOrder? activeOrder;
  Position? position;
  final List<Position> path = [];
  bool active = false;
  bool syncing = false;
  bool connected = true;
  int queuedPoints = 0;
  String? error;
  Stream<Position>? _positionStream;
  StreamSubscription<Position>? _subscription;
  bool _handlingPoint = false;

  static Future<Position> currentPosition() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      throw const LocationAccessFailure(
        'Aktifkan layanan lokasi untuk memulai perjalanan.',
        openLocationSettings: true,
      );
    }
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied)
      permission = await Geolocator.requestPermission();
    if (permission == LocationPermission.deniedForever) {
      throw const LocationAccessFailure(
        'Izin lokasi ditolak permanen. Buka pengaturan aplikasi untuk mengaktifkannya.',
        openSettings: true,
      );
    }
    if (permission == LocationPermission.denied) {
      throw const LocationAccessFailure(
        'Izin lokasi diperlukan untuk memulai dan merekam perjalanan.',
      );
    }
    return Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high),
    );
  }

  Future<void> resumeActiveOrder(int ownerId) async {
    if (active) return;
    try {
      final page = await repository.list(ownerId, status: 'dalam_perjalanan');
      if (page.orders.isNotEmpty) await start(page.orders.first, ownerId);
    } on ApiFailure catch (failure) {
      error = failure.message;
      notifyListeners();
    }
  }

  Future<void> start(
    DriverOrder order,
    int ownerId, {
    Position? initialPosition,
  }) async {
    await stop(clearOrder: false);
    activeOrder = order;
    error = null;
    active = true;
    notifyListeners();
    final settings = Platform.isAndroid
        ? AndroidSettings(
            accuracy: LocationAccuracy.high,
            distanceFilter: 0,
            intervalDuration: Duration(
              seconds: order.gpsIntervalSeconds.clamp(10, 15),
            ),
            foregroundNotificationConfig: const ForegroundNotificationConfig(
              notificationTitle: 'PJL - Perjalanan Aktif',
              notificationText: 'Lokasi perjalanan sedang direkam otomatis.',
              notificationChannelName: 'Pelacakan perjalanan',
              enableWakeLock: true,
              setOngoing: true,
            ),
          )
        : const LocationSettings(
            accuracy: LocationAccuracy.high,
            distanceFilter: 0,
          );
    _positionStream = Geolocator.getPositionStream(locationSettings: settings);
    _subscription = _positionStream!.listen(
      (point) => _recordPoint(order, point, ownerId),
      onError: (Object exception) {
        error = 'Lokasi tidak dapat diperbarui. Periksa izin GPS perangkat.';
        notifyListeners();
      },
    );
    try {
      final point = initialPosition ?? await currentPosition();
      await _recordPoint(order, point, ownerId);
    } on LocationAccessFailure catch (failure) {
      error = failure.message;
      await stop(clearOrder: false);
      rethrow;
    }
  }

  Future<void> setNetworkAvailable(bool available, int? ownerId) async {
    connected = available;
    if (ownerId != null) {
      queuedPoints = await repository.pendingCount(ownerId);
    }
    notifyListeners();
    if (available && ownerId != null) {
      await manualSync(ownerId);
    }
  }

  Future<SyncReport> manualSync(int ownerId) async {
    if (syncing) {
      return SyncReport(pending: await repository.pendingCount(ownerId));
    }
    syncing = true;
    notifyListeners();
    try {
      final report = await repository.sync(ownerId);
      queuedPoints = report.pending;
      if (report.synced > 0 || report.pending == 0) {
        connected = true;
        error = null;
      }
      return report;
    } on ApiFailure catch (failure) {
      if (failure.status == 0) connected = false;
      error = failure.message;
      queuedPoints = await repository.pendingCount(ownerId);
      return SyncReport(pending: queuedPoints);
    } finally {
      syncing = false;
      notifyListeners();
    }
  }

  Future<void> refreshQueueCount(int ownerId) async {
    queuedPoints = await repository.pendingCount(ownerId);
    notifyListeners();
  }

  Future<void> stop({bool clearOrder = true}) async {
    active = false;
    await _subscription?.cancel();
    _subscription = null;
    _positionStream = null;
    if (clearOrder) activeOrder = null;
    notifyListeners();
  }

  Future<void> _recordPoint(
    DriverOrder order,
    Position point,
    int ownerId,
  ) async {
    if (!active || _handlingPoint) return;
    _handlingPoint = true;
    position = point;
    path.add(point);
    if (path.length > 100) path.removeAt(0);
    syncing = true;
    notifyListeners();
    try {
      connected = await repository.sendLocation(order, point, ownerId);
      queuedPoints = await repository.pendingCount(ownerId);
      error = null;
    } on ApiFailure catch (failure) {
      error = failure.message;
      if (failure.status == 409) await stop(clearOrder: false);
    } finally {
      syncing = false;
      _handlingPoint = false;
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _subscription?.cancel();
    super.dispose();
  }
}
