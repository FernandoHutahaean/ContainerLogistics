import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../app_theme.dart';
import '../../../features/tracking/data/live_tracking_service.dart';
import '../../../features/tracking/presentation/tracking_page.dart';
import '../../../shared/widgets/pjl_widgets.dart';
import '../data/job.dart';
import '../data/job_repository.dart';
import 'checkpoint_confirm_page.dart';
import 'proof_page.dart';

class JobDetailPage extends StatefulWidget {
  const JobDetailPage({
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
  State<JobDetailPage> createState() => _JobDetailPageState();
}

class _JobDetailPageState extends State<JobDetailPage> {
  late Future<DriverOrder> _future;
  final _container = TextEditingController();
  final _seal = TextEditingController();
  bool _busy = false;

  static final _containerPattern = RegExp(r'^[A-Z]{4}\d{6,7}$');

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _container.dispose();
    _seal.dispose();
    super.dispose();
  }

  Future<DriverOrder> _load() async {
    final order = await widget.repository.get(widget.orderId);
    if (_container.text.isEmpty) _container.text = order.containerNumber;
    if (_seal.text.isEmpty) _seal.text = order.sealNumber;
    return order;
  }

  void _reload() => setState(() => _future = _load());

  Future<void> _openDocument(String path) async {
    final uri = Uri.tryParse(widget.repository.applicationUrl(path));
    if (uri == null ||
        !await launchUrl(uri, mode: LaunchMode.externalApplication)) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Dokumen belum dapat dibuka. Coba lagi nanti.'),
          ),
        );
      }
    }
  }

  Future<void> _start(DriverOrder order) async {
    final number = _container.text.trim().toUpperCase();
    if (!_containerPattern.hasMatch(number)) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
            'Format nomor kontainer tidak valid. Contoh: CONT001234',
          ),
        ),
      );
      return;
    }
    setState(() => _busy = true);
    try {
      final position = await LiveTrackingService.currentPosition();
      final started = await widget.repository.start(
        order,
        number,
        position,
        seal: _seal.text,
      );
      final owner = widget.session.account?.id;
      if (owner != null) {
        await widget.tracking.start(started, owner, initialPosition: position);
      }
      if (!mounted) return;
      await Navigator.push(
        context,
        MaterialPageRoute<void>(
          builder: (_) => TrackingPage(
            order: started,
            repository: widget.repository,
            session: widget.session,
            tracking: widget.tracking,
          ),
        ),
      );
      if (mounted) _reload();
    } on LocationAccessFailure catch (failure) {
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (_) => AlertDialog(
          icon: const CircleAvatar(
            radius: 28,
            backgroundColor: AppColors.redSoft,
            child: Icon(
              Icons.location_off_rounded,
              color: AppColors.red,
              size: 30,
            ),
          ),
          title: const Text(
            'Izin lokasi diperlukan',
            textAlign: TextAlign.center,
          ),
          content: Text(failure.message, textAlign: TextAlign.center),
          actionsOverflowDirection: VerticalDirection.down,
          actionsOverflowAlignment: OverflowBarAlignment.center,
          actions: [
            if (failure.openSettings)
              FilledButton(
                onPressed: () async {
                  Navigator.pop(context);
                  await Geolocator.openAppSettings();
                },
                child: const Text('Buka Pengaturan'),
              ),
            if (failure.openLocationSettings)
              FilledButton(
                onPressed: () async {
                  Navigator.pop(context);
                  await Geolocator.openLocationSettings();
                },
                child: const Text('Aktifkan Lokasi'),
              ),
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Nanti'),
            ),
          ],
        ),
      );
    } on ApiFailure catch (failure) {
      if (mounted) await _showFailure(failure.message);
      _reload();
    } catch (error) {
      if (mounted) {
        await _showFailure(
          'Lokasi belum dapat diakses. Periksa GPS dan izin perangkat.',
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _showFailure(String message) => showDialog<void>(
    context: context,
    builder: (_) => AlertDialog(
      icon: const CircleAvatar(
        radius: 28,
        backgroundColor: AppColors.amberSoft,
        child: Icon(
          Icons.info_outline_rounded,
          color: AppColors.amber,
          size: 30,
        ),
      ),
      title: const Text(
        'Perjalanan belum dimulai',
        textAlign: TextAlign.center,
      ),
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

  Future<void> _openProofs(DriverOrder order) async {
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => ProofPage(
          orderId: order.id,
          repository: widget.repository,
          session: widget.session,
          tracking: widget.tracking,
        ),
      ),
    );
    if (mounted) _reload();
  }

  Future<void> _openTracking(DriverOrder order) async {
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

  Future<void> _checkInNext(DriverOrder order) async {
    final code = order.nextCheckpointCode;
    if (code == null || _busy) return;
    if (code == 'CP5_KEMBALI_DEPO' && !order.hasAllCustomerProofs) {
      await _openProofs(order);
      return;
    }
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

    setState(() => _busy = true);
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
            order: order,
            checkpointCode: code,
            checkpointLabel: stageLabel,
            repository: widget.repository,
            session: widget.session,
            tracking: widget.tracking,
          ),
        ),
      );
      if (updated == null || !mounted) return;
      setState(() => _future = Future.value(updated));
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
        await _openProofs(updated);
      } else if (code == 'CP6_SELESAI') {
        await widget.tracking.stop();
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(
              content: Text('DO selesai. Armada siap untuk tugas berikutnya.'),
            ),
          );
        }
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Checkpoint ${code.substring(2, 3)} tercatat & terkirim ke Chat Admin.'),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _checkpointActionLabel(String? code) => switch (code) {
    'CP2_TIBA_DEPO' => 'CP2 · Tiba di Depo Pengambilan',
    'CP3_KELUAR_DEPO' => 'CP3 · Keluar Depo menuju Customer',
    'CP4_TIBA_TUJUAN' => 'CP4 · Tiba & bongkar di Customer',
    'CP5_KEMBALI_DEPO' => 'CP5 · Tiba di Depo Pengembalian',
    'CP6_SELESAI' => 'CP6 · Selesai Drop Kontainer',
    _ => 'Checkpoint berikutnya',
  };

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Row(
        children: [
          const PjlLogo(size: 30),
          const SizedBox(width: 9),
          const Expanded(child: Text('Detail Delivery Order')),
        ],
      ),
      actions: [
        IconButton(
          onPressed: _reload,
          tooltip: 'Muat ulang',
          icon: const Icon(Icons.refresh_rounded),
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
                : 'Detail DO belum dapat dimuat.',
            onRetry: _reload,
          );
        }
        final order = snapshot.data!;
        final stages = ['ambil_depo', 'tiba_tujuan', 'kembali_depo'];
        final uploaded = stages
            .where((stage) => order.photoAt(stage) != null)
            .length;
        return ListView(
          keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 28),
          children: [
            ListenableBuilder(
              listenable: widget.tracking,
              builder: (context, _) {
                if (widget.tracking.connected && widget.tracking.queuedPoints == 0) {
                  return const SizedBox.shrink();
                }
                return Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: ConnectionStatusBanner(
                    online: widget.tracking.connected,
                    gpsActive: widget.tracking.active,
                    reverbConnected: false,
                    pendingCount: widget.tracking.queuedPoints,
                    syncing: widget.tracking.syncing,
                    onSyncNow: () async {
                      final ownerId = widget.session.account?.id;
                      if (ownerId == null) return;
                      final report = await widget.tracking.manualSync(ownerId);
                      if (!context.mounted) return;
                      ScaffoldMessenger.of(context).showSnackBar(
                        SnackBar(
                          content: Text(
                            report.synced > 0
                                ? '${report.synced} data berhasil disinkronkan.'
                                : 'Antrean sinkronisasi diperbarui.',
                          ),
                        ),
                      );
                      if (report.synced > 0) _reload();
                    },
                  ),
                );
              },
            ),
            // ---------------- Hero ----------------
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
                      Expanded(
                        child: Text(
                          order.number,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 21,
                            fontWeight: FontWeight.w800,
                            color: AppColors.white,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      StatusPill(order.status),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      const Icon(
                        Icons.business_rounded,
                        size: 15,
                        color: AppColors.iceBorder,
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: Text(
                          order.customerName,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: AppColors.ice,
                            fontSize: 13,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      _HeroTag(
                        icon: Icons.calendar_today_outlined,
                        label: formatDate(order.loadDate),
                      ),
                      _HeroTag(
                        icon: Icons.inventory_2_outlined,
                        label: order.containerSize,
                      ),
                      _HeroTag(
                        icon: Icons.local_shipping_outlined,
                        label: order.plateNumber,
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // ---------------- Rute ----------------
            AppCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const SectionHeading('Rute Pengiriman'),
                  const SizedBox(height: 16),
                  _RoutePoint(
                    icon: Icons.trip_origin,
                    label: 'DEPO AMBIL',
                    value: order.origin,
                  ),
                  Padding(
                    padding: const EdgeInsets.only(left: 8),
                    child: Container(
                      width: 2,
                      height: 22,
                      color: AppColors.iceBorder,
                    ),
                  ),
                  _RoutePoint(
                    icon: Icons.location_on_rounded,
                    label: 'GUDANG CUSTOMER',
                    value: order.destination,
                    color: AppColors.sky,
                  ),
                  Padding(
                    padding: const EdgeInsets.only(left: 8),
                    child: Container(
                      width: 2,
                      height: 22,
                      color: AppColors.iceBorder,
                    ),
                  ),
                  _RoutePoint(
                    icon: Icons.keyboard_return_rounded,
                    label: 'DEPO KEMBALI',
                    value: order.returnDepot,
                    color: AppColors.green,
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // ---------------- Informasi muatan ----------------
            AppCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const SectionHeading('Informasi Muatan'),
                  const SizedBox(height: 6),
                  _DetailRow(
                    'Nomor segel',
                    order.sealNumber.isEmpty ? '-' : order.sealNumber,
                  ),
                  _DetailRow(
                    'Nomor NPE / Pelabuhan',
                    order.npeNumber.isEmpty ? '-' : order.npeNumber,
                  ),
                  if (order.cargoNotes.isNotEmpty)
                    _DetailRow('Catatan muatan', order.cargoNotes),
                ],
              ),
            ),
            const SizedBox(height: 14),
            AppCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const SectionHeading('Informasi Kepelabuhanan'),
                  const SizedBox(height: 6),
                  _DetailRow('Gudang / Depo Asal', order.origin),
                  _DetailRow('Depo Pengembalian Kontainer', order.returnDepot),
                  _DetailRow(
                    'No. Kontainer',
                    order.containerNumber.isEmpty
                        ? 'Diisi sebelum mulai'
                        : order.containerNumber,
                  ),
                  _DetailRow('Tgl. Tiba', order.arrivalDateLabel),
                  _DetailRow(
                    'Kapal',
                    order.vesselName.isEmpty ? '-' : order.vesselName,
                  ),
                  _DetailRow(
                    'No. B/L',
                    order.billOfLading.isEmpty ? '-' : order.billOfLading,
                  ),
                  _DetailRow(
                    'No. AJU',
                    order.customsReference.isEmpty
                        ? '-'
                        : order.customsReference,
                  ),
                  if (order.companyDoNumber.isNotEmpty)
                    _DetailRow('DO perusahaan', order.companyDoNumber),
                  const SizedBox(height: 14),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: order.waybillPdfUrl.isEmpty
                          ? null
                          : () => _openDocument(order.waybillPdfUrl),
                      icon: const Icon(Icons.picture_as_pdf_outlined),
                      label: Text(
                        order.waybillNumber.isEmpty
                            ? 'Surat Jalan PJL'
                            : 'Surat Jalan PJL · ${order.waybillNumber}',
                      ),
                    ),
                  ),
                  const SizedBox(height: 9),
                  SizedBox(
                    width: double.infinity,
                    child: OutlinedButton.icon(
                      onPressed: order.externalDoUrl.isEmpty
                          ? null
                          : () => _openDocument(order.externalDoUrl),
                      icon: const Icon(Icons.description_outlined),
                      label: const Text('DO Pengirim'),
                    ),
                  ),
                  if (order.waybillPdfUrl.isEmpty ||
                      order.externalDoUrl.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Text(
                        'Dokumen yang belum tersedia akan diaktifkan setelah diterbitkan.',
                        style: Theme.of(
                          context,
                        ).textTheme.bodySmall?.copyWith(color: AppColors.muted),
                      ),
                    ),
                ],
              ),
            ),

            // ---------------- Konfirmasi kontainer & mulai ----------------
            if (order.canStart) ...[
              const SizedBox(height: 14),
              AppCard(
                color: AppColors.ice,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const SectionHeading('Konfirmasi Kontainer'),
                    const SizedBox(height: 8),
                    const Text(
                      'Masukkan nomor kontainer yang terpasang sebelum memulai perjalanan.',
                      style: TextStyle(
                        color: AppColors.muted,
                        fontSize: 12,
                        height: 1.45,
                      ),
                    ),
                    const SizedBox(height: 14),
                    TextField(
                      controller: _container,
                      textCapitalization: TextCapitalization.characters,
                      textInputAction: TextInputAction.next,
                      onChanged: (_) => setState(() {}),
                      decoration: InputDecoration(
                        labelText: 'Nomor kontainer',
                        hintText: 'CONT001234',
                        helperText: '4 huruf + 6 atau 7 angka',
                        prefixIcon: const Icon(Icons.inventory_2_outlined),
                        suffixIcon:
                            _containerPattern.hasMatch(
                              _container.text.trim().toUpperCase(),
                            )
                            ? const Icon(
                                Icons.check_circle_rounded,
                                color: AppColors.green,
                              )
                            : null,
                      ),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: _seal,
                      textInputAction: TextInputAction.done,
                      decoration: const InputDecoration(
                        labelText: 'Nomor segel (opsional)',
                        prefixIcon: Icon(Icons.lock_outline),
                      ),
                    ),
                    const SizedBox(height: 16),
                    FilledButton.icon(
                      onPressed: _busy ? null : () => _start(order),
                      icon: _busy
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: AppColors.white,
                              ),
                            )
                          : const Icon(Icons.play_arrow_rounded),
                      label: Text(_busy ? 'Memulai...' : 'Mulai Perjalanan'),
                      style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(56),
                      ),
                    ),
                  ],
                ),
              ),
            ],

            // ---------------- Dalam perjalanan ----------------
            if (order.isInTransit) ...[
              const SizedBox(height: 14),
              AppCard(
                color: AppColors.ice,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Container(
                          width: 40,
                          height: 40,
                          decoration: BoxDecoration(
                            color: AppColors.primary,
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: const Icon(
                            Icons.my_location_rounded,
                            color: AppColors.white,
                            size: 21,
                          ),
                        ),
                        const SizedBox(width: 11),
                        const Expanded(
                          child: Text(
                            'Perjalanan sedang berlangsung',
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              color: AppColors.navy,
                              fontSize: 14,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    const Text(
                      'Pelacakan GPS otomatis berjalan saat aplikasi aktif.',
                      style: TextStyle(
                        color: AppColors.muted,
                        fontSize: 12,
                        height: 1.4,
                      ),
                    ),
                    const SizedBox(height: 14),
                    Row(
                      children: [
                        const Icon(
                          Icons.photo_camera_outlined,
                          size: 15,
                          color: AppColors.primary,
                        ),
                        const SizedBox(width: 6),
                        Text(
                          'Bukti foto $uploaded dari 3',
                          style: const TextStyle(
                            color: AppColors.primary,
                            fontSize: 12,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 7),
                    ClipRRect(
                      borderRadius: BorderRadius.circular(20),
                      child: LinearProgressIndicator(
                        value: uploaded / 3,
                        minHeight: 7,
                        backgroundColor: AppColors.white,
                        color: AppColors.primary,
                      ),
                    ),
                    if (order.hasCheckpoint('CP4_TIBA_TUJUAN') &&
                        !order.hasCheckpoint('CP5_KEMBALI_DEPO')) ...[
                      const SizedBox(height: 18),
                      const SectionHeading('Bukti Wajib Sebelum CP 5'),
                      const SizedBox(height: 4),
                      Text(
                        'Lengkapi bukti bongkar di Gudang Customer.',
                        style: Theme.of(
                          context,
                        ).textTheme.bodySmall?.copyWith(color: AppColors.muted),
                      ),
                      const SizedBox(height: 10),
                      _ProofRequirementCard(
                        label: 'Foto kontainer',
                        icon: Icons.inventory_2_outlined,
                        uploaded: order.photoAt('foto_kontainer') != null,
                        onTap: () => _openProofs(order),
                      ),
                      const SizedBox(height: 8),
                      _ProofRequirementCard(
                        label: 'Foto segel',
                        icon: Icons.lock_outline_rounded,
                        uploaded: order.photoAt('foto_segel') != null,
                        onTap: () => _openProofs(order),
                      ),
                      const SizedBox(height: 8),
                      _ProofRequirementCard(
                        label: 'Surat Jalan bertanda tangan',
                        icon: Icons.draw_outlined,
                        uploaded: order.photoAt('surat_jalan_ttd') != null,
                        onTap: () => _openProofs(order),
                      ),
                    ],
                    const SizedBox(height: 16),
                    const SectionHeading('Tahap Perjalanan'),
                    const SizedBox(height: 8),
                    for (
                      var index = 0;
                      index < driverCheckpointStages.length;
                      index++
                    ) ...[
                      _CheckpointStep(order: order, index: index),
                      if (index < driverCheckpointStages.length - 1)
                        Padding(
                          padding: const EdgeInsets.only(left: 14),
                          child: Container(
                            width: 2,
                            height: 12,
                            color: AppColors.iceBorder,
                          ),
                        ),
                    ],
                    if (order.hasCheckpoint('CP4_TIBA_TUJUAN') &&
                        !order.hasAllCustomerProofs &&
                        !order.hasCheckpoint('CP5_KEMBALI_DEPO')) ...[
                      const SizedBox(height: 10),
                      const InfoBanner(
                        message:
                            'Lengkapi foto kontainer, foto segel, dan Surat Jalan bertanda tangan sebelum kembali ke depo.',
                        tone: BannerTone.warning,
                        icon: Icons.photo_camera_outlined,
                      ),
                    ],
                    if (order.nextCheckpointCode != null) ...[
                      const SizedBox(height: 12),
                      FilledButton.icon(
                        onPressed: _busy ? null : () => _checkInNext(order),
                        icon: _busy
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: AppColors.white,
                                ),
                              )
                            : Icon(
                                order.nextCheckpointCode == 'CP6_SELESAI'
                                    ? Icons.check_circle_outline_rounded
                                    : order.nextCheckpointCode ==
                                              'CP5_KEMBALI_DEPO' &&
                                          !order.hasAllCustomerProofs
                                    ? Icons.photo_camera_outlined
                                    : Icons.location_on_outlined,
                              ),
                        label: Text(
                          _busy
                              ? 'Menyimpan checkpoint...'
                              : _checkpointActionLabel(
                                  order.nextCheckpointCode,
                                ),
                        ),
                        style: FilledButton.styleFrom(
                          minimumSize: const Size.fromHeight(54),
                          backgroundColor:
                              order.nextCheckpointCode == 'CP6_SELESAI'
                              ? AppColors.green
                              : AppColors.primary,
                        ),
                      ),
                    ],
                    const SizedBox(height: 12),
                    FilledButton.icon(
                      onPressed: () => _openProofs(order),
                      icon: const Icon(Icons.photo_camera_outlined),
                      label: const Text('Bukti Lapangan'),
                      style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(54),
                      ),
                    ),
                    const SizedBox(height: 8),
                    OutlinedButton.icon(
                      onPressed: () => _openTracking(order),
                      icon: const Icon(Icons.map_outlined),
                      label: const Text('Lihat Pelacakan'),
                      style: OutlinedButton.styleFrom(
                        minimumSize: const Size.fromHeight(50),
                      ),
                    ),
                  ],
                ),
              ),
            ],

            // ---------------- Selesai ----------------
            if (order.isComplete) ...[
              const SizedBox(height: 14),
              const InfoBanner(
                message:
                    'Pengiriman ini sudah selesai. Bukti foto dapat dilihat kembali.',
                tone: BannerTone.success,
                icon: Icons.verified_rounded,
              ),
              FilledButton.icon(
                onPressed: () => _openProofs(order),
                icon: const Icon(Icons.verified_outlined),
                label: const Text('Lihat Rincian & Bukti Terverifikasi'),
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(56),
                ),
              ),
            ],
          ],
        );
      },
    ),
  );
}

// ---------------------------------------------------------------------------
// Komponen
// ---------------------------------------------------------------------------

class _HeroTag extends StatelessWidget {
  const _HeroTag({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
    decoration: BoxDecoration(
      color: AppColors.white.withValues(alpha: .14),
      borderRadius: BorderRadius.circular(10),
      border: Border.all(color: AppColors.white.withValues(alpha: .16)),
    ),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 14, color: AppColors.ice),
        const SizedBox(width: 6),
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 130),
          child: Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontSize: 11.5,
              fontWeight: FontWeight.w700,
              color: AppColors.white,
            ),
          ),
        ),
      ],
    ),
  );
}

class _RoutePoint extends StatelessWidget {
  const _RoutePoint({
    required this.icon,
    required this.label,
    required this.value,
    this.color = AppColors.primary,
  });

  final IconData icon;
  final String label;
  final String value;
  final Color color;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Container(
        width: 18,
        height: 18,
        alignment: Alignment.center,
        child: Icon(icon, size: 17, color: color),
      ),
      const SizedBox(width: 10),
      Expanded(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              label,
              style: const TextStyle(
                color: AppColors.muted,
                fontSize: 9.5,
                fontWeight: FontWeight.w800,
                letterSpacing: 1,
              ),
            ),
            const SizedBox(height: 3),
            Text(
              value,
              style: const TextStyle(
                fontWeight: FontWeight.w700,
                fontSize: 13.5,
                color: AppColors.text,
                height: 1.3,
              ),
            ),
          ],
        ),
      ),
    ],
  );
}

class _CheckpointStep extends StatelessWidget {
  const _CheckpointStep({required this.order, required this.index});

  final DriverOrder order;
  final int index;

  @override
  Widget build(BuildContext context) {
    final stage = driverCheckpointStages[index];
    final recorded = order.hasCheckpoint(stage.$1);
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
                    'CP ${index + 1}',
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

class _ProofRequirementCard extends StatelessWidget {
  const _ProofRequirementCard({
    required this.label,
    required this.icon,
    required this.uploaded,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final bool uploaded;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Material(
    color: AppColors.white,
    borderRadius: BorderRadius.circular(AppRadius.md),
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.md),
      child: Container(
        constraints: const BoxConstraints(minHeight: 66),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadius.md),
          border: Border.all(
            color: uploaded ? AppColors.greenBorder : AppColors.border,
          ),
        ),
        child: Row(
          children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(
                color: uploaded ? AppColors.greenSoft : AppColors.ice,
                borderRadius: BorderRadius.circular(AppRadius.sm),
              ),
              child: Icon(
                uploaded ? Icons.check_rounded : icon,
                color: uploaded ? AppColors.greenDark : AppColors.primary,
                size: 20,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    uploaded ? 'Sudah diunggah' : 'Belum diunggah',
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      color: uploaded ? AppColors.greenDark : AppColors.muted,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Icon(
              uploaded ? Icons.verified_rounded : Icons.add_a_photo_outlined,
              color: uploaded ? AppColors.green : AppColors.primary,
            ),
          ],
        ),
      ),
    ),
  );
}

class _DetailRow extends StatelessWidget {
  const _DetailRow(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 12),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          flex: 4,
          child: Text(
            label,
            style: const TextStyle(color: AppColors.muted, fontSize: 12),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          flex: 6,
          child: Text(
            value,
            textAlign: TextAlign.right,
            style: const TextStyle(
              fontSize: 12.5,
              fontWeight: FontWeight.w700,
              color: AppColors.navy,
            ),
          ),
        ),
      ],
    ),
  );
}
