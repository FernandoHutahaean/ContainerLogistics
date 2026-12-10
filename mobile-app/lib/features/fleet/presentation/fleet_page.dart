import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../../app_theme.dart';
import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../features/jobs/data/job.dart';
import '../../../features/jobs/data/job_repository.dart';
import '../../../features/jobs/presentation/job_detail_page.dart';
import '../../../features/jobs/presentation/order_card.dart';
import '../../../features/tracking/data/live_tracking_service.dart';
import '../../../shared/widgets/pjl_widgets.dart';

class FleetPage extends StatefulWidget {
  const FleetPage({
    super.key,
    required this.repository,
    this.session,
    this.tracking,
  });

  final JobRepository repository;
  final SessionController? session;
  final LiveTrackingService? tracking;

  @override
  State<FleetPage> createState() => _FleetPageState();
}

class _FleetPageState extends State<FleetPage> {
  late Future<_FleetViewData> _future;
  final _historySearch = TextEditingController();

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _historySearch.dispose();
    super.dispose();
  }

  Future<_FleetViewData> _load() async {
    final unitFuture = widget.repository.unitStatus();
    final ownerId = widget.session?.account?.id;
    OrderPage? historyPage;
    if (ownerId != null) {
      try {
        historyPage = await widget.repository.list(
          ownerId,
          scope: 'history',
          search: _historySearch.text,
        );
      } catch (_) {}
    }
    final unitData = await unitFuture;
    return _FleetViewData(
      unitData: unitData,
      history: historyPage?.orders ?? const [],
    );
  }

  void _reload() => setState(() => _future = _load());

  Future<void> _refresh() async {
    _reload();
    try {
      await _future;
    } catch (_) {}
  }

  Future<void> _openReportIssueModal() async {
    final created = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      builder: (_) => _ReportIssueSheet(repository: widget.repository),
    );
    if (created == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Laporan kendala berhasil dikirim ke Mekanik Bengkel.'),
        ),
      );
      _reload();
    }
  }

  Future<void> _openOrder(DriverOrder order) async {
    if (widget.session == null || widget.tracking == null) return;
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => JobDetailPage(
          orderId: order.id,
          repository: widget.repository,
          session: widget.session!,
          tracking: widget.tracking!,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: AppColors.canvas,
    appBar: AppBar(
      title: const Text('Armada & Riwayat'),
      actions: [
        IconButton(
          onPressed: _reload,
          tooltip: 'Muat ulang',
          icon: const Icon(Icons.refresh_rounded),
        ),
      ],
    ),
    body: FutureBuilder<_FleetViewData>(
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
                : 'Status armada belum dapat dimuat.',
            onRetry: _reload,
          );
        }
        final data = snapshot.data!.unitData;
        final history = snapshot.data!.history;
        final unit = data['unit'] is Map
            ? Map<String, dynamic>.from(data['unit'] as Map)
            : null;
        final activeService = data['servis_aktif'] is Map
            ? Map<String, dynamic>.from(data['servis_aktif'] as Map)
            : null;
        final serviceHistory = (data['riwayat_servis'] as List? ?? const [])
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList();
        final issueReports = (data['issue_reports'] as List? ?? const [])
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList();

        final status = '${unit?['status'] ?? 'tersedia'}';
        final locked = status == 'terkunci_servis';
        final oliPct = int.tryParse('${unit?['oli_pct'] ?? 86}') ?? 86;
        final banPct = int.tryParse('${unit?['ban_pct'] ?? 78}') ?? 78;
        final remPct = int.tryParse('${unit?['rem_pct'] ?? 92}') ?? 92;

        return RefreshIndicator(
          onRefresh: _refresh,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(20, 6, 20, 110),
            children: [
              if (locked)
                Container(
                  margin: const EdgeInsets.only(bottom: 14),
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: AppColors.redSoft,
                    borderRadius: BorderRadius.circular(AppRadius.lg),
                    border: Border.all(color: AppColors.redBorder),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Icon(Icons.lock_rounded, color: AppColors.red),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Text(
                              'Auto-Lock Bengkel Aktif',
                              style: TextStyle(
                                color: AppColors.redDark,
                                fontWeight: FontWeight.w800,
                                fontSize: 13.5,
                              ),
                            ),
                            const SizedBox(height: 3),
                            Text(
                              '${activeService?['keluhan_kerusakan'] ?? 'Unit sedang dalam perawatan mekanik dan dikunci dari penugasan DO.'}',
                              style: const TextStyle(
                                color: AppColors.redDark,
                                fontSize: 12,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),

              if (unit != null) ...[
                AppCard(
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
                                  '${unit['nomor_polisi'] ?? '-'}',
                                  style: const TextStyle(
                                    color: AppColors.text,
                                    fontSize: 20,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  '${unit['merk'] ?? 'Hino 500'} ${unit['tahun'] ?? ''} · ${unit['kode_unit'] ?? ''}',
                                  style: const TextStyle(
                                    color: AppColors.muted,
                                    fontSize: 12.5,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          StatusPill(
                            status,
                            label: locked ? 'Auto-Lock Bengkel' : 'Siap Jalan',
                          ),
                        ],
                      ),
                      const SizedBox(height: 14),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(14),
                        child: SizedBox(
                          height: 120,
                          width: double.infinity,
                          child: Image.asset(
                            'assets/images/hero_trucks.jpg',
                            fit: BoxFit.cover,
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),
                      const Text(
                        'Kesehatan Komponen Unit',
                        style: TextStyle(
                          color: AppColors.text,
                          fontSize: 13.5,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 10),
                      _SegmentedHealthRow(label: 'Oli Mesin', percent: oliPct),
                      const SizedBox(height: 10),
                      _SegmentedHealthRow(label: 'Kondisi Ban', percent: banPct),
                      const SizedBox(height: 10),
                      _SegmentedHealthRow(label: 'Sistem Rem', percent: remPct),
                      const SizedBox(height: 16),
                      FilledButton.icon(
                        onPressed: _openReportIssueModal,
                        icon: const Icon(Icons.build_circle_outlined, size: 19),
                        label: const Text('Lapor Kendala ke Mekanik'),
                        style: FilledButton.styleFrom(
                          minimumSize: const Size.fromHeight(48),
                          backgroundColor: AppColors.primary,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 18),
              ],

              // Tiket Laporan Kendala Terbaru
              if (issueReports.isNotEmpty) ...[
                const Text(
                  'Laporan Kendala Terbaru',
                  style: TextStyle(
                    color: AppColors.text,
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 8),
                for (final issue in issueReports.take(3)) ...[
                  AppCard(
                    padding: const EdgeInsets.all(14),
                    child: Row(
                      children: [
                        Container(
                          width: 38,
                          height: 38,
                          decoration: BoxDecoration(
                            color: issue['status'] == 'resolved'
                                ? AppColors.greenSoft
                                : AppColors.amberSoft,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Icon(
                            Icons.handyman_outlined,
                            color: issue['status'] == 'resolved'
                                ? AppColors.green
                                : AppColors.amberDark,
                            size: 20,
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                '${issue['category'] ?? 'Kendala'} · ${issue['severity'] ?? ''}',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w800,
                                  fontSize: 13,
                                  color: AppColors.text,
                                ),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '${issue['description'] ?? '-'}',
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: AppColors.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 8),
                        StatusPill(
                          issue['status'] == 'resolved'
                              ? 'selesai'
                              : 'dalam_perjalanan',
                          label: issue['status'] == 'resolved'
                              ? 'Selesai'
                              : 'Diproses',
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 8),
                ],
                const SizedBox(height: 12),
              ],

              // Riwayat Selesai dengan Pencarian
              const Text(
                'Riwayat Pengiriman Selesai',
                style: TextStyle(
                  color: AppColors.text,
                  fontSize: 15,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: _historySearch,
                textInputAction: TextInputAction.search,
                onSubmitted: (_) => _reload(),
                decoration: InputDecoration(
                  hintText: 'Cari nomor DO atau customer...',
                  prefixIcon: const Icon(Icons.search_rounded),
                  suffixIcon: IconButton(
                    onPressed: _reload,
                    icon: const Icon(
                      Icons.arrow_forward_rounded,
                      color: AppColors.primary,
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 12),
              if (history.isEmpty)
                const AppCard(
                  padding: EdgeInsets.all(18),
                  child: Text(
                    'Belum ada riwayat pengiriman selesai yang cocok.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: AppColors.muted, fontSize: 12.5),
                  ),
                )
              else
                for (final order in history) ...[
                  OrderCard(order: order, onTap: () => _openOrder(order)),
                  const SizedBox(height: 10),
                ],

              if (serviceHistory.isNotEmpty) ...[
                const SizedBox(height: 14),
                const Text(
                  'Riwayat Servis Bengkel',
                  style: TextStyle(
                    color: AppColors.text,
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 8),
                for (final srv in serviceHistory.take(4)) ...[
                  AppCard(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                '${srv['kode_servis'] ?? 'Servis'}',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w800,
                                  color: AppColors.text,
                                  fontSize: 13.5,
                                ),
                              ),
                            ),
                            StatusPill(
                              srv['status'] == 'selesai'
                                  ? 'selesai'
                                  : 'terkunci_servis',
                              label: srv['status'] == 'selesai'
                                  ? 'Selesai'
                                  : 'Sedang Servis',
                            ),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text(
                          '${srv['keluhan_kerusakan'] ?? '-'}',
                          style: const TextStyle(
                            color: AppColors.muted,
                            fontSize: 12,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 8),
                ],
              ],
            ],
          ),
        );
      },
    ),
  );
}

class _FleetViewData {
  const _FleetViewData({required this.unitData, required this.history});

  final Map<String, dynamic> unitData;
  final List<DriverOrder> history;
}

class _SegmentedHealthRow extends StatelessWidget {
  const _SegmentedHealthRow({required this.label, required this.percent});

  final String label;
  final int percent;

  @override
  Widget build(BuildContext context) {
    final filledSegments = ((percent.clamp(0, 100) / 100) * 10).round();
    final barColor = percent >= 70
        ? AppColors.primary
        : percent >= 45
        ? AppColors.amber
        : AppColors.red;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              label,
              style: const TextStyle(
                color: AppColors.muted,
                fontSize: 12,
                fontWeight: FontWeight.w600,
              ),
            ),
            Text(
              '$percent%',
              style: const TextStyle(
                color: AppColors.text,
                fontSize: 12,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
        const SizedBox(height: 5),
        Row(
          children: List.generate(10, (index) {
            return Expanded(
              child: Container(
                height: 7,
                margin: EdgeInsets.only(right: index < 9 ? 3 : 0),
                decoration: BoxDecoration(
                  color: index < filledSegments ? barColor : AppColors.slateSoft,
                  borderRadius: BorderRadius.circular(3),
                ),
              ),
            );
          }),
        ),
      ],
    );
  }
}

class _ReportIssueSheet extends StatefulWidget {
  const _ReportIssueSheet({required this.repository});

  final JobRepository repository;

  @override
  State<_ReportIssueSheet> createState() => _ReportIssueSheetState();
}

class _ReportIssueSheetState extends State<_ReportIssueSheet> {
  final _desc = TextEditingController();
  final _picker = ImagePicker();
  String _category = 'Rem';
  String _severity = 'sedang';
  String? _photoPath;
  bool _submitting = false;

  static const _categories = ['Mesin', 'Rem', 'Ban', 'Kelistrikan', 'Chasis', 'Lainnya'];
  static const _severities = ['rendah', 'sedang', 'tinggi', 'kritis'];

  @override
  void dispose() {
    _desc.dispose();
    super.dispose();
  }

  Future<void> _pickPhoto() async {
    final file = await _picker.pickImage(
      source: ImageSource.camera,
      maxWidth: 1400,
      imageQuality: 80,
    );
    if (file != null && mounted) {
      setState(() => _photoPath = file.path);
    }
  }

  Future<void> _submit() async {
    if (_desc.text.trim().length < 5) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Jelaskan keluhan kerusakan minimal 5 karakter.')),
      );
      return;
    }
    setState(() => _submitting = true);
    try {
      await widget.repository.reportUnitIssue(
        category: _category,
        severity: _severity,
        description: _desc.text,
        photoPath: _photoPath,
      );
      if (mounted) Navigator.pop(context, true);
    } on ApiFailure catch (failure) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(failure.message)));
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final inset = MediaQuery.viewInsetsOf(context).bottom;
    return SafeArea(
      top: false,
      child: SingleChildScrollView(
        padding: EdgeInsets.fromLTRB(22, 12, 22, 24 + inset),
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
                  borderRadius: BorderRadius.circular(10),
                ),
              ),
            ),
            const SizedBox(height: 18),
            const Text(
              'Lapor Kendala ke Mekanik',
              style: TextStyle(
                color: AppColors.text,
                fontSize: 19,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 4),
            const Text(
              'Laporan langsung masuk ke Portal Bengkel Mekanik secara real-time.',
              style: TextStyle(color: AppColors.muted, fontSize: 12.5),
            ),
            const SizedBox(height: 14),
            const Text(
              'Kategori Kerusakan',
              style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 6,
              children: _categories
                  .map(
                    (c) => ChoiceChip(
                      label: Text(c),
                      selected: _category == c,
                      onSelected: (_) => setState(() => _category = c),
                      labelStyle: TextStyle(
                        color: _category == c ? AppColors.white : AppColors.text,
                        fontWeight: FontWeight.w700,
                        fontSize: 12,
                      ),
                    ),
                  )
                  .toList(),
            ),
            const SizedBox(height: 12),
            const Text(
              'Tingkat Urgensi',
              style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              children: _severities
                  .map(
                    (s) => ChoiceChip(
                      label: Text(s.toUpperCase()),
                      selected: _severity == s,
                      onSelected: (_) => setState(() => _severity = s),
                      selectedColor: s == 'kritis' || s == 'tinggi'
                          ? AppColors.red
                          : AppColors.primary,
                      labelStyle: TextStyle(
                        color: _severity == s ? AppColors.white : AppColors.text,
                        fontWeight: FontWeight.w700,
                        fontSize: 11.5,
                      ),
                    ),
                  )
                  .toList(),
            ),
            const SizedBox(height: 14),
            TextField(
              controller: _desc,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'Detail keluhan',
                hintText: 'Contoh: Kampas rem belakang kanan bunyi berdecit saat turunan.',
                alignLabelWithHint: true,
              ),
            ),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: _pickPhoto,
              icon: Icon(
                _photoPath != null
                    ? Icons.check_circle_rounded
                    : Icons.photo_camera_outlined,
                color: _photoPath != null ? AppColors.green : AppColors.primary,
              ),
              label: Text(
                _photoPath != null
                    ? 'Foto kendala terlampir (ganti)'
                    : 'Lampirkan foto kendala (opsional)',
              ),
              style: OutlinedButton.styleFrom(
                minimumSize: const Size.fromHeight(46),
              ),
            ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: _submitting ? null : _submit,
              style: FilledButton.styleFrom(
                minimumSize: const Size.fromHeight(52),
              ),
              child: Text(
                _submitting ? 'Mengirim laporan...' : 'Kirim ke Bengkel Mekanik',
              ),
            ),
          ],
        ),
      ),
    );
  }
}
