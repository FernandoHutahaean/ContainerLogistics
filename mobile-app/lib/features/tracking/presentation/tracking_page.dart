import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../app_theme.dart';
import '../../../features/jobs/data/job.dart';
import '../../../features/jobs/data/job_repository.dart';
import '../../../features/jobs/presentation/checkpoint_confirm_page.dart';
import '../../../features/jobs/presentation/proof_page.dart';
import '../../../shared/widgets/pjl_widgets.dart';
import '../data/live_tracking_service.dart';

class TrackingPage extends StatefulWidget {
  const TrackingPage({
    super.key,
    required this.order,
    required this.repository,
    required this.session,
    required this.tracking,
  });

  final DriverOrder order;
  final JobRepository repository;
  final SessionController session;
  final LiveTrackingService tracking;

  @override
  State<TrackingPage> createState() => _TrackingPageState();
}

class _TrackingPageState extends State<TrackingPage> {
  late DriverOrder _order;
  bool _checkingIn = false;

  @override
  void initState() {
    super.initState();
    _order = widget.order;
  }

  Future<void> _openProofs() async {
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => ProofPage(
          orderId: _order.id,
          repository: widget.repository,
          session: widget.session,
          tracking: widget.tracking,
        ),
      ),
    );
    if (!mounted) return;
    try {
      final refreshed = await widget.repository.get(_order.id);
      if (!mounted) return;
      if (refreshed.isComplete) {
        final messenger = ScaffoldMessenger.of(context);
        Navigator.pop(context);
        messenger.showSnackBar(
          const SnackBar(
            content: Text('DO selesai. Armada siap untuk tugas berikutnya.'),
          ),
        );
      } else {
        setState(() => _order = refreshed);
      }
    } on ApiFailure catch (failure) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(failure.message)));
      }
    }
  }

  Future<void> _checkInNext() async {
    final code = _order.nextCheckpointCode;
    if (code == null || _checkingIn) return;
    if (code == 'CP5_KEMBALI_DEPO' && !_order.hasAllCustomerProofs) {
      await _openProofs();
      return;
    }
    if (code == 'CP6_SELESAI') {
      final confirmed = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Selesaikan pengembalian kontainer?'),
          content: Text(
            'Pastikan kontainer kosong sudah diserahkan di ${_order.returnDepot}.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Belum'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('Ya, selesai'),
            ),
          ],
        ),
      );
      if (confirmed != true) return;
    }

    setState(() => _checkingIn = true);
    try {
      final stageLabel = driverCheckpointStages
          .firstWhere(
            (s) => s.$1 == code,
            orElse: () => (code, code),
          )
          .$2;
      final updated = await Navigator.push<DriverOrder>(
        context,
        MaterialPageRoute<DriverOrder>(
          builder: (_) => CheckpointConfirmPage(
            order: _order,
            checkpointCode: code,
            checkpointLabel: stageLabel,
            repository: widget.repository,
            session: widget.session,
            tracking: widget.tracking,
          ),
        ),
      );
      if (updated == null || !mounted) return;
      setState(() => _order = updated);
      final isPendingSync = updated.checkpoints.any(
        (cp) => cp['kode_checkpoint'] == code && cp['pending_sync'] == true,
      );
      if (isPendingSync) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              'Checkpoint ${code.substring(2, 3)} disimpan offline & siap disinkronkan.',
            ),
          ),
        );
      } else if (code == 'CP4_TIBA_TUJUAN') {
        await _openProofs();
      } else if (code == 'CP6_SELESAI') {
        final messenger = ScaffoldMessenger.of(context);
        await widget.tracking.stop();
        if (mounted) Navigator.pop(context);
        messenger.showSnackBar(
          const SnackBar(
            content: Text('DO selesai. Armada siap untuk tugas berikutnya.'),
          ),
        );
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Checkpoint ${code.substring(2, 3)} tercatat & terkirim ke Chat Admin.'),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _checkingIn = false);
    }
  }

  Future<void> _openGoogleMaps() async {
    final query = Uri.encodeComponent(_order.destination);
    final uri = Uri.parse('https://www.google.com/maps/search/?api=1&query=$query');
    if (!await launchUrl(uri, mode: LaunchMode.externalApplication) && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Google Maps belum dapat dibuka.')),
      );
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    body: AnimatedBuilder(
      animation: widget.tracking,
      builder: (context, _) {
        final current = widget.tracking.position == null
            ? null
            : LatLng(
                widget.tracking.position!.latitude,
                widget.tracking.position!.longitude,
              );
        final points = widget.tracking.path
            .map((point) => LatLng(point.latitude, point.longitude))
            .toList();
        final nextCode = _order.nextCheckpointCode;
        final missingCustomerProofs = !_order.hasAllCustomerProofs;
        final nextActionLabel = nextCode == null
            ? 'Semua checkpoint selesai'
            : nextCode == 'CP5_KEMBALI_DEPO' && missingCustomerProofs
            ? 'Lengkapi Bukti Customer (CP4)'
            : switch (nextCode) {
                'CP2_TIBA_DEPO' => 'Check-in CP2 · Tiba di Depo Pengambilan',
                'CP3_KELUAR_DEPO' => 'Check-in CP3 · Keluar Depo',
                'CP4_TIBA_TUJUAN' => 'Check-in CP4 · Tiba di Gudang Customer',
                'CP5_KEMBALI_DEPO' =>
                  'Check-in CP5 · Tiba di Depo Pengembalian',
                'CP6_SELESAI' => 'Check-in CP6 · Selesai Drop Kontainer',
                _ => 'Checkpoint selesai',
              };
        return Stack(
          children: [
            Positioned.fill(
              child: current == null
                  ? _WaitingMap(message: widget.tracking.error)
                  : FlutterMap(
                      options: MapOptions(
                        initialCenter: current,
                        initialZoom: 14,
                      ),
                      children: [
                        TileLayer(
                          urlTemplate:
                              'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                          userAgentPackageName: 'com.putrajayalogistik.app',
                        ),
                        if (points.length > 1)
                          PolylineLayer(
                            polylines: [
                              Polyline(
                                points: points,
                                strokeWidth: 5,
                                color: AppColors.primary,
                              ),
                            ],
                          ),
                        MarkerLayer(
                          markers: [
                            Marker(
                              point: current,
                              width: 56,
                              height: 56,
                              child: Container(
                                decoration: BoxDecoration(
                                  color: AppColors.primary,
                                  shape: BoxShape.circle,
                                  border: Border.all(
                                    color: AppColors.white,
                                    width: 4,
                                  ),
                                  boxShadow: AppShadows.raised,
                                ),
                                child: const Icon(
                                  Icons.local_shipping_rounded,
                                  color: AppColors.white,
                                  size: 24,
                                ),
                              ),
                            ),
                          ],
                        ),
                        RichAttributionWidget(
                          alignment: AttributionAlignment.bottomLeft,
                          attributions: [
                            TextSourceAttribution(
                              '© OpenStreetMap contributors',
                            ),
                          ],
                        ),
                      ],
                    ),
            ),
            SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(14, 8, 14, 0),
                child: Row(
                  children: [
                    Container(
                      decoration: BoxDecoration(
                        color: AppColors.white,
                        shape: BoxShape.circle,
                        boxShadow: AppShadows.soft,
                      ),
                      child: IconButton(
                        onPressed: () => Navigator.pop(context),
                        tooltip: 'Kembali',
                        icon: const Icon(
                          Icons.arrow_back_rounded,
                          color: AppColors.navy,
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 14,
                          vertical: 11,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.white,
                          borderRadius: BorderRadius.circular(AppRadius.lg),
                          boxShadow: AppShadows.soft,
                        ),
                        child: Row(
                          children: [
                            Container(
                              width: 10,
                              height: 10,
                              decoration: BoxDecoration(
                                color: widget.tracking.active
                                    ? AppColors.green
                                    : AppColors.red,
                                shape: BoxShape.circle,
                              ),
                            ),
                            const SizedBox(width: 9),
                            Expanded(
                              child: Text(
                                !widget.tracking.connected
                                    ? 'Mode Offline • Tersimpan Lokal'
                                    : widget.tracking.active
                                    ? 'Online • Live GPS Aktif'
                                    : 'Online • Pelacakan Siap',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  color: AppColors.navy,
                                  fontWeight: FontWeight.w800,
                                  fontSize: 12.5,
                                ),
                              ),
                            ),
                            if (!widget.tracking.connected ||
                                widget.tracking.queuedPoints > 0) ...[
                              TextButton(
                                onPressed: widget.tracking.syncing
                                    ? null
                                    : () async {
                                        final ownerId =
                                            widget.session.account?.id;
                                        if (ownerId == null) return;
                                        await widget.tracking.manualSync(
                                          ownerId,
                                        );
                                      },
                                style: TextButton.styleFrom(
                                  minimumSize: const Size(0, 32),
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 8,
                                  ),
                                ),
                                child: Text(
                                  widget.tracking.syncing
                                      ? 'Sinkron...'
                                      : 'Sinkron (${widget.tracking.queuedPoints})',
                                  style: const TextStyle(
                                    color: AppColors.primary,
                                    fontSize: 11,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                              ),
                            ],
                            if (widget.tracking.syncing) ...[
                              const SizedBox(width: 8),
                              const SizedBox(
                                width: 14,
                                height: 14,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      decoration: BoxDecoration(
                        color: AppColors.white,
                        shape: BoxShape.circle,
                        boxShadow: AppShadows.soft,
                      ),
                      child: IconButton(
                        onPressed: _openGoogleMaps,
                        tooltip: 'Buka di Google Maps',
                        icon: const Icon(
                          Icons.directions_rounded,
                          color: AppColors.primary,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  maxHeight: MediaQuery.sizeOf(context).height * .68,
                ),
                child: Container(
                  decoration: const BoxDecoration(
                    color: AppColors.white,
                    borderRadius: BorderRadius.vertical(
                      top: Radius.circular(AppRadius.xl),
                    ),
                    boxShadow: AppShadows.top,
                  ),
                  child: SafeArea(
                    top: false,
                    child: SingleChildScrollView(
                      padding: const EdgeInsets.fromLTRB(20, 12, 20, 16),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Center(
                            child: Container(
                              width: 40,
                              height: 4,
                              decoration: BoxDecoration(
                                color: AppColors.border,
                                borderRadius: BorderRadius.circular(4),
                              ),
                            ),
                          ),
                          const SizedBox(height: 14),
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  _order.number,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    color: AppColors.navy,
                                    fontSize: 18,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                              ),
                              const SizedBox(width: 8),
                              StatusPill(
                                _order.status,
                                label: widget.tracking.active
                                    ? 'Auto-GPS Aktif'
                                    : 'GPS Tidak Aktif',
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Text(
                            '${_order.customerName} · ${_order.destination}',
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: AppColors.muted,
                              fontSize: 12,
                              height: 1.35,
                            ),
                          ),
                          const SizedBox(height: 14),
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              _Metric(
                                icon: Icons.speed_rounded,
                                color: AppColors.primary,
                                background: AppColors.ice,
                                label: 'KECEPATAN',
                                value: widget.tracking.position == null
                                    ? '--'
                                    : '${(widget.tracking.position!.speed * 3.6).clamp(0, 220).round()} km/j',
                              ),
                              const SizedBox(width: 9),
                              _Metric(
                                icon: Icons.gps_fixed_rounded,
                                color: AppColors.greenDark,
                                background: AppColors.greenSoft,
                                label: 'AKURASI GPS',
                                value: widget.tracking.position == null
                                    ? '--'
                                    : '±${widget.tracking.position!.accuracy.round()} m',
                              ),
                              const SizedBox(width: 9),
                              _Metric(
                                icon: Icons.sync_alt_rounded,
                                color: AppColors.amberDark,
                                background: AppColors.amberSoft,
                                label: 'ANTREAN',
                                value: '${widget.tracking.queuedPoints} titik',
                              ),
                            ],
                          ),
                          if (widget.tracking.error != null) ...[
                            const SizedBox(height: 12),
                            InfoBanner(
                              message: widget.tracking.error!,
                              tone: BannerTone.error,
                            ),
                          ],
                          const SizedBox(height: 16),
                          const SectionHeading('Tahap Perjalanan'),
                          const SizedBox(height: 8),
                          for (
                            var index = 0;
                            index < driverCheckpointStages.length;
                            index++
                          )
                            _CheckpointStep(order: _order, index: index),
                          if (_order.hasCheckpoint('CP4_TIBA_TUJUAN') &&
                              missingCustomerProofs &&
                              !_order.isComplete) ...[
                            const SizedBox(height: 10),
                            const InfoBanner(
                              message:
                                  'Unggah foto kontainer, segel, dan Surat Jalan bertanda tangan di customer sebelum kembali ke depo.',
                              tone: BannerTone.warning,
                              icon: Icons.photo_camera_outlined,
                            ),
                          ],
                          if (nextCode != null) ...[
                            const SizedBox(height: 12),
                            FilledButton.icon(
                              onPressed: _checkingIn
                                  ? null
                                  : nextCode == 'CP5_KEMBALI_DEPO' &&
                                        missingCustomerProofs
                                  ? _openProofs
                                  : _checkInNext,
                              icon: _checkingIn
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                        color: AppColors.white,
                                      ),
                                    )
                                  : Icon(
                                      nextCode == 'CP6_SELESAI'
                                          ? Icons.check_circle_outline_rounded
                                          : nextCode == 'CP5_KEMBALI_DEPO' &&
                                                missingCustomerProofs
                                          ? Icons.photo_camera_outlined
                                          : Icons.location_on_outlined,
                                    ),
                              label: Text(
                                _checkingIn
                                    ? 'Menyimpan checkpoint...'
                                    : nextActionLabel,
                              ),
                              style: FilledButton.styleFrom(
                                minimumSize: const Size.fromHeight(54),
                                backgroundColor: nextCode == 'CP6_SELESAI'
                                    ? AppColors.green
                                    : AppColors.primary,
                              ),
                            ),
                          ],
                          if (_order.hasCheckpoint('CP4_TIBA_TUJUAN') &&
                              !_order.hasCheckpoint('CP6_SELESAI')) ...[
                            const SizedBox(height: 8),
                            OutlinedButton.icon(
                              onPressed: _openProofs,
                              icon: const Icon(Icons.camera_alt_outlined),
                              label: const Text('Tinjau Bukti CP4'),
                              style: OutlinedButton.styleFrom(
                                minimumSize: const Size.fromHeight(48),
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        );
      },
    ),
  );
}

class _CheckpointStep extends StatelessWidget {
  const _CheckpointStep({required this.order, required this.index});

  final DriverOrder order;
  final int index;

  @override
  Widget build(BuildContext context) {
    final stage = driverCheckpointStages[index];
    Map<String, dynamic>? checkpoint;
    for (final item in order.checkpoints) {
      if (item['kode_checkpoint'] == stage.$1) {
        checkpoint = item;
        break;
      }
    }
    final recorded = checkpoint != null;
    final active = !recorded && order.nextCheckpointCode == stage.$1;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          Container(
            width: 30,
            height: 30,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: recorded
                  ? AppColors.greenSoft
                  : active
                  ? AppColors.ice
                  : AppColors.slateSoft,
              border: Border.all(
                color: recorded
                    ? AppColors.green
                    : active
                    ? AppColors.primary
                    : AppColors.border,
              ),
            ),
            child: recorded
                ? const Icon(
                    Icons.check_rounded,
                    size: 17,
                    color: AppColors.greenDark,
                  )
                : Text(
                    'CP${index + 1}',
                    style: TextStyle(
                      fontSize: 8.5,
                      fontWeight: FontWeight.w800,
                      color: active ? AppColors.primary : AppColors.muted,
                    ),
                  ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              stage.$2,
              style: TextStyle(
                fontSize: 11.5,
                fontWeight: active ? FontWeight.w800 : FontWeight.w600,
                color: recorded || active ? AppColors.navy : AppColors.muted,
              ),
            ),
          ),
          if (recorded)
            const Text(
              'Tercatat',
              style: TextStyle(
                fontSize: 9,
                fontWeight: FontWeight.w700,
                color: AppColors.greenDark,
              ),
            ),
        ],
      ),
    );
  }
}

class _WaitingMap extends StatelessWidget {
  const _WaitingMap({this.message});

  final String? message;

  @override
  Widget build(BuildContext context) => Container(
    decoration: const BoxDecoration(
      gradient: LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [AppColors.ice, AppColors.iceBorder],
      ),
    ),
    child: Center(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(32, 0, 32, 160),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 84,
              height: 84,
              decoration: BoxDecoration(
                color: AppColors.white,
                shape: BoxShape.circle,
                boxShadow: AppShadows.soft,
              ),
              child: const Icon(
                Icons.map_outlined,
                size: 40,
                color: AppColors.primary,
              ),
            ),
            const SizedBox(height: 16),
            Text(
              message ?? 'Menunggu koordinat GPS...',
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: AppColors.muted,
                fontWeight: FontWeight.w600,
                height: 1.45,
              ),
            ),
            if (message == null) ...[
              const SizedBox(height: 16),
              const SizedBox(
                width: 110,
                child: LinearProgressIndicator(
                  borderRadius: BorderRadius.all(Radius.circular(10)),
                ),
              ),
            ],
          ],
        ),
      ),
    ),
  );
}

class _Metric extends StatelessWidget {
  const _Metric({
    required this.icon,
    required this.color,
    required this.background,
    required this.label,
    required this.value,
  });

  final IconData icon;
  final Color color;
  final Color background;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Expanded(
    child: Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.md),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 17, color: color),
          const SizedBox(height: 7),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(
              value,
              maxLines: 1,
              style: TextStyle(
                fontSize: 14,
                fontWeight: FontWeight.w800,
                color: color,
              ),
            ),
          ),
          const SizedBox(height: 3),
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              color: AppColors.muted,
              fontSize: 8.5,
              fontWeight: FontWeight.w800,
              letterSpacing: .5,
            ),
          ),
        ],
      ),
    ),
  );
}
