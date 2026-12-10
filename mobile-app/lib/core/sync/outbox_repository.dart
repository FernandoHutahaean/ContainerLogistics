import 'dart:convert';
import 'dart:io';

import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

import '../api/api_client.dart';

class SyncReport {
  const SyncReport({this.synced = 0, this.blocked = 0, this.pending = 0});

  final int synced;
  final int blocked;
  final int pending;
}

class OutboxRepository {
  static Database? _database;
  Future<SyncReport>? _syncInFlight;

  Future<Database> get _db async {
    if (_database != null) return _database!;
    final directory = await getDatabasesPath();
    _database = await openDatabase(
      p.join(directory, 'driver-outbox.db'),
      version: 1,
      onCreate: (db, version) async {
        await db.execute('''
          CREATE TABLE pending_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            owner_id INTEGER NOT NULL,
            trip_id INTEGER NOT NULL,
            method TEXT NOT NULL,
            path TEXT NOT NULL,
            payload_json TEXT NOT NULL,
            idempotency_key TEXT NOT NULL,
            file_path TEXT,
            created_at TEXT NOT NULL,
            UNIQUE(owner_id, idempotency_key)
          )
        ''');
        await db.execute(
          'CREATE INDEX pending_requests_owner ON pending_requests(owner_id, id)',
        );
      },
    );
    return _database!;
  }

  Future<void> enqueueJson({
    required int ownerId,
    required int tripId,
    required String path,
    required Map<String, dynamic> payload,
    required String key,
  }) async {
    final db = await _db;
    await db.insert('pending_requests', {
      'owner_id': ownerId,
      'trip_id': tripId,
      'method': 'POST',
      'path': path,
      'payload_json': jsonEncode(payload),
      'idempotency_key': key,
      'created_at': DateTime.now().toUtc().toIso8601String(),
    }, conflictAlgorithm: ConflictAlgorithm.ignore);
  }

  Future<void> enqueueUpload({
    required int ownerId,
    required int tripId,
    required String path,
    required Map<String, String> fields,
    required String filePath,
    required String key,
  }) async {
    final directory = await getApplicationDocumentsDirectory();
    final outboxDirectory = Directory(p.join(directory.path, 'outbox'));
    await outboxDirectory.create(recursive: true);
    final extension = p.extension(filePath);
    final storedPath = p.join(outboxDirectory.path, '$key$extension');
    if (!await File(storedPath).exists()) await File(filePath).copy(storedPath);
    final db = await _db;
    await db.insert('pending_requests', {
      'owner_id': ownerId,
      'trip_id': tripId,
      'method': 'POST',
      'path': path,
      'payload_json': jsonEncode(fields),
      'idempotency_key': key,
      'file_path': storedPath,
      'created_at': DateTime.now().toUtc().toIso8601String(),
    }, conflictAlgorithm: ConflictAlgorithm.ignore);
  }

  Future<int> pendingCount(int ownerId) async {
    final rows = await (await _db).rawQuery(
      'SELECT COUNT(*) AS total FROM pending_requests WHERE owner_id = ?',
      [ownerId],
    );
    return Sqflite.firstIntValue(rows) ?? 0;
  }

  Future<bool> hasPendingStatus(int ownerId, int tripId) async {
    final rows = await (await _db).rawQuery(
      'SELECT COUNT(*) AS total FROM pending_requests WHERE owner_id = ? AND trip_id = ? AND path LIKE ?',
      [ownerId, tripId, '%/status'],
    );
    return (Sqflite.firstIntValue(rows) ?? 0) > 0;
  }

  Future<bool> hasPendingPath(int ownerId, int tripId, String path) async {
    final rows = await (await _db).rawQuery(
      'SELECT COUNT(*) AS total FROM pending_requests WHERE owner_id = ? AND trip_id = ? AND path = ?',
      [ownerId, tripId, path],
    );
    return (Sqflite.firstIntValue(rows) ?? 0) > 0;
  }

  Future<bool> hasPendingPrecondition(int ownerId, int tripId) async {
    final rows = await (await _db).rawQuery(
      'SELECT COUNT(*) AS total FROM pending_requests WHERE owner_id = ? AND trip_id = ? AND (path LIKE ? OR path LIKE ? OR path LIKE ?)',
      [ownerId, tripId, '%/start', '%/checkpoints', '%/upload-photo'],
    );
    return (Sqflite.firstIntValue(rows) ?? 0) > 0;
  }

  Future<void> clearOwner(int ownerId) async {
    final db = await _db;
    final rows = await db.query(
      'pending_requests',
      where: 'owner_id = ?',
      whereArgs: [ownerId],
    );
    for (final row in rows) {
      final filePath = row['file_path'] as String?;
      if (filePath != null) {
        final file = File(filePath);
        if (await file.exists()) await file.delete();
      }
    }
    await db.delete(
      'pending_requests',
      where: 'owner_id = ?',
      whereArgs: [ownerId],
    );
  }

  Future<SyncReport> sync(int ownerId, ApiClient api) {
    final running = _syncInFlight;
    if (running != null) return running;
    final future = _runSync(ownerId, api);
    _syncInFlight = future;
    future.whenComplete(() {
      if (identical(_syncInFlight, future)) _syncInFlight = null;
    });
    return future;
  }

  Future<SyncReport> _runSync(int ownerId, ApiClient api) async {
    final db = await _db;
    final requests = await db.query(
      'pending_requests',
      where: 'owner_id = ?',
      whereArgs: [ownerId],
      orderBy: 'id ASC',
    );
    var synced = 0;
    var blocked = 0;
    for (var index = 0; index < requests.length; index++) {
      final row = requests[index];
      try {
        final payload =
            jsonDecode(row['payload_json']! as String) as Map<String, dynamic>;
        final filePath = row['file_path'] as String?;
        final batchRows = <Map<String, Object?>>[row];
        if (filePath == null &&
            row['path'] == '/driver/gps-logs' &&
            payload['points'] is List) {
          final points = List<dynamic>.from(payload['points'] as List);
          while (index + batchRows.length < requests.length &&
              points.length < 100) {
            final next = requests[index + batchRows.length];
            if (next['path'] != row['path'] ||
                next['trip_id'] != row['trip_id'] ||
                next['file_path'] != null) {
              break;
            }
            final nextPayload =
                jsonDecode(next['payload_json']! as String)
                    as Map<String, dynamic>;
            if (nextPayload['delivery_order_id'] !=
                    payload['delivery_order_id'] ||
                nextPayload['points'] is! List) {
              break;
            }
            final nextPoints = nextPayload['points'] as List;
            if (points.length + nextPoints.length > 100) break;
            points.addAll(nextPoints);
            batchRows.add(next);
          }
          payload['points'] = points;
        }
        if (filePath == null) {
          await api.postJson(
            row['path']! as String,
            payload,
            idempotencyKey: row['idempotency_key']! as String,
          );
        } else {
          await api.uploadFile(
            row['path']! as String,
            filePath,
            payload.map((key, value) => MapEntry(key, '$value')),
            idempotencyKey: row['idempotency_key']! as String,
          );
        }
        for (final batchRow in batchRows) {
          await _removeRow(db, batchRow);
          synced++;
        }
        index += batchRows.length - 1;
      } on ApiFailure catch (error) {
        if (error.isRetryable || error.status == 401) break;
        await _removeRow(db, row);
        blocked++;
      }
    }
    return SyncReport(
      synced: synced,
      blocked: blocked,
      pending: await pendingCount(ownerId),
    );
  }

  Future<void> _removeRow(Database db, Map<String, Object?> row) async {
    await db.delete(
      'pending_requests',
      where: 'id = ?',
      whereArgs: [row['id']],
    );
    final filePath = row['file_path'] as String?;
    if (filePath != null) {
      final file = File(filePath);
      if (await file.exists()) await file.delete();
    }
  }

  String newKey() => const Uuid().v4();
}
