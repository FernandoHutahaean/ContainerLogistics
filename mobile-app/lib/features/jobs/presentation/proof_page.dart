import 'dart:io';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../app_theme.dart';
import '../../../features/tracking/data/live_tracking_service.dart';
import '../../../shared/widgets/pjl_widgets.dart';
import '../data/job.dart';
import '../data/job_repository.dart';

class ProofPage extends StatefulWidget {
  const ProofPage({
    super.key,
    required this.orderId,
    required this.repository,
    required this.session,
    required this.tracking,
  });

  final int orderId;
  final JobRepository repository;
  final SessionController session;
  final LiveTrackingService tracking;

  @override
  State<ProofPage> createState() => _ProofPageState();
}

class _ProofPageState extends State<ProofPage> {
  static const _stages = [
    (
      'foto_kontainer',
      'ambil_depo',
      'Foto kontainer',
      'Ambil foto kontainer di gudang customer.',
    ),
    (
      'foto_segel',
      'tiba_tujuan',
      'Foto segel',
      'Pastikan nomor segel terlihat jelas.',
    ),
    (
      'surat_jalan_ttd',
      'kembali_depo',
      'Surat Jalan bertanda tangan',
      'Foto Surat Jalan yang sudah ditandatangani penerima.',
    ),
  ];
  late Future<DriverOrder> _future;
  final Map<String, String> _localFiles = {};
  final Map<String, Position> _localLocations = {};
  final Map<String, DateTime> _localCaptureTimes = {};
  final Set<String> _uploading = {};
  bool _checkingIn = false;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<DriverOrder> _load() => widget.repository.get(widget.orderId);

  void _reload() => setState(() => _future = _load());

  Future<void> _pickPhoto(DriverOrder order, String kind, String stage) async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text(
                'Pilih sumber foto',
                style: TextStyle(
                  color: AppColors.navy,
                  fontWeight: FontWeight.w800,
                  fontSize: 16,
                ),
              ),
              const SizedBox(height: 12),
              _SourceTile(
                icon: Icons.camera_alt_outlined,
                title: 'Ambil Foto',
                subtitle: 'Gunakan kamera perangkat',
                onTap: () => Navigator.pop(context, ImageSource.camera),
              ),
              const SizedBox(height: 8),
              _SourceTile(
                icon: Icons.photo_library_outlined,
                title: 'Pilih dari Galeri',
                subtitle: 'Gunakan foto yang sudah ada',
                onTap: () => Navigator.pop(context, ImageSource.gallery),
              ),
            ],
          ),
        ),
      ),
    );
    if (source == null) return;
    final owner = widget.session.account?.id;
    if (owner == null) return;
    setState(() => _uploading.add(kind));
    try {
      final image = await ImagePicker().pickImage(
        source: source,
        imageQuality: 82,
        maxWidth: 1600,
      );
      if (image == null) return;
      final position = await LiveTrackingService.currentPosition();
      final capturedAt = DateTime.now();
      final result = await widget.repository.uploadPhoto(
        order: order,
        ownerId: owner,
        stage: stage,
        proofKind: kind,
        filePath: image.path,
        position: position,
        capturedAt: capturedAt,
      );
      _localFiles[kind] = image.path;
      _localLocations[kind] = position;
      _localCaptureTimes[kind] = capturedAt;
      if (!mounted) return;
      _reload();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            result.synced
                ? 'Foto berhasil diunggah dan menunggu verifikasi.'
                : 'Foto disimpan untuk sinkronisasi saat jaringan tersedia.',
          ),
        ),
      );
    } on ApiFailure catch (failure) {
      if (mounted) await _message(failure.message);
    } on LocationAccessFailure catch (failure) {
      if (mounted) await _message(failure.message);
    } catch (error) {
      if (mounted) {
        await _message(
          'Foto belum dapat diproses. Pastikan izin kamera dan lokasi aktif.',
        );
      }
    } finally {
      if (mounted) setState(() => _uploading.remove(kind));
    }
  }

  Future<void> _checkInNext(DriverOrder order) async {
    final code = order.nextCheckpointCode;
    if (_checkingIn || code == null) return;
    if (code == 'CP5_KEMBALI_DEPO' && !order.hasAllCustomerProofs) {
      await _message('Lengkapi tiga bukti customer sebelum kembali ke depo.');
      return;
    }
    if (code != 'CP5_KEMBALI_DEPO' && code != 'CP6_SELESAI') return;
    if (code == 'CP6_SELESAI') {
      final confirmed = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Selesaikan pengembalian kontainer?'),
          content: Text(
            'Pastikan kontainer kosong sudah diserahkan di ${order.returnDepot}.',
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
      final position = await LiveTrackingService.currentPosition();
      final updated = await widget.repository.checkInCheckpoint(
        order.id,
        code,
        position,
      );
      if (!mounted) return;
      setState(() => _future = Future.value(updated));
      if (code == 'CP6_SELESAI') {
        await widget.tracking.stop();
        if (mounted) Navigator.pop(context);
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'CP5 tercatat. Kontainer kosong dapat diserahkan di depo.',
            ),
          ),
        );
      }
    } on ApiFailure catch (failure) {
      if (mounted) await _message(failure.message);
      _reload();
    } on LocationAccessFailure catch (failure) {
      if (mounted) await _message(failure.message);
    } finally {
      if (mounted) setState(() => _checkingIn = false);
    }
  }

  Future<void> _message(String message) => showDialog<void>(
    context: context,
    builder: (_) => AlertDialog(
      content: Text(message, textAlign: TextAlign.center),
      actionsPadding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
      actionsAlignment: MainAxisAlignment.center,
      actions: [
        FilledButton(
          onPressed: () => Navigator.pop(context),
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(50)),
          child: const Text('Mengerti'),
        ),
      ],
    ),
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Bukti Lapangan'),
      actions: [
        IconButton(
          onPressed: _reload,
          icon: const Icon(Icons.refresh_rounded),
          tooltip: 'Muat ulang',
        ),
      ],
    ),
    body: FutureBuilder<DriverOrder>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting &&
            !snapshot.hasData) {
          return const LoadingView();
        }
        if (snapshot.hasError) {
          return ErrorView(
            message: snapshot.error is ApiFailure
                ? (snapshot.error as ApiFailure).message
                : 'Bukti belum dapat dimuat.',
            onRetry: _reload,
          );
        }
        final order = snapshot.data!;
        final uploaded = _stages
            .where((stage) => order.photoAt(stage.$1) != null)
            .length;
        final isComplete = order.isComplete;
        final proofWindowOpen =
            order.isInTransit &&
            order.hasCheckpoint('CP4_TIBA_TUJUAN') &&
            !order.hasCheckpoint('CP5_KEMBALI_DEPO');
        final nextCode = order.nextCheckpointCode;
        return Column(
          children: [
            Expanded(
              child: ListView(
                padding: const EdgeInsets.fromLTRB(18, 4, 18, 20),
                children: [
                  // ---------------- Progres ----------------
                  Container(
                    padding: const EdgeInsets.all(18),
                    decoration: BoxDecoration(
                      gradient: AppGradients.hero,
                      borderRadius: BorderRadius.circular(AppRadius.xl),
                      boxShadow: AppShadows.raised,
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Container(
                              width: 40,
                              height: 40,
                              decoration: BoxDecoration(
                                color: AppColors.white.withValues(alpha: .16),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: const Icon(
                                Icons.fact_check_outlined,
                                color: AppColors.white,
                                size: 22,
                              ),
                            ),
                            const SizedBox(width: 11),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  const Text(
                                    'BUKTI PERJALANAN',
                                    style: TextStyle(
                                      color: AppColors.iceBorder,
                                      fontSize: 9.5,
                                      fontWeight: FontWeight.w800,
                                      letterSpacing: 1,
                                    ),
                                  ),
                                  Text(
                                    order.number,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w800,
                                      color: AppColors.white,
                                      fontSize: 16,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            Text(
                              '$uploaded/3',
                              style: const TextStyle(
                                fontSize: 22,
                                color: AppColors.white,
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 15),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(20),
                          child: LinearProgressIndicator(
                            value: uploaded / 3,
                            minHeight: 8,
                            backgroundColor: AppColors.white.withValues(
                              alpha: .2,
                            ),
                            color: AppColors.green,
                          ),
                        ),
                        const SizedBox(height: 10),
                        const Text(
                          'Foto wajib dilengkapi sesuai urutan perjalanan.',
                          style: TextStyle(color: AppColors.ice, fontSize: 12),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),
                  if (!proofWindowOpen && !isComplete) ...[
                    const InfoBanner(
                      message:
                          'Bukti kontainer, segel, dan Surat Jalan diunggah saat bongkar di customer setelah CP4.',
                      tone: BannerTone.warning,
                      icon: Icons.location_on_outlined,
                    ),
                    const SizedBox(height: 12),
                  ],

                  // ---------------- Kartu tahap ----------------
                  for (final stage in _stages) ...[
                    _PhotoStageCard(
                      repository: widget.repository,
                      order: order,
                      kind: stage.$1,
                      stage: stage.$2,
                      title: stage.$3,
                      subtitle: stage.$4,
                      localPath: _localFiles[stage.$1],
                      localPosition: _localLocations[stage.$1],
                      localCapturedAt: _localCaptureTimes[stage.$1],
                      uploading: _uploading.contains(stage.$1),
                      readOnly: !proofWindowOpen,
                      onUpload: () => _pickPhoto(order, stage.$1, stage.$2),
                    ),
                    const SizedBox(height: 12),
                  ],
                  if (isComplete)
                    const InfoBanner(
                      message:
                          'Pengiriman selesai. Status verifikasi foto tampil di setiap bukti.',
                      tone: BannerTone.success,
                      icon: Icons.verified_rounded,
                    ),
                ],
              ),
            ),

            // ---------------- Bar bawah ----------------
            if (!isComplete)
              Container(
                width: double.infinity,
                padding: const EdgeInsets.fromLTRB(18, 12, 18, 12),
                decoration: const BoxDecoration(
                  color: AppColors.white,
                  border: Border(top: BorderSide(color: AppColors.border)),
                  boxShadow: AppShadows.top,
                ),
                child: SafeArea(
                  top: false,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (nextCode == 'CP5_KEMBALI_DEPO' ||
                          nextCode == 'CP6_SELESAI')
                        FilledButton.icon(
                          onPressed:
                              _checkingIn ||
                                  (nextCode == 'CP5_KEMBALI_DEPO' &&
                                      !order.hasAllCustomerProofs)
                              ? null
                              : () => _checkInNext(order),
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
                                      : Icons.location_on_outlined,
                                ),
                          label: Text(
                            _checkingIn
                                ? 'Menyimpan checkpoint...'
                                : nextCode == 'CP5_KEMBALI_DEPO'
                                ? 'CP5 · Tiba di Depo Pengembalian'
                                : 'CP6 · Selesai Drop Kontainer',
                          ),
                          style: FilledButton.styleFrom(
                            minimumSize: const Size.fromHeight(56),
                            backgroundColor: nextCode == 'CP6_SELESAI'
                                ? AppColors.green
                                : AppColors.primary,
                          ),
                        ),
                      if (nextCode == 'CP5_KEMBALI_DEPO' &&
                          !order.hasAllCustomerProofs)
                        const Padding(
                          padding: EdgeInsets.only(top: 8),
                          child: Text(
                            'Unggah seluruh bukti customer sebelum check-in CP5.',
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              color: AppColors.muted,
                              fontSize: 11,
                              height: 1.4,
                            ),
                          ),
                        ),
                      if (nextCode != 'CP5_KEMBALI_DEPO' &&
                          nextCode != 'CP6_SELESAI')
                        OutlinedButton.icon(
                          onPressed: () => Navigator.pop(context),
                          icon: const Icon(Icons.route_outlined),
                          label: const Text('Kembali ke perjalanan'),
                          style: OutlinedButton.styleFrom(
                            minimumSize: const Size.fromHeight(50),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    ),
  );
}

// ---------------------------------------------------------------------------
// Pilihan sumber foto
// ---------------------------------------------------------------------------

class _SourceTile extends StatelessWidget {
  const _SourceTile({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Material(
    color: AppColors.ice,
    borderRadius: BorderRadius.circular(AppRadius.md),
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.md),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Row(
          children: [
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                color: AppColors.primary,
                borderRadius: BorderRadius.circular(13),
              ),
              child: Icon(icon, color: AppColors.white),
            ),
            const SizedBox(width: 13),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: const TextStyle(
                      color: AppColors.navy,
                      fontWeight: FontWeight.w800,
                      fontSize: 14,
                    ),
                  ),
                  Text(
                    subtitle,
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 11.5,
                    ),
                  ),
                ],
              ),
            ),
            const Icon(Icons.chevron_right_rounded, color: AppColors.muted),
          ],
        ),
      ),
    ),
  );
}

// ---------------------------------------------------------------------------
// Kartu tahap foto
// ---------------------------------------------------------------------------

class _PhotoStageCard extends StatelessWidget {
  const _PhotoStageCard({
    required this.repository,
    required this.order,
    required this.kind,
    required this.stage,
    required this.title,
    required this.subtitle,
    required this.localPath,
    required this.localPosition,
    required this.localCapturedAt,
    required this.uploading,
    required this.readOnly,
    required this.onUpload,
  });

  final JobRepository repository;
  final DriverOrder order;
  final String kind;
  final String stage;
  final String title;
  final String subtitle;
  final String? localPath;
  final Position? localPosition;
  final DateTime? localCapturedAt;
  final bool uploading;
  final bool readOnly;
  final VoidCallback onUpload;

  @override
  Widget build(BuildContext context) {
    final photo = order.photoAt(kind);
    final status =
        '${photo?['status_verifikasi'] ?? (localPath != null ? 'menunggu_sinkronisasi' : 'belum_diunggah')}';
    final photoUrl = photo?['url']?.toString();
    final url = photoUrl == null ? null : repository.repositoryUrl(photoUrl);
    final rejectedReason = photo?['catatan_penolakan']?.toString();
    final verified = status == 'terverifikasi' || photo?['verified'] == true;
    final canChange =
        !verified && (!readOnly || (order.isComplete && status == 'ditolak'));
    final step = kind == 'foto_kontainer'
        ? '01'
        : kind == 'foto_segel'
        ? '02'
        : '03';
    final hasImage = url != null || localPath != null;

    final Object? lat =
        photo?['latitude'] ?? localPosition?.latitude.toStringAsFixed(6);
    final Object? lng =
        photo?['longitude'] ?? localPosition?.longitude.toStringAsFixed(6);
    final String timeLabel = photo?['uploaded_at'] != null
        ? formatDateTime('${photo!['uploaded_at']}')
        : localCapturedAt == null
        ? 'Waktu belum tersedia'
        : formatDateTime(localCapturedAt!.toIso8601String());

    final done = photo != null || localPath != null;
    final Color stepColor = verified
        ? AppColors.green
        : status == 'ditolak'
        ? AppColors.red
        : AppColors.primary;

    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 38,
                height: 38,
                decoration: BoxDecoration(
                  color: done ? stepColor : AppColors.ice,
                  shape: BoxShape.circle,
                ),
                child: Center(
                  child: done && verified
                      ? const Icon(
                          Icons.check_rounded,
                          color: AppColors.white,
                          size: 20,
                        )
                      : Text(
                          step,
                          style: TextStyle(
                            color: done ? AppColors.white : AppColors.primary,
                            fontWeight: FontWeight.w800,
                            fontSize: 12,
                          ),
                        ),
                ),
              ),
              const SizedBox(width: 11),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: const TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 14.5,
                        color: AppColors.navy,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      subtitle,
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 11.5,
                        height: 1.35,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Align(alignment: Alignment.centerLeft, child: StatusPill(status)),
          const SizedBox(height: 12),

          // ---------------- Area foto ----------------
          if (hasImage)
            ClipRRect(
              borderRadius: BorderRadius.circular(AppRadius.md),
              child: SizedBox(
                height: 180,
                width: double.infinity,
                child: localPath != null
                    ? Image.file(File(localPath!), fit: BoxFit.cover)
                    : CachedNetworkImage(
                        imageUrl: url!,
                        fit: BoxFit.cover,
                        placeholder: (_, __) => const ColoredBox(
                          color: AppColors.canvas,
                          child: Center(
                            child: CircularProgressIndicator(strokeWidth: 2),
                          ),
                        ),
                        errorWidget: (_, __, ___) => const ColoredBox(
                          color: AppColors.canvas,
                          child: Center(
                            child: Icon(
                              Icons.broken_image_outlined,
                              color: AppColors.muted,
                              size: 32,
                            ),
                          ),
                        ),
                      ),
              ),
            )
          else
            Material(
              color: AppColors.ice,
              borderRadius: BorderRadius.circular(AppRadius.md),
              child: InkWell(
                onTap: canChange && !uploading ? onUpload : null,
                borderRadius: BorderRadius.circular(AppRadius.md),
                child: Container(
                  height: 120,
                  width: double.infinity,
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(AppRadius.md),
                    border: Border.all(color: AppColors.iceBorder, width: 1.4),
                  ),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(
                        Icons.add_a_photo_outlined,
                        color: canChange ? AppColors.primary : AppColors.muted,
                        size: 32,
                      ),
                      const SizedBox(height: 8),
                      Text(
                        canChange
                            ? 'Ketuk untuk menambah foto'
                            : 'Belum ada foto',
                        style: TextStyle(
                          color: canChange
                              ? AppColors.primary
                              : AppColors.muted,
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),

          // ---------------- Alasan penolakan ----------------
          if (rejectedReason != null && rejectedReason.isNotEmpty) ...[
            const SizedBox(height: 12),
            InfoBanner(
              message: 'Alasan penolakan: $rejectedReason',
              tone: BannerTone.error,
              icon: Icons.report_gmailerrorred_rounded,
            ),
            const SizedBox(height: 0),
          ],

          // ---------------- Metadata ----------------
          if (photo != null) ...[
            const SizedBox(height: 12),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Padding(
                  padding: EdgeInsets.only(top: 1),
                  child: Icon(
                    Icons.cloud_done_outlined,
                    size: 13,
                    color: AppColors.muted,
                  ),
                ),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    'Diunggah ${formatDateTime('${photo['uploaded_at'] ?? ''}')}${photo['verified_by'] != null ? ' · Diverifikasi oleh ${photo['verified_by']}' : ''}',
                    style: const TextStyle(
                      fontSize: 11,
                      color: AppColors.muted,
                      height: 1.35,
                    ),
                  ),
                ),
              ],
            ),
          ],
          if (photo != null || localPosition != null) ...[
            const SizedBox(height: 6),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Padding(
                  padding: EdgeInsets.only(top: 1),
                  child: Icon(
                    Icons.place_outlined,
                    size: 13,
                    color: AppColors.muted,
                  ),
                ),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    'GPS $lat, $lng · $timeLabel',
                    style: const TextStyle(
                      fontSize: 10.5,
                      color: AppColors.muted,
                      height: 1.35,
                    ),
                  ),
                ),
              ],
            ),
          ],
          if (localPath != null && photo == null) ...[
            const SizedBox(height: 10),
            const InfoBanner(
              message: 'Menunggu sinkronisasi jaringan',
              tone: BannerTone.warning,
              icon: Icons.sync_rounded,
            ),
            const SizedBox(height: 0),
          ],

          // ---------------- Tombol ----------------
          if (canChange && (hasImage || uploading)) ...[
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: uploading ? null : onUpload,
              icon: uploading
                  ? const SizedBox(
                      width: 16,
                      height: 16,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : Icon(
                      photo == null
                          ? Icons.camera_alt_outlined
                          : Icons.refresh_rounded,
                    ),
              label: Text(
                uploading
                    ? 'Memproses foto...'
                    : photo == null
                    ? 'Ambil / Pilih Foto'
                    : status == 'ditolak'
                    ? 'Unggah Ulang Foto'
                    : 'Ganti Foto',
              ),
              style: OutlinedButton.styleFrom(
                minimumSize: const Size.fromHeight(50),
              ),
            ),
          ],
          if (canChange && !hasImage && !uploading) ...[
            const SizedBox(height: 12),
            FilledButton.icon(
              onPressed: onUpload,
              icon: const Icon(Icons.camera_alt_outlined),
              label: const Text('Ambil / Pilih Foto'),
              style: FilledButton.styleFrom(
                minimumSize: const Size.fromHeight(50),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
