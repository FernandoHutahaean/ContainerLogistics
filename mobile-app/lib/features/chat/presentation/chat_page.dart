import 'dart:async';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../app_theme.dart';
import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../core/realtime/reverb_service.dart';
import '../../tracking/data/live_tracking_service.dart';
import '../data/chat_repository.dart';

class ChatPage extends StatefulWidget {
  const ChatPage({
    super.key,
    required this.chatRepository,
    required this.session,
    required this.tracking,
    required this.reverb,
    this.onUnreadChanged,
  });

  final ChatRepository chatRepository;
  final SessionController session;
  final LiveTrackingService tracking;
  final ReverbService reverb;
  final ValueChanged<int>? onUnreadChanged;

  @override
  State<ChatPage> createState() => _ChatPageState();
}

class _ChatPageState extends State<ChatPage> {
  final _input = TextEditingController();
  final _scroll = ScrollController();
  final _picker = ImagePicker();

  List<ChatMessageItem> _messages = const [];
  bool _loading = true;
  bool _sending = false;
  String? _error;
  StreamSubscription<ReverbEvent>? _reverbSub;

  static const _quickReplies = <String>[
    'Antre Gate',
    'Surat Jalan',
    'Kendala Unit',
  ];

  @override
  void initState() {
    super.initState();
    _load();
    _reverbSub = widget.reverb.events.listen((event) {
      if (event.event.contains('chat.message.sent')) {
        unawaited(_load(silent: true));
      }
    });
  }

  @override
  void dispose() {
    _reverbSub?.cancel();
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load({bool silent = false}) async {
    if (!silent) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final data = await widget.chatRepository.fetchMessages();
      if (!mounted) return;
      setState(() {
        _messages = data.messages;
        _loading = false;
        _error = null;
      });
      widget.onUnreadChanged?.call(0);
      unawaited(widget.chatRepository.markRead());
      _scrollToBottom();
    } on ApiFailure catch (failure) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (!silent) _error = failure.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (!silent) _error = 'Pesan chat belum dapat dimuat.';
      });
    }
  }

  void _scrollToBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.animateTo(
          _scroll.position.maxScrollExtent + 120,
          duration: const Duration(milliseconds: 240),
          curve: Curves.easeOut,
        );
      }
    });
  }

  Future<void> _sendText([String? preset]) async {
    final text = (preset ?? _input.text).trim();
    final ownerId = widget.session.account?.id;
    if (text.isEmpty || ownerId == null || _sending) return;

    if (preset == null) _input.clear();
    setState(() => _sending = true);
    try {
      final msg = await widget.chatRepository.sendText(
        ownerId: ownerId,
        body: text,
        deliveryOrderId: widget.tracking.activeOrder?.id,
      );
      if (!mounted) return;
      setState(() => _messages = [..._messages, msg]);
      _scrollToBottom();
    } on ApiFailure catch (failure) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(failure.message)));
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _sendGpsLocation() async {
    final ownerId = widget.session.account?.id;
    if (ownerId == null || _sending) return;
    setState(() => _sending = true);
    try {
      final pos = await LiveTrackingService.currentPosition();
      final msg = await widget.chatRepository.sendLocation(
        ownerId: ownerId,
        latitude: pos.latitude,
        longitude: pos.longitude,
        deliveryOrderId: widget.tracking.activeOrder?.id,
      );
      if (!mounted) return;
      setState(() => _messages = [..._messages, msg]);
      _scrollToBottom();
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Lokasi GPS belum dapat dibaca. Pastikan GPS aktif.'),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _sendPhoto() async {
    final ownerId = widget.session.account?.id;
    if (ownerId == null || _sending) return;
    final picked = await _picker.pickImage(
      source: ImageSource.camera,
      maxWidth: 1400,
      imageQuality: 80,
    );
    if (picked == null || !mounted) return;
    setState(() => _sending = true);
    try {
      final msg = await widget.chatRepository.sendImage(
        ownerId: ownerId,
        filePath: picked.path,
        deliveryOrderId: widget.tracking.activeOrder?.id,
      );
      if (!mounted) return;
      setState(() => _messages = [..._messages, msg]);
      _scrollToBottom();
    } on ApiFailure catch (failure) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(failure.message)));
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _callHotline() async {
    final uri = Uri.parse('tel:0214359047');
    if (!await launchUrl(uri) && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Hotline Admin Operasional: (021) 435-9047'),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final activeOrder = widget.tracking.activeOrder;
    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(
        backgroundColor: AppColors.white,
        surfaceTintColor: Colors.transparent,
        titleSpacing: 16,
        title: Row(
          children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(
                color: AppColors.primary,
                borderRadius: BorderRadius.circular(12),
              ),
              alignment: Alignment.center,
              child: const Text(
                'PJL',
                style: TextStyle(
                  color: AppColors.white,
                  fontWeight: FontWeight.w900,
                  fontSize: 12,
                ),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: ListenableBuilder(
                listenable: widget.reverb,
                builder: (_, __) => Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Admin Operasional',
                      style: TextStyle(
                        fontSize: 15.5,
                        fontWeight: FontWeight.w800,
                        color: AppColors.text,
                      ),
                    ),
                    Row(
                      children: [
                        Container(
                          width: 7,
                          height: 7,
                          decoration: BoxDecoration(
                            color: widget.reverb.isConnected
                                ? AppColors.green
                                : AppColors.amber,
                            shape: BoxShape.circle,
                          ),
                        ),
                        const SizedBox(width: 5),
                        Text(
                          widget.reverb.isConnected
                              ? 'Online · Real-time'
                              : 'Terhubung via API',
                          style: const TextStyle(
                            fontSize: 11,
                            color: AppColors.muted,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
        actions: [
          IconButton(
            onPressed: _callHotline,
            tooltip: 'Telepon Hotline',
            icon: const Icon(Icons.phone_outlined, color: AppColors.primary),
          ),
          IconButton(
            onPressed: _load,
            tooltip: 'Muat Ulang',
            icon: const Icon(Icons.refresh_rounded, color: AppColors.muted),
          ),
        ],
      ),
      body: Column(
        children: [
          // Bar konteks DO aktif
          if (activeOrder != null)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
              decoration: const BoxDecoration(
                color: AppColors.ice,
                border: Border(
                  top: BorderSide(color: AppColors.border),
                  bottom: BorderSide(color: AppColors.iceBorder),
                ),
              ),
              child: Row(
                children: [
                  const Icon(
                    Icons.local_shipping_outlined,
                    size: 16,
                    color: AppColors.primary,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      '${activeOrder.number} • ${activeOrder.plateNumber} · ${activeOrder.destination}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: AppColors.primary,
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ],
              ),
            ),

          // Daftar pesan
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null && _messages.isEmpty
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            _error!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: AppColors.muted),
                          ),
                          const SizedBox(height: 12),
                          OutlinedButton(
                            onPressed: _load,
                            child: const Text('Coba Lagi'),
                          ),
                        ],
                      ),
                    ),
                  )
                : _messages.isEmpty
                ? const Center(
                    child: Padding(
                      padding: EdgeInsets.all(28),
                      child: Text(
                        'Belum ada pesan. Kirim pesan, foto, atau lokasi GPS ke Admin Operasional.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: AppColors.muted, fontSize: 13),
                      ),
                    ),
                  )
                : RefreshIndicator(
                    onRefresh: () => _load(silent: true),
                    child: ListView.builder(
                      controller: _scroll,
                      padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
                      itemCount: _messages.length,
                      itemBuilder: (_, index) =>
                          _ChatBubble(message: _messages[index]),
                    ),
                  ),
          ),

          // Quick Replies
          Container(
            width: double.infinity,
            color: AppColors.white,
            padding: const EdgeInsets.fromLTRB(14, 8, 14, 4),
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: _quickReplies
                    .map(
                      (reply) => Padding(
                        padding: const EdgeInsets.only(right: 8),
                        child: ActionChip(
                          label: Text(reply),
                          backgroundColor: AppColors.canvas,
                          side: const BorderSide(color: AppColors.border),
                          labelStyle: const TextStyle(
                            color: AppColors.text,
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                          ),
                          onPressed: () => _sendText(reply),
                        ),
                      ),
                    )
                    .toList(),
              ),
            ),
          ),

          // Composer (tetap di atas floating dock)
          Container(
            color: AppColors.white,
            padding: const EdgeInsets.fromLTRB(10, 6, 10, 96),
            child: Row(
              children: [
                IconButton(
                  onPressed: _sending ? null : _sendPhoto,
                  tooltip: 'Kirim Foto',
                  icon: const Icon(
                    Icons.photo_camera_outlined,
                    color: AppColors.muted,
                  ),
                ),
                IconButton(
                  onPressed: _sending ? null : _sendGpsLocation,
                  tooltip: 'Kirim Lokasi GPS',
                  icon: const Icon(
                    Icons.my_location_rounded,
                    color: AppColors.primary,
                  ),
                ),
                Expanded(
                  child: TextField(
                    controller: _input,
                    textInputAction: TextInputAction.send,
                    onSubmitted: (_) => _sendText(),
                    decoration: InputDecoration(
                      hintText: 'Tulis pesan ke Admin...',
                      isDense: true,
                      contentPadding: const EdgeInsets.symmetric(
                        horizontal: 14,
                        vertical: 11,
                      ),
                      fillColor: AppColors.canvas,
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(24),
                        borderSide: const BorderSide(color: AppColors.border),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(24),
                        borderSide: const BorderSide(color: AppColors.border),
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 6),
                Material(
                  color: AppColors.primary,
                  shape: const CircleBorder(),
                  child: IconButton(
                    onPressed: _sending ? null : _sendText,
                    icon: _sending
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(
                              strokeWidth: 2,
                              color: AppColors.white,
                            ),
                          )
                        : const Icon(
                            Icons.send_rounded,
                            color: AppColors.white,
                            size: 20,
                          ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _ChatBubble extends StatelessWidget {
  const _ChatBubble({required this.message});

  final ChatMessageItem message;

  String _timeLabel() {
    final dt = DateTime.tryParse(message.createdAt)?.toLocal();
    if (dt == null) return '';
    return DateFormat('HH:mm', 'id_ID').format(dt);
  }

  @override
  Widget build(BuildContext context) {
    final isMe = message.isDriver;
    final align = isMe ? CrossAxisAlignment.end : CrossAxisAlignment.start;
    final bg = message.messageType == 'checkpoint_card'
        ? AppColors.greenSoft
        : isMe
        ? AppColors.primary
        : AppColors.white;
    final fg = message.messageType == 'checkpoint_card'
        ? AppColors.greenDark
        : isMe
        ? AppColors.white
        : AppColors.text;

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: align,
        children: [
          Container(
            constraints: BoxConstraints(
              maxWidth: MediaQuery.sizeOf(context).width * 0.78,
            ),
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            decoration: BoxDecoration(
              color: bg,
              borderRadius: BorderRadius.circular(16),
              border: isMe
                  ? null
                  : Border.all(
                      color: message.messageType == 'checkpoint_card'
                          ? AppColors.greenBorder
                          : AppColors.border,
                    ),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (message.messageType == 'checkpoint_card') ...[
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: const [
                      Icon(
                        Icons.verified_rounded,
                        size: 14,
                        color: AppColors.green,
                      ),
                      SizedBox(width: 5),
                      Text(
                        'KONFIRMASI CHECKPOINT',
                        style: TextStyle(
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          color: AppColors.greenDark,
                          letterSpacing: 0.5,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 5),
                ],
                if (message.attachmentUrl != null &&
                    message.attachmentUrl!.isNotEmpty) ...[
                  ClipRRect(
                    borderRadius: BorderRadius.circular(10),
                    child: Image.network(
                      message.attachmentUrl!,
                      height: 150,
                      width: double.infinity,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                    ),
                  ),
                  const SizedBox(height: 6),
                ],
                if (message.body.isNotEmpty)
                  Text(
                    message.body,
                    style: TextStyle(color: fg, fontSize: 13.5, height: 1.4),
                  ),
                if (message.messageType == 'location' &&
                    message.metadata['latitude'] != null &&
                    message.metadata['longitude'] != null) ...[
                  const SizedBox(height: 8),
                  InkWell(
                    onTap: () {
                      final lat = message.metadata['latitude'];
                      final lng = message.metadata['longitude'];
                      launchUrl(
                        Uri.parse(
                          'https://www.google.com/maps/search/?api=1&query=$lat,$lng',
                        ),
                        mode: LaunchMode.externalApplication,
                      );
                    },
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(Icons.map_outlined, size: 15, color: fg),
                        const SizedBox(width: 5),
                        Text(
                          'Buka di Google Maps',
                          style: TextStyle(
                            color: fg,
                            fontSize: 12,
                            fontWeight: FontWeight.w700,
                            decoration: TextDecoration.underline,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 4),
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      message.pendingSync
                          ? 'Menunggu sinkron...'
                          : _timeLabel(),
                      style: TextStyle(
                        color: isMe
                            ? AppColors.white.withValues(alpha: 0.78)
                            : AppColors.muted,
                        fontSize: 10,
                      ),
                    ),
                    if (isMe && !message.pendingSync) ...[
                      const SizedBox(width: 4),
                      Icon(
                        message.readAt != null
                            ? Icons.done_all_rounded
                            : Icons.done_rounded,
                        size: 13,
                        color: AppColors.white.withValues(alpha: 0.85),
                      ),
                    ],
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
