import 'dart:async';

import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../app_theme.dart';
import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../core/realtime/reverb_service.dart';
import '../../../features/jobs/data/job.dart';
import '../../../features/jobs/data/job_repository.dart';
import '../../../features/jobs/presentation/job_detail_page.dart';
import '../../../features/jobs/presentation/order_card.dart';
import '../../../features/tracking/data/live_tracking_service.dart';
import '../../../features/tracking/presentation/tracking_page.dart';
import '../../../shared/widgets/pjl_widgets.dart';

class HomePage extends StatefulWidget {
  const HomePage({
    super.key,
    required this.session,
    required this.repository,
    required this.tracking,
    this.reverb,
    required this.onOpenOrders,
    required this.onOpenChat,
    required this.onOpenNotifications,
    required this.onOpenFleet,
  });

  final SessionController session;
  final JobRepository repository;
  final LiveTrackingService tracking;
  final ReverbService? reverb;
  final VoidCallback onOpenOrders;
  final VoidCallback onOpenChat;
  final VoidCallback onOpenNotifications;
  final VoidCallback onOpenFleet;

  @override
  State<HomePage> createState() => _HomePageState();
}

class _HomePageState extends State<HomePage> {
  late Future<_DashboardData> _future;
  StreamSubscription<ReverbEvent>? _reverbSub;
  String _dutyStatus = 'bertugas';
  bool _updatingDuty = false;

  @override
  void initState() {
    super.initState();
    _dutyStatus = widget.session.account?.taskStatus ?? 'standby';
    _future = _load();
    final ownerId = widget.session.account?.id;
    if (ownerId != null) {
      unawaited(widget.tracking.refreshQueueCount(ownerId));
    }
    _reverbSub = widget.reverb?.events.listen((_) {
      if (mounted) _reload();
    });
  }

  @override
  void dispose() {
    _reverbSub?.cancel();
    super.dispose();
  }

  Future<void> _syncNow() async {
    final ownerId = widget.session.account?.id;
    if (ownerId == null) return;
    final report = await widget.tracking.manualSync(ownerId);
    if (!mounted) return;
    final message = report.synced > 0
        ? '${report.synced} data berhasil disinkronkan ke server.'
        : report.pending > 0
        ? 'Masih ada ${report.pending} data tertunda. Periksa jaringan Anda.'
        : 'Semua data sudah tersinkron dengan server.';
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
    if (report.synced > 0) _reload();
  }

  Future<void> _cycleDutyStatus() async {
    if (_updatingDuty) return;
    final next = switch (_dutyStatus) {
      'bertugas' => 'standby',
      'standby' => 'istirahat',
      _ => 'bertugas',
    };
    setState(() {
      _updatingDuty = true;
      _dutyStatus = next;
    });
    try {
      await widget.repository.updateDutyStatus(next);
      unawaited(widget.session.refreshProfile().catchError((_) {}));
    } catch (_) {
      // Tetap responsif saat offline
    } finally {
      if (mounted) setState(() => _updatingDuty = false);
    }
  }

  Future<_DashboardData> _load() async {
    final ownerId = widget.session.account?.id;
    if (ownerId == null) return const _DashboardData(active: [], completed: []);
    final results = await Future.wait([
      widget.repository.list(ownerId),
      widget.repository.list(ownerId, scope: 'history'),
    ]);
    return _DashboardData(
      active: results[0].orders,
      completed: results[1].orders,
      offline: results.any((page) => page.offline),
    );
  }

  void _reload() => setState(() => _future = _load());

  Future<void> _refresh() async {
    _reload();
    try {
      await _future;
    } catch (_) {}
  }

  Future<void> _openDetail(DriverOrder order) async {
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => JobDetailPage(
          orderId: order.id,
          repository: widget.repository,
          session: widget.session,
          tracking: widget.tracking,
        ),
      ),
    );
    if (mounted) _reload();
  }

  Future<void> _openLiveMap(DriverOrder order) async {
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => TrackingPage(
          order: order,
          repository: widget.repository,
          session: widget.session,
          tracking: widget.tracking,
        ),
      ),
    );
    if (mounted) _reload();
  }

  Future<void> _callAdmin() async {
    final uri = Uri.parse('tel:0214359047');
    if (!await launchUrl(uri)) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Hotline Admin Operasional: (021) 435-9047'),
          ),
        );
      }
    }
  }

  String _dutyLabel(String status) => switch (status) {
    'bertugas' => 'On Duty',
    'istirahat' => 'Istirahat',
    _ => 'Standby',
  };

  Color _dutyColor(String status) => switch (status) {
    'bertugas' => AppColors.green,
    'istirahat' => AppColors.amber,
    _ => AppColors.primary,
  };

  Color _dutyBg(String status) => switch (status) {
    'bertugas' => AppColors.greenSoft,
    'istirahat' => AppColors.amberSoft,
    _ => AppColors.ice,
  };

  @override
  Widget build(BuildContext context) {
    final account = widget.session.account!;
    final firstName = account.name.trim().split(' ').first;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      body: SafeArea(
        bottom: false,
        child: RefreshIndicator(
          onRefresh: _refresh,
          child: CustomScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            slivers: [
              // Header bersih: Halo, [Nama Supir] + Lonceng + Avatar
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 14, 20, 12),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Halo, $firstName',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                color: AppColors.text,
                                fontSize: 22,
                                fontWeight: FontWeight.w800,
                                letterSpacing: -0.4,
                              ),
                            ),
                            const SizedBox(height: 2),
                            const Text(
                              'CV Putra Jaya Logistik · Operasional Supir',
                              style: TextStyle(
                                color: AppColors.muted,
                                fontSize: 12,
                                fontWeight: FontWeight.w500,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Material(
                        color: AppColors.white,
                        shape: const CircleBorder(),
                        child: InkWell(
                          customBorder: const CircleBorder(),
                          onTap: widget.onOpenNotifications,
                          child: Container(
                            width: 44,
                            height: 44,
                            decoration: BoxDecoration(
                              shape: BoxShape.circle,
                              border: Border.all(color: AppColors.border),
                            ),
                            child: Stack(
                              alignment: Alignment.center,
                              children: [
                                const Icon(
                                  Icons.notifications_none_rounded,
                                  color: AppColors.text,
                                  size: 22,
                                ),
                                Positioned(
                                  top: 10,
                                  right: 11,
                                  child: Container(
                                    width: 7,
                                    height: 7,
                                    decoration: const BoxDecoration(
                                      color: AppColors.red,
                                      shape: BoxShape.circle,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(width: 10),
                      DriverAvatar(
                        url: account.profilePhotoUrl,
                        name: account.name,
                        size: 44,
                      ),
                    ],
                  ),
                ),
              ),

              // Banner Mode Offline / Sinkronisasi HANYA tampil saat offline atau ada antrean
              SliverToBoxAdapter(
                child: ListenableBuilder(
                  listenable: widget.tracking,
                  builder: (context, _) {
                    final isOffline =
                        !widget.tracking.connected || widget.session.offline;
                    final hasQueue = widget.tracking.queuedPoints > 0;
                    if (!isOffline && !hasQueue) {
                      return const SizedBox.shrink();
                    }
                    return Padding(
                      padding: const EdgeInsets.fromLTRB(20, 4, 20, 12),
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 14,
                          vertical: 12,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.amberSoft,
                          borderRadius: BorderRadius.circular(AppRadius.md),
                          border: Border.all(color: AppColors.amberBorder),
                        ),
                        child: Row(
                          children: [
                            const Icon(
                              Icons.cloud_off_rounded,
                              color: AppColors.amberDark,
                              size: 20,
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    isOffline
                                        ? 'Mode Offline • Data Tersimpan Lokal'
                                        : '${widget.tracking.queuedPoints} Data Siap Disinkronkan',
                                    style: const TextStyle(
                                      color: AppColors.amberDark,
                                      fontSize: 12.5,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    hasQueue
                                        ? '${widget.tracking.queuedPoints} antrean GPS/checkpoint akan terkirim otomatis.'
                                        : 'Jaringan terputus. Aktivitas Anda tetap tercatat.',
                                    style: const TextStyle(
                                      color: AppColors.amberDark,
                                      fontSize: 11.5,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            TextButton(
                              onPressed: widget.tracking.syncing
                                  ? null
                                  : _syncNow,
                              style: TextButton.styleFrom(
                                foregroundColor: AppColors.primary,
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 10,
                                ),
                              ),
                              child: Text(
                                widget.tracking.syncing
                                    ? 'Sinkron...'
                                    : 'Sinkronkan',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w800,
                                  fontSize: 12,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
              ),

              // Konten utama dari _future
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(20, 4, 20, 110),
                sliver: FutureBuilder<_DashboardData>(
                  future: _future,
                  builder: (context, snapshot) {
                    if (snapshot.connectionState == ConnectionState.waiting &&
                        !snapshot.hasData) {
                      return const SliverToBoxAdapter(
                        child: Padding(
                          padding: EdgeInsets.all(40),
                          child: Center(child: CircularProgressIndicator()),
                        ),
                      );
                    }
                    if (snapshot.hasError) {
                      return SliverToBoxAdapter(
                        child: AppCard(
                          padding: const EdgeInsets.all(20),
                          child: Column(
                            children: [
                              const Icon(
                                Icons.cloud_off_outlined,
                                color: AppColors.red,
                                size: 32,
                              ),
                              const SizedBox(height: 10),
                              Text(
                                snapshot.error is ApiFailure
                                    ? (snapshot.error as ApiFailure).message
                                    : 'Data operasional belum dapat dimuat.',
                                textAlign: TextAlign.center,
                                style: const TextStyle(color: AppColors.muted),
                              ),
                              const SizedBox(height: 12),
                              OutlinedButton.icon(
                                onPressed: _reload,
                                icon: const Icon(Icons.refresh_rounded),
                                label: const Text('Coba Lagi'),
                              ),
                            ],
                          ),
                        ),
                      );
                    }

                    final data = snapshot.data!;
                    final orders = [...data.active];
                    final primaryOrder = orders.isEmpty
                        ? null
                        : orders.firstWhere(
                            (o) => o.isInTransit,
                            orElse: () => orders.first,
                          );
                    final otherOrders = primaryOrder == null
                        ? const <DriverOrder>[]
                        : orders.where((o) => o.id != primaryOrder.id).toList();

                    return SliverList(
                      delegate: SliverChildListDelegate([
                        // Kartu Armada & DO Aktif
                        _buildFleetActiveCard(primaryOrder),
                        const SizedBox(height: 14),

                        // Kartu Pengiriman Aktif (Rute + Segmented Bar + Aksi Cepat)
                        if (primaryOrder != null) ...[
                          _buildActiveDeliveryCard(primaryOrder),
                          const SizedBox(height: 20),
                        ] else ...[
                          _buildEmptyAssignmentCard(),
                          const SizedBox(height: 20),
                        ],

                        // Daftar DO lain jika ada
                        if (otherOrders.isNotEmpty) ...[
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              const Text(
                                'Penugasan Lainnya',
                                style: TextStyle(
                                  color: AppColors.text,
                                  fontSize: 15.5,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                              TextButton(
                                onPressed: widget.onOpenOrders,
                                child: const Text('Lihat Semua'),
                              ),
                            ],
                          ),
                          const SizedBox(height: 8),
                          for (final order in otherOrders.take(3)) ...[
                            OrderCard(
                              order: order,
                              onTap: () => _openDetail(order),
                            ),
                            const SizedBox(height: 10),
                          ],
                        ],
                      ]),
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildFleetActiveCard(DriverOrder? order) {
    final cpDone = order?.completedCheckpointCount ?? 0;
    final progressPct = ((cpDone / 6) * 100).round().clamp(0, 100);
    final unitTitle = order == null
        ? 'Hino 500 · Siap Tugas'
        : '${order.unit['merk'] ?? 'Hino 500'} • ${order.plateNumber}';
    final containerSize = order == null ? '-' : order.containerSize;

    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      order?.number ?? 'Belum Ada DO Aktif',
                      style: const TextStyle(
                        color: AppColors.text,
                        fontSize: 16.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      unitTitle,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 12.5,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ),
              InkWell(
                onTap: _cycleDutyStatus,
                borderRadius: BorderRadius.circular(24),
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 11,
                    vertical: 6,
                  ),
                  decoration: BoxDecoration(
                    color: _dutyBg(_dutyStatus),
                    borderRadius: BorderRadius.circular(24),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        width: 7,
                        height: 7,
                        decoration: BoxDecoration(
                          color: _dutyColor(_dutyStatus),
                          shape: BoxShape.circle,
                        ),
                      ),
                      const SizedBox(width: 6),
                      Text(
                        _dutyLabel(_dutyStatus),
                        style: TextStyle(
                          color: _dutyColor(_dutyStatus),
                          fontSize: 11.5,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          ClipRRect(
            borderRadius: BorderRadius.circular(14),
            child: SizedBox(
              height: 126,
              width: double.infinity,
              child: Image.asset(
                'assets/images/hero_trucks.jpg',
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) => Container(
                  color: AppColors.ice,
                  alignment: Alignment.center,
                  child: const Icon(
                    Icons.local_shipping_rounded,
                    size: 44,
                    color: AppColors.primary,
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 14),
          Row(
            children: [
              _CompactMetric(label: 'Muatan', value: containerSize),
              const SizedBox(width: 8),
              _CompactMetric(label: 'Checkpoint', value: '$cpDone/6'),
              const SizedBox(width: 8),
              _CompactMetric(label: 'Progres', value: '$progressPct%'),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildActiveDeliveryCard(DriverOrder order) {
    final cpDone = order.completedCheckpointCount.clamp(0, 6);
    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Text(
                'Pengiriman Aktif',
                style: TextStyle(
                  color: AppColors.muted,
                  fontSize: 11.5,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const Spacer(),
              StatusPill(order.status),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            '${order.origin} → ${order.destination}',
            style: const TextStyle(
              color: AppColors.text,
              fontSize: 15,
              fontWeight: FontWeight.w800,
              height: 1.3,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            '${order.customerName} · ${order.containerNumber.isEmpty ? "Kontainer belum diisi" : order.containerNumber}',
            style: const TextStyle(color: AppColors.muted, fontSize: 12.5),
          ),
          const SizedBox(height: 14),
          // Progress bar bersegmen 6-checkpoint
          Row(
            children: List.generate(6, (index) {
              final filled = index < cpDone;
              return Expanded(
                child: Container(
                  height: 6,
                  margin: EdgeInsets.only(right: index < 5 ? 4 : 0),
                  decoration: BoxDecoration(
                    color: filled ? AppColors.primary : AppColors.slateSoft,
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
              );
            }),
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _callAdmin,
                  icon: const Icon(Icons.phone_outlined, size: 17),
                  label: const Text('Telepon'),
                  style: OutlinedButton.styleFrom(
                    minimumSize: const Size(0, 44),
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: widget.onOpenChat,
                  icon: const Icon(Icons.chat_bubble_outline_rounded, size: 17),
                  label: const Text('Chat Admin'),
                  style: OutlinedButton.styleFrom(
                    minimumSize: const Size(0, 44),
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          FilledButton.icon(
            onPressed: () =>
                order.isInTransit ? _openLiveMap(order) : _openDetail(order),
            icon: Icon(
              order.isInTransit
                  ? Icons.map_outlined
                  : Icons.assignment_turned_in_outlined,
              size: 19,
            ),
            label: Text(
              order.isInTransit
                  ? 'Lihat Peta Live & Checkpoint'
                  : 'Buka Detail Penugasan',
            ),
            style: FilledButton.styleFrom(
              minimumSize: const Size.fromHeight(48),
              backgroundColor: AppColors.primary,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildEmptyAssignmentCard() => AppCard(
    padding: const EdgeInsets.symmetric(vertical: 28, horizontal: 20),
    child: Column(
      children: [
        Container(
          width: 60,
          height: 60,
          decoration: const BoxDecoration(
            color: AppColors.ice,
            shape: BoxShape.circle,
          ),
          child: const Icon(
            Icons.local_shipping_outlined,
            color: AppColors.primary,
            size: 30,
          ),
        ),
        const SizedBox(height: 12),
        const Text(
          'Belum ada pengiriman aktif',
          style: TextStyle(
            color: AppColors.text,
            fontWeight: FontWeight.w800,
            fontSize: 15,
          ),
        ),
        const SizedBox(height: 4),
        const Text(
          'Penugasan DO baru dari Admin Operasional akan langsung muncul di sini.',
          textAlign: TextAlign.center,
          style: TextStyle(color: AppColors.muted, fontSize: 12.5, height: 1.4),
        ),
      ],
    ),
  );
}

class _DashboardData {
  const _DashboardData({
    required this.active,
    required this.completed,
    this.offline = false,
  });

  final List<DriverOrder> active;
  final List<DriverOrder> completed;
  final bool offline;
}

class _CompactMetric extends StatelessWidget {
  const _CompactMetric({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Expanded(
    child: Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
      decoration: BoxDecoration(
        color: AppColors.canvas,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(
              color: AppColors.muted,
              fontSize: 10.5,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 3),
          Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              color: AppColors.text,
              fontSize: 14.5,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    ),
  );
}
