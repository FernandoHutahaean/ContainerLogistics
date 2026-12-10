import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../app_theme.dart';
import '../../../features/jobs/data/job_repository.dart';
import '../../../shared/widgets/pjl_widgets.dart';

class NotificationsPage extends StatefulWidget {
  const NotificationsPage({super.key, required this.repository});

  final JobRepository repository;

  @override
  State<NotificationsPage> createState() => _NotificationsPageState();
}

class _NotificationsPageState extends State<NotificationsPage> {
  late Future<NotificationPage> _future;
  List<Map<String, dynamic>>? _loadedItems;
  int _loadedPage = 1;
  int _lastPage = 1;
  int _requestGeneration = 0;
  bool _loadingMore = false;
  bool _loadMoreFailed = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _future = widget.repository.notifications();
  }

  void _reload() => setState(() {
    _requestGeneration++;
    _future = widget.repository.notifications();
    _loadedItems = null;
    _loadedPage = 1;
    _lastPage = 1;
    _loadingMore = false;
    _loadMoreFailed = false;
  });

  Future<void> _loadNext(NotificationPage firstPage) async {
    if (_loadingMore) return;
    final currentPage = _loadedItems == null
        ? firstPage.currentPage
        : _loadedPage;
    final lastPage = _loadedItems == null ? firstPage.lastPage : _lastPage;
    if (currentPage >= lastPage) return;
    final generation = _requestGeneration;

    setState(() {
      _loadingMore = true;
      _loadMoreFailed = false;
    });
    try {
      final next = await widget.repository.notifications(page: currentPage + 1);
      if (!mounted || generation != _requestGeneration) return;
      setState(() {
        final visibleItems = _loadedItems ?? firstPage.notifications;
        _loadedItems = [...visibleItems, ...next.notifications];
        _loadedPage = next.currentPage;
        _lastPage = next.lastPage;
      });
    } catch (_) {
      if (mounted && generation == _requestGeneration) {
        setState(() => _loadMoreFailed = true);
      }
    } finally {
      if (mounted && generation == _requestGeneration) {
        setState(() => _loadingMore = false);
      }
    }
  }

  Future<void> _readAll(List<Map<String, dynamic>> notifications) async {
    if (!notifications.any((item) => item['read_at'] == null)) return;
    setState(() => _busy = true);
    try {
      await widget.repository.markAllNotificationsRead();
      _reload();
    } on ApiFailure catch (failure) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(failure.message)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _readOne(Map<String, dynamic> item) async {
    if (item['read_at'] != null) return;
    try {
      await widget.repository.markNotificationRead('${item['id']}');
      _reload();
    } on ApiFailure catch (failure) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(failure.message)));
      }
    }
  }

  Future<void> _refresh() async {
    _reload();
    try {
      await _future;
    } catch (_) {
      // Error sudah ditampilkan oleh FutureBuilder.
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Notifikasi'),
      actions: [
        IconButton(
          onPressed: _reload,
          tooltip: 'Muat ulang',
          icon: const Icon(Icons.refresh_rounded),
        ),
        const SizedBox(width: 4),
      ],
    ),
    body: FutureBuilder<NotificationPage>(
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
                : 'Notifikasi belum dapat dimuat.',
            onRetry: _reload,
          );
        }
        final page = snapshot.data!;
        final items = _loadedItems ?? page.notifications;
        final canLoadMore = _loadedItems == null
            ? page.hasMore
            : _loadedPage < _lastPage;
        if (items.isEmpty && !page.hasMore) {
          return const EmptyView(
            title: 'Belum ada notifikasi',
            message: 'Penugasan dan kabar verifikasi akan tampil di sini.',
            icon: Icons.notifications_none_rounded,
          );
        }
        final unread = items.where((item) => item['read_at'] == null).length;
        return Column(
          children: [
            _UnreadStrip(
              unread: unread,
              busy: _busy,
              onReadAll: () => _readAll(items),
            ),
            Expanded(
              child: RefreshIndicator(
                onRefresh: _refresh,
                child: ListView.separated(
                  padding: const EdgeInsets.fromLTRB(18, 4, 18, 24),
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount:
                      items.length +
                      (canLoadMore || _loadingMore || _loadMoreFailed ? 1 : 0),
                  separatorBuilder: (_, __) => const SizedBox(height: 10),
                  itemBuilder: (context, index) {
                    if (index == items.length) {
                      return Center(
                        child: Padding(
                          padding: const EdgeInsets.only(top: 6),
                          child: _loadingMore
                              ? const CircularProgressIndicator()
                              : OutlinedButton.icon(
                                  onPressed: () => _loadNext(page),
                                  icon: Icon(
                                    _loadMoreFailed
                                        ? Icons.refresh_rounded
                                        : Icons.expand_more_rounded,
                                  ),
                                  label: Text(
                                    _loadMoreFailed
                                        ? 'Coba muat lagi'
                                        : 'Muat lebih banyak',
                                  ),
                                ),
                        ),
                      );
                    }
                    final item = items[index];
                    return _NotificationCard(
                      item: item,
                      onTap: () => _readOne(item),
                    );
                  },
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
// Strip jumlah belum dibaca
// ---------------------------------------------------------------------------

class _UnreadStrip extends StatelessWidget {
  const _UnreadStrip({
    required this.unread,
    required this.busy,
    required this.onReadAll,
  });

  final int unread;
  final bool busy;
  final VoidCallback onReadAll;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(18, 2, 12, 8),
    child: Row(
      children: [
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 7),
          decoration: BoxDecoration(
            color: unread > 0 ? AppColors.ice : AppColors.slateSoft,
            borderRadius: BorderRadius.circular(30),
            border: Border.all(
              color: unread > 0 ? AppColors.iceBorder : AppColors.border,
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                unread > 0
                    ? Icons.mark_email_unread_outlined
                    : Icons.done_all_rounded,
                size: 15,
                color: unread > 0 ? AppColors.primary : AppColors.muted,
              ),
              const SizedBox(width: 6),
              Text(
                unread > 0 ? '$unread belum dibaca' : 'Semua sudah dibaca',
                style: TextStyle(
                  color: unread > 0 ? AppColors.primary : AppColors.muted,
                  fontSize: 11.5,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
        ),
        const Spacer(),
        Flexible(
          child: TextButton.icon(
            onPressed: busy || unread == 0 ? null : onReadAll,
            icon: busy
                ? const SizedBox(
                    width: 15,
                    height: 15,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Icon(Icons.done_all_rounded, size: 18),
            label: const Text(
              'Tandai dibaca',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ),
      ],
    ),
  );
}

// ---------------------------------------------------------------------------
// Kartu notifikasi
// ---------------------------------------------------------------------------

class _NotificationCard extends StatelessWidget {
  const _NotificationCard({required this.item, required this.onTap});

  final Map<String, dynamic> item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final read = item['read_at'] != null;
    final type = '${item['type'] ?? ''}';

    final icon = switch (type) {
      'do_assigned' => Icons.assignment_add,
      'photo_verified' => Icons.verified_outlined,
      'photo_rejected' => Icons.image_not_supported_outlined,
      'unit_locked' => Icons.lock_outline_rounded,
      'sim_expiring' => Icons.badge_outlined,
      'account_approved' => Icons.check_circle_outline,
      _ => Icons.notifications_none_rounded,
    };
    final typeLabel = switch (type) {
      'do_assigned' => 'Penugasan Baru',
      'photo_verified' => 'Foto Terverifikasi',
      'photo_rejected' => 'Foto Ditolak',
      'unit_locked' => 'Unit Terkunci',
      'sim_expiring' => 'SIM Segera Habis',
      'account_approved' => 'Akun Disetujui',
      _ => 'Informasi',
    };
    final (color, soft) = switch (type) {
      'photo_rejected' || 'unit_locked' => (AppColors.red, AppColors.redSoft),
      'photo_verified' ||
      'account_approved' => (AppColors.green, AppColors.greenSoft),
      'sim_expiring' => (AppColors.amber, AppColors.amberSoft),
      _ => (AppColors.primary, AppColors.ice),
    };

    final radius = BorderRadius.circular(AppRadius.lg);
    return Container(
      decoration: BoxDecoration(
        color: read ? AppColors.white : AppColors.ice,
        borderRadius: radius,
        border: Border.all(
          color: read ? AppColors.border : AppColors.iceBorder,
        ),
        boxShadow: AppShadows.soft,
      ),
      child: Material(
        color: Colors.transparent,
        borderRadius: radius,
        child: InkWell(
          onTap: onTap,
          borderRadius: radius,
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: soft,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Icon(icon, color: color, size: 22),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              typeLabel.toUpperCase(),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                color: color,
                                fontSize: 9.5,
                                fontWeight: FontWeight.w800,
                                letterSpacing: .8,
                              ),
                            ),
                          ),
                          if (!read) ...[
                            const SizedBox(width: 8),
                            Container(
                              width: 8,
                              height: 8,
                              decoration: const BoxDecoration(
                                color: AppColors.primary,
                                shape: BoxShape.circle,
                              ),
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 5),
                      Text(
                        '${item['title'] ?? 'Notifikasi'}',
                        style: TextStyle(
                          color: AppColors.navy,
                          fontWeight: read ? FontWeight.w700 : FontWeight.w800,
                          fontSize: 13.5,
                          height: 1.3,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '${item['body'] ?? ''}',
                        style: const TextStyle(
                          color: AppColors.muted,
                          fontSize: 12,
                          height: 1.4,
                        ),
                      ),
                      const SizedBox(height: 9),
                      Row(
                        children: [
                          const Icon(
                            Icons.schedule_rounded,
                            size: 12,
                            color: AppColors.muted,
                          ),
                          const SizedBox(width: 4),
                          Flexible(
                            child: Text(
                              formatDateTime('${item['created_at'] ?? ''}'),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                color: AppColors.muted,
                                fontSize: 10.5,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
