import 'package:uuid/uuid.dart';

import '../../../core/api/api_client.dart';
import '../../../core/sync/outbox_repository.dart';

class ChatMessageItem {
  const ChatMessageItem({
    required this.id,
    required this.senderRole,
    required this.senderName,
    required this.messageType,
    required this.body,
    this.attachmentUrl,
    this.metadata = const {},
    this.readAt,
    required this.createdAt,
    this.pendingSync = false,
  });

  final int id;
  final String senderRole;
  final String senderName;
  final String messageType;
  final String body;
  final String? attachmentUrl;
  final Map<String, dynamic> metadata;
  final String? readAt;
  final String createdAt;
  final bool pendingSync;

  bool get isDriver => senderRole == 'driver';
  bool get isSystem => senderRole == 'system';

  factory ChatMessageItem.fromJson(Map<String, dynamic> json) =>
      ChatMessageItem(
        id: int.tryParse('${json['id'] ?? 0}') ?? 0,
        senderRole: '${json['sender_role'] ?? 'admin'}',
        senderName: '${json['sender_name'] ?? 'Admin Operasional'}',
        messageType: '${json['message_type'] ?? 'text'}',
        body: '${json['body'] ?? ''}',
        attachmentUrl: json['attachment_url']?.toString(),
        metadata: json['metadata'] is Map
            ? Map<String, dynamic>.from(json['metadata'] as Map)
            : const {},
        readAt: json['read_at']?.toString(),
        createdAt: '${json['created_at'] ?? ''}',
        pendingSync: json['pending_sync'] == true,
      );
}

class ChatThreadData {
  const ChatThreadData({
    required this.conversationId,
    required this.unreadDriver,
    required this.messages,
  });

  final int conversationId;
  final int unreadDriver;
  final List<ChatMessageItem> messages;
}

class ChatRepository {
  ChatRepository(this.api, this.outbox);

  final ApiClient api;
  final OutboxRepository outbox;
  static const _uuid = Uuid();

  Future<ChatThreadData> fetchMessages() async {
    final response = await api.getJson('/driver/chat/messages');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    final conv = data['conversation'] is Map
        ? Map<String, dynamic>.from(data['conversation'] as Map)
        : const <String, dynamic>{};
    final list = (data['messages'] as List? ?? const [])
        .whereType<Map>()
        .map((m) => ChatMessageItem.fromJson(Map<String, dynamic>.from(m)))
        .toList();
    return ChatThreadData(
      conversationId:
          int.tryParse('${data['conversation_id'] ?? conv['id'] ?? 0}') ?? 0,
      unreadDriver:
          int.tryParse(
            '${data['unread_count'] ?? conv['unread_driver'] ?? 0}',
          ) ??
          0,
      messages: list,
    );
  }

  Future<ChatMessageItem> sendText({
    required int ownerId,
    required String body,
    int? deliveryOrderId,
  }) async {
    final key = _uuid.v4();
    final payload = <String, dynamic>{
      'message_type': 'text',
      'body': body.trim(),
      if (deliveryOrderId != null) 'delivery_order_id': deliveryOrderId,
    };
    try {
      final response = await api.postJson(
        '/driver/chat/messages',
        payload,
        idempotencyKey: key,
      );
      return ChatMessageItem.fromJson(
        Map<String, dynamic>.from(response['data'] as Map),
      );
    } on ApiFailure catch (error) {
      if (!error.isRetryable) rethrow;
      await outbox.enqueueJson(
        ownerId: ownerId,
        tripId: deliveryOrderId ?? 0,
        path: '/driver/chat/messages',
        payload: payload,
        key: key,
      );
      return ChatMessageItem(
        id: -DateTime.now().millisecondsSinceEpoch,
        senderRole: 'driver',
        senderName: 'Saya',
        messageType: 'text',
        body: body.trim(),
        createdAt: DateTime.now().toUtc().toIso8601String(),
        pendingSync: true,
      );
    }
  }

  Future<ChatMessageItem> sendLocation({
    required int ownerId,
    required double latitude,
    required double longitude,
    String? label,
    int? deliveryOrderId,
  }) async {
    final key = _uuid.v4();
    final payload = <String, dynamic>{
      'message_type': 'location',
      'body': label ??
          'Lokasi GPS Terkini: ${latitude.toStringAsFixed(5)}, ${longitude.toStringAsFixed(5)}',
      'latitude': latitude,
      'longitude': longitude,
      if (deliveryOrderId != null) 'delivery_order_id': deliveryOrderId,
    };
    try {
      final response = await api.postJson(
        '/driver/chat/messages',
        payload,
        idempotencyKey: key,
      );
      return ChatMessageItem.fromJson(
        Map<String, dynamic>.from(response['data'] as Map),
      );
    } on ApiFailure catch (error) {
      if (!error.isRetryable) rethrow;
      await outbox.enqueueJson(
        ownerId: ownerId,
        tripId: deliveryOrderId ?? 0,
        path: '/driver/chat/messages',
        payload: payload,
        key: key,
      );
      return ChatMessageItem(
        id: -DateTime.now().millisecondsSinceEpoch,
        senderRole: 'driver',
        senderName: 'Saya',
        messageType: 'location',
        body: '${payload['body']}',
        metadata: {'latitude': latitude, 'longitude': longitude},
        createdAt: DateTime.now().toUtc().toIso8601String(),
        pendingSync: true,
      );
    }
  }

  Future<ChatMessageItem> sendImage({
    required int ownerId,
    required String filePath,
    String? caption,
    int? deliveryOrderId,
  }) async {
    final key = _uuid.v4();
    final fields = <String, String>{
      'message_type': 'image',
      if (caption != null && caption.trim().isNotEmpty) 'body': caption.trim(),
      if (deliveryOrderId != null) 'delivery_order_id': '$deliveryOrderId',
    };
    try {
      final response = await api.uploadFile(
        '/driver/chat/messages',
        filePath,
        fields,
        fileField: 'attachment',
        idempotencyKey: key,
      );
      return ChatMessageItem.fromJson(
        Map<String, dynamic>.from(response['data'] as Map),
      );
    } on ApiFailure catch (error) {
      if (!error.isRetryable) rethrow;
      await outbox.enqueueUpload(
        ownerId: ownerId,
        tripId: deliveryOrderId ?? 0,
        path: '/driver/chat/messages',
        fields: fields,
        filePath: filePath,
        key: key,
      );
      return ChatMessageItem(
        id: -DateTime.now().millisecondsSinceEpoch,
        senderRole: 'driver',
        senderName: 'Saya',
        messageType: 'image',
        body: caption?.trim().isNotEmpty == true ? caption!.trim() : 'Lampiran foto',
        createdAt: DateTime.now().toUtc().toIso8601String(),
        pendingSync: true,
      );
    }
  }

  Future<void> markRead() async {
    try {
      await api.postJson('/driver/chat/read', const {});
    } catch (_) {}
  }
}
