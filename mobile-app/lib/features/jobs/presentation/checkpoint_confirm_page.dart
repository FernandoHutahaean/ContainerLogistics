import 'dart:io';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';

import '../../../app_theme.dart';
import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../core/utils/photo_watermark.dart';
import '../../../shared/widgets/pjl_widgets.dart';
import '../../tracking/data/live_tracking_service.dart';
import '../data/job.dart';
import '../data/job_repository.dart';

class CheckpointConfirmPage extends StatefulWidget {
  const CheckpointConfirmPage({
    super.key,
    required this.order,
    required this.checkpointCode,
    required this.checkpointLabel,
    required this.repository,
    required this.session,
    required this.tracking,
  });

  final DriverOrder order;
  final String checkpointCode;
  final String checkpointLabel;
  final JobRepository repository;
  final SessionController session;
  final LiveTrackingService tracking;

  @override
  State<CheckpointConfirmPage> createState() => _CheckpointConfirmPageState();
}

class _CheckpointConfirmPageState extends State<CheckpointConfirmPage> {
  final _notes = TextEditingController();
  final _picker = ImagePicker();

  Position? _position;
  String? _gpsError;
  bool _loadingGps = true;
  bool _mockDetected = false;
  bool _processingPhoto = false;
  bool _submitting = false;
  String? _watermarkedPhotoPath;

  @override
  void initState() {
    super.initState();
    _lockGps();
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _lockGps() async {
    setState(() {
      _loadingGps = true;
      _gpsError = null;
      _mockDetected = false;
    });
    try {
      final pos = await LiveTrackingService.currentPosition();
      if (!mounted) return;
      setState(() {
        _position = pos;
        _mockDetected = pos.isMocked;
        _loadingGps = false;
      });
    } on LocationAccessFailure catch (e) {
      if (!mounted) return;
      setState(() {
        _gpsError = e.message;
        _loadingGps = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _gpsError = 'Koordinat GPS belum dapat dibaca. Pastikan GPS aktif.';
        _loadingGps = false;
      });
    }
  }

  Future<void> _capturePhoto(ImageSource source) async {
    if (_position == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Tunggu hingga lokasi GPS terkunci sebelum mengambil foto.'),
        ),
      );
      return;
    }
    if (_mockDetected) {
      _showMockBlockedDialog();
      return;
    }
    try {
      final picked = await _picker.pickImage(
        source: source,
        maxWidth: 1600,
        imageQuality: 85,
      );
      if (picked == null || !mounted) return;
      setState(() => _processingPhoto = true);
      final watermarked = await applyCheckpointWatermark(
        sourcePath: picked.path,
        doNumber: widget.order.number,
        checkpointLabel: widget.checkpointLabel,
        latitude: _position!.latitude,
        longitude: _position!.longitude,
      );
      if (!mounted) return;
      setState(() {
        _watermarkedPhotoPath = watermarked;
        _processingPhoto = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _processingPhoto = false);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Kamera belum dapat diakses.')),
      );
    }
  }

  Future<void> _showMockBlockedDialog() => showDialog<void>(
    context: context,
    builder: (_) => AlertDialog(
      icon: const CircleAvatar(
        radius: 28,
        backgroundColor: AppColors.redSoft,
        child: Icon(Icons.gpp_bad_rounded, color: AppColors.red, size: 30),
      ),
      title: const Text(
        'Fake GPS Terdeteksi',
        textAlign: TextAlign.center,
      ),
      content: const Text(
        'Perangkat terdeteksi menggunakan Mock Location / Fake GPS. Nonaktifkan aplikasi lokasi palsu terlebih dahulu sebelum mengonfirmasi checkpoint.',
        textAlign: TextAlign.center,
      ),
      actions: [
        FilledButton(
          onPressed: () => Navigator.pop(context),
          style: FilledButton.styleFrom(backgroundColor: AppColors.red),
          child: const Text('Mengerti'),
        ),
      ],
    ),
  );

  Future<void> _submit() async {
    if (_submitting) return;
    if (_position == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Lokasi GPS belum terkunci.')),
      );
      return;
    }
    if (_mockDetected || _position!.isMocked) {
      await _showMockBlockedDialog();
      return;
    }

    setState(() => _submitting = true);
    try {
      final ownerId = widget.session.account?.id;
      final updated = await widget.repository.checkInCheckpoint(
        widget.order.id,
        widget.checkpointCode,
        _position!,
        ownerId: ownerId,
        currentOrder: widget.order,
        photoPath: _watermarkedPhotoPath,
        notes: _notes.text,
      );
      if (ownerId != null) {
        await widget.tracking.refreshQueueCount(ownerId);
      }
      if (!mounted) return;
      Navigator.pop(context, updated);
    } on ApiFailure catch (failure) {
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(failure.message)));
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final nowWib = DateTime.now().toUtc().add(const Duration(hours: 7));
    final wibLabel = DateFormat('dd MMM yyyy • HH:mm WIB', 'id_ID').format(nowWib);

    return Scaffold(
      appBar: AppBar(title: const Text('Konfirmasi Checkpoint')),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 28),
          children: [
            // Info DO & Tahap
            AppCard(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 5,
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.ice,
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Text(
                          widget.order.number,
                          style: const TextStyle(
                            color: AppColors.primary,
                            fontWeight: FontWeight.w800,
                            fontSize: 12,
                          ),
                        ),
                      ),
                      const Spacer(),
                      Text(
                        widget.order.plateNumber,
                        style: const TextStyle(
                          color: AppColors.muted,
                          fontSize: 12.5,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Text(
                    widget.checkpointLabel,
                    style: const TextStyle(
                      color: AppColors.text,
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '${widget.order.origin} → ${widget.order.destination}',
                    style: const TextStyle(
                      color: AppColors.muted,
                      fontSize: 12.5,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // Status GPS & Anti Fake GPS
            if (_loadingGps)
              AppCard(
                padding: const EdgeInsets.all(16),
                child: Row(
                  children: const [
                    SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(strokeWidth: 2.2),
                    ),
                    SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        'Mengunci lokasi GPS terkini...',
                        style: TextStyle(
                          color: AppColors.text,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
              )
            else if (_mockDetected)
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: AppColors.redSoft,
                  borderRadius: BorderRadius.circular(AppRadius.lg),
                  border: Border.all(color: AppColors.redBorder),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: const [
                        Icon(Icons.gpp_bad_rounded, color: AppColors.red),
                        SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            'Fake GPS / Mock Location Terdeteksi',
                            style: TextStyle(
                              color: AppColors.redDark,
                              fontWeight: FontWeight.w800,
                              fontSize: 14,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    const Text(
                      'Konfirmasi diblokir demi keamanan operasional. Matikan Fake GPS lalu muat ulang lokasi.',
                      style: TextStyle(
                        color: AppColors.redDark,
                        fontSize: 12.5,
                        height: 1.4,
                      ),
                    ),
                    const SizedBox(height: 10),
                    OutlinedButton.icon(
                      onPressed: _lockGps,
                      icon: const Icon(Icons.refresh_rounded, size: 18),
                      label: const Text('Cek Ulang GPS'),
                    ),
                  ],
                ),
              )
            else if (_gpsError != null)
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: AppColors.amberSoft,
                  borderRadius: BorderRadius.circular(AppRadius.lg),
                  border: Border.all(color: AppColors.amberBorder),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _gpsError!,
                      style: const TextStyle(
                        color: AppColors.amberDark,
                        fontWeight: FontWeight.w600,
                        fontSize: 13,
                      ),
                    ),
                    const SizedBox(height: 10),
                    OutlinedButton.icon(
                      onPressed: _lockGps,
                      icon: const Icon(Icons.my_location_rounded, size: 18),
                      label: const Text('Kunci Ulang GPS'),
                    ),
                  ],
                ),
              )
            else if (_position != null)
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: AppColors.greenSoft,
                  borderRadius: BorderRadius.circular(AppRadius.lg),
                  border: Border.all(color: AppColors.greenBorder),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Container(
                          width: 10,
                          height: 10,
                          decoration: const BoxDecoration(
                            color: AppColors.green,
                            shape: BoxShape.circle,
                          ),
                        ),
                        const SizedBox(width: 8),
                        const Expanded(
                          child: Text(
                            'Lokasi Terkini Terkunci • Terlacak Admin',
                            style: TextStyle(
                              color: AppColors.greenDark,
                              fontWeight: FontWeight.w800,
                              fontSize: 13.5,
                            ),
                          ),
                        ),
                        IconButton(
                          onPressed: _lockGps,
                          tooltip: 'Perbarui GPS',
                          icon: const Icon(
                            Icons.refresh_rounded,
                            size: 19,
                            color: AppColors.greenDark,
                          ),
                          visualDensity: VisualDensity.compact,
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      '${_position!.latitude.toStringAsFixed(6)}, ${_position!.longitude.toStringAsFixed(6)} · Akurasi ±${_position!.accuracy.round()} m',
                      style: const TextStyle(
                        color: AppColors.greenDark,
                        fontSize: 12.5,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      wibLabel,
                      style: const TextStyle(
                        color: AppColors.greenDark,
                        fontSize: 11.5,
                      ),
                    ),
                  ],
                ),
              ),
            const SizedBox(height: 16),

            // Foto Bukti Ber-Watermark
            const Text(
              'Foto Bukti Lapangan (Auto-Watermark)',
              style: TextStyle(
                color: AppColors.text,
                fontWeight: FontWeight.w700,
                fontSize: 14,
              ),
            ),
            const SizedBox(height: 8),
            AppCard(
              padding: const EdgeInsets.all(14),
              child: Column(
                children: [
                  if (_processingPhoto)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 32),
                      child: Column(
                        children: [
                          CircularProgressIndicator(),
                          SizedBox(height: 12),
                          Text(
                            'Menambahkan watermark tanggal, GPS & No. DO...',
                            style: TextStyle(
                              color: AppColors.muted,
                              fontSize: 12.5,
                            ),
                          ),
                        ],
                      ),
                    )
                  else if (_watermarkedPhotoPath != null)
                    Column(
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(14),
                          child: Image.file(
                            File(_watermarkedPhotoPath!),
                            width: double.infinity,
                            height: 220,
                            fit: BoxFit.cover,
                          ),
                        ),
                        const SizedBox(height: 10),
                        Row(
                          children: [
                            const Icon(
                              Icons.verified_rounded,
                              size: 16,
                              color: AppColors.green,
                            ),
                            const SizedBox(width: 6),
                            const Expanded(
                              child: Text(
                                'Watermark WIB, GPS & PJL terpasang',
                                style: TextStyle(
                                  color: AppColors.greenDark,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                            TextButton(
                              onPressed: () =>
                                  _capturePhoto(ImageSource.camera),
                              child: const Text('Ambil Ulang'),
                            ),
                          ],
                        ),
                      ],
                    )
                  else
                    Column(
                      children: [
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.symmetric(vertical: 26),
                          decoration: BoxDecoration(
                            color: AppColors.canvas,
                            borderRadius: BorderRadius.circular(14),
                            border: Border.all(color: AppColors.border),
                          ),
                          child: Column(
                            children: const [
                              Icon(
                                Icons.photo_camera_outlined,
                                size: 36,
                                color: AppColors.primary,
                              ),
                              SizedBox(height: 8),
                              Text(
                                'Ambil foto bukti checkpoint',
                                style: TextStyle(
                                  color: AppColors.text,
                                  fontWeight: FontWeight.w700,
                                  fontSize: 13.5,
                                ),
                              ),
                              SizedBox(height: 4),
                              Text(
                                'Watermark jam WIB, koordinat & No. DO otomatis',
                                style: TextStyle(
                                  color: AppColors.muted,
                                  fontSize: 11.5,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 12),
                        Row(
                          children: [
                            Expanded(
                              child: FilledButton.icon(
                                onPressed: () =>
                                    _capturePhoto(ImageSource.camera),
                                icon: const Icon(
                                  Icons.camera_alt_rounded,
                                  size: 18,
                                ),
                                label: const Text('Kamera'),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: OutlinedButton.icon(
                                onPressed: () =>
                                    _capturePhoto(ImageSource.gallery),
                                icon: const Icon(
                                  Icons.photo_library_outlined,
                                  size: 18,
                                ),
                                label: const Text('Galeri'),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                ],
              ),
            ),
            const SizedBox(height: 16),

            // Catatan opsional
            TextField(
              controller: _notes,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'Catatan lapangan (opsional)',
                hintText: 'Contoh: Antre gate masuk depo 15 menit, segel utuh.',
                alignLabelWithHint: true,
              ),
            ),
            const SizedBox(height: 22),

            FilledButton.icon(
              onPressed: (_submitting || _loadingGps || _mockDetected)
                  ? null
                  : _submit,
              icon: _submitting
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.2,
                        color: AppColors.white,
                      ),
                    )
                  : const Icon(Icons.check_circle_outline_rounded),
              label: Text(
                _submitting
                    ? 'Mengirim bukti & checkpoint...'
                    : 'Kirim Bukti & Konfirmasi',
              ),
              style: FilledButton.styleFrom(
                minimumSize: const Size.fromHeight(54),
                backgroundColor: AppColors.primary,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
