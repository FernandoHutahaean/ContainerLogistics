import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../config/app_config.dart';

enum ReverbConnectionState { disconnected, connecting, connected }

class ReverbEvent {
  const ReverbEvent({
    required this.event,
    required this.channel,
    required this.data,
  });

  final String event;
  final String channel;
  final Map<String, dynamic> data;
}

/// Klien WebSocket ringan berbasis protokol Pusher/Laravel Reverb
/// terhubung ke ws://10.50.95.129:8081 dengan auto-reconnect & heartbeat.
class ReverbService extends ChangeNotifier {
  ReverbService(this._api);

  final ApiClient _api;
  final _eventController = StreamController<ReverbEvent>.broadcast();

  WebSocket? _socket;
  StreamSubscription<dynamic>? _socketSub;
  Timer? _pingTimer;
  Timer? _reconnectTimer;

  ReverbConnectionState _state = ReverbConnectionState.disconnected;
  int? _driverId;
  bool _shouldStayConnected = false;
  int _retryAttempt = 0;

  ReverbConnectionState get state => _state;
  bool get isConnected => _state == ReverbConnectionState.connected;
  bool get isConnecting => _state == ReverbConnectionState.connecting;
  Stream<ReverbEvent> get events => _eventController.stream;

  Future<void> connect({required int driverId}) async {
    _driverId = driverId;
    _shouldStayConnected = true;
    _reconnectTimer?.cancel();
    if (_state == ReverbConnectionState.connecting ||
        _state == ReverbConnectionState.connected) {
      return;
    }
    await _openSocket();
  }

  Future<void> disconnect() async {
    _shouldStayConnected = false;
    _driverId = null;
    _retryAttempt = 0;
    _reconnectTimer?.cancel();
    _pingTimer?.cancel();
    await _closeSocket();
    _setState(ReverbConnectionState.disconnected);
  }

  Future<void> _openSocket() async {
    if (!_shouldStayConnected) return;
    _setState(ReverbConnectionState.connecting);
    try {
      final uri = AppConfig.reverbWebSocketUri.toString();
      final socket = await WebSocket.connect(
        uri,
      ).timeout(const Duration(seconds: 8));
      if (!_shouldStayConnected) {
        await socket.close();
        return;
      }
      _socket = socket;
      _socketSub = socket.listen(
        _handleMessage,
        onError: (_) => _handleDisconnect(),
        onDone: _handleDisconnect,
        cancelOnError: true,
      );
    } catch (_) {
      _handleDisconnect();
    }
  }

  Future<void> _handleMessage(dynamic raw) async {
    if (raw is! String) return;
    Map<String, dynamic> message;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! Map) return;
      message = Map<String, dynamic>.from(decoded);
    } catch (_) {
      return;
    }

    final event = '${message['event'] ?? ''}';
    final channel = '${message['channel'] ?? ''}';
    final rawData = message['data'];
    Map<String, dynamic> data = const {};
    if (rawData is String && rawData.isNotEmpty) {
      try {
        final decodedData = jsonDecode(rawData);
        if (decodedData is Map) {
          data = Map<String, dynamic>.from(decodedData);
        }
      } catch (_) {}
    } else if (rawData is Map) {
      data = Map<String, dynamic>.from(rawData);
    }

    if (event == 'pusher:connection_established') {
      _retryAttempt = 0;
      _setState(ReverbConnectionState.connected);
      _startHeartbeat();
      final socketId = '${data['socket_id'] ?? ''}';
      if (socketId.isNotEmpty && (_driverId ?? 0) > 0) {
        await _subscribePrivateChannel(socketId, 'private-driver.$_driverId');
      }
      return;
    }

    if (event == 'pusher:ping') {
      _send({'event': 'pusher:pong', 'data': const {}});
      return;
    }

    if (!event.startsWith('pusher:') && !event.startsWith('pusher_internal:')) {
      _eventController.add(
        ReverbEvent(event: event, channel: channel, data: data),
      );
    }
  }

  Future<void> _subscribePrivateChannel(
    String socketId,
    String channelName,
  ) async {
    try {
      final authResponse = await _api.postJson('/driver/broadcasting/auth', {
        'socket_id': socketId,
        'channel_name': channelName,
      });
      final authToken = authResponse['auth']?.toString();
      if (authToken == null || authToken.isEmpty) return;
      _send({
        'event': 'pusher:subscribe',
        'data': {'auth': authToken, 'channel': channelName},
      });
    } catch (_) {
      // Keep socket alive even if private channel auth fails temporarily.
    }
  }

  void _startHeartbeat() {
    _pingTimer?.cancel();
    _pingTimer = Timer.periodic(const Duration(seconds: 25), (_) {
      if (_socket?.readyState == WebSocket.open) {
        _send({'event': 'pusher:ping', 'data': const {}});
      }
    });
  }

  void _send(Map<String, dynamic> payload) {
    try {
      _socket?.add(jsonEncode(payload));
    } catch (_) {
      _handleDisconnect();
    }
  }

  void _handleDisconnect() {
    _pingTimer?.cancel();
    unawaited(_closeSocket());
    _setState(ReverbConnectionState.disconnected);
    if (!_shouldStayConnected) return;

    _retryAttempt++;
    final delaySeconds = (3 * (1 << (_retryAttempt - 1).clamp(0, 3))).clamp(
      3,
      30,
    );
    _reconnectTimer?.cancel();
    _reconnectTimer = Timer(Duration(seconds: delaySeconds), () {
      if (_shouldStayConnected) {
        unawaited(_openSocket());
      }
    });
  }

  Future<void> _closeSocket() async {
    await _socketSub?.cancel();
    _socketSub = null;
    final socket = _socket;
    _socket = null;
    if (socket != null) {
      try {
        await socket.close();
      } catch (_) {}
    }
  }

  void _setState(ReverbConnectionState next) {
    if (_state == next) return;
    _state = next;
    notifyListeners();
  }

  @override
  void dispose() {
    _shouldStayConnected = false;
    _pingTimer?.cancel();
    _reconnectTimer?.cancel();
    unawaited(_closeSocket());
    unawaited(_eventController.close());
    super.dispose();
  }
}
