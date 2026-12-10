import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../app_theme.dart';
import '../../../features/tracking/data/live_tracking_service.dart';
import '../../../shared/widgets/pjl_widgets.dart';
import '../data/job.dart';
import '../data/job_repository.dart';
import 'job_detail_page.dart';
import 'order_card.dart';

class JobListPage extends StatefulWidget {
  const JobListPage({
    super.key,
    required this.repository,
    required this.session,
    required this.tracking,
    required this.scope,
    this.onOpenFleet,
  });

  final JobRepository repository;
  final SessionController session;
  final LiveTrackingService tracking;
  final String scope;
  final VoidCallback? onOpenFleet;

  @override
  State<JobListPage> createState() => _JobListPageState();
}

class _JobListPageState extends State<JobListPage> {
  late Future<OrderPage> _future;
  String _filter = 'all';
  final _search = TextEditingController();
  List<DriverOrder>? _loadedOrders;
  int _loadedPage = 1;
  int _lastPage = 1;
  int _queryGeneration = 0;
  bool _loadingMore = false;
  bool _loadMoreFailed = false;

  bool get _history => widget.scope == 'history';

  @override
  void initState() {
    super.initState();
    _future = _fetch();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<OrderPage> _fetch({int page = 1}) {
    final owner = widget.session.account?.id ?? 0;
    final status = _history
        ? 'selesai'
        : switch (_filter) {
            'ready' => 'siap_berangkat',
            'transit' => 'dalam_perjalanan',
            _ => null,
          };
    return widget.repository.list(
      owner,
      scope: widget.scope,
      status: status,
      search: _search.text,
      page: page,
    );
  }

  void _reload() => setState(() {
    _queryGeneration++;
    _future = _fetch();
    _loadedOrders = null;
    _loadedPage = 1;
    _lastPage = 1;
    _loadingMore = false;
    _loadMoreFailed = false;
  });

  void _selectFilter(String filter) => setState(() {
    _queryGeneration++;
    _filter = filter;
    _future = _fetch();
    _loadedOrders = null;
    _loadedPage = 1;
    _lastPage = 1;
    _loadingMore = false;
    _loadMoreFailed = false;
  });

  Future<void> _refresh() async {
    _reload();
    try {
      await _future;
    } catch (_) {
      // Error sudah ditampilkan oleh FutureBuilder.
    }
  }

  Future<void> _loadNext(OrderPage firstPage) async {
    if (_loadingMore) return;
    final currentPage = _loadedOrders == null
        ? firstPage.currentPage
        : _loadedPage;
    final lastPage = _loadedOrders == null ? firstPage.lastPage : _lastPage;
    if (currentPage >= lastPage) return;
    final generation = _queryGeneration;

    setState(() {
      _loadingMore = true;
      _loadMoreFailed = false;
    });
    try {
      final next = await _fetch(page: currentPage + 1);
      if (!mounted || generation != _queryGeneration) return;
      setState(() {
        final visibleOrders = _loadedOrders ?? firstPage.orders;
        _loadedOrders = [...visibleOrders, ...next.orders];
        _loadedPage = next.currentPage;
        _lastPage = next.lastPage;
      });
    } catch (_) {
      if (mounted && generation == _queryGeneration) {
        setState(() => _loadMoreFailed = true);
      }
    } finally {
      if (mounted && generation == _queryGeneration) {
        setState(() => _loadingMore = false);
      }
    }
  }

  Future<void> _open(DriverOrder order) async {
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

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(_history ? 'Riwayat Pengiriman' : 'Penugasan')),
    body: Column(
      children: [
        if (!_history)
          SizedBox(
            height: 56,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(18, 4, 18, 8),
              scrollDirection: Axis.horizontal,
              children: [
                _FilterChip(
                  label: 'Semua',
                  icon: Icons.apps_rounded,
                  selected: _filter == 'all',
                  onTap: () => _selectFilter('all'),
                ),
                _FilterChip(
                  label: 'Siap Berangkat',
                  icon: Icons.play_circle_outline_rounded,
                  selected: _filter == 'ready',
                  onTap: () => _selectFilter('ready'),
                ),
                _FilterChip(
                  label: 'Dalam Perjalanan',
                  icon: Icons.local_shipping_outlined,
                  selected: _filter == 'transit',
                  onTap: () => _selectFilter('transit'),
                ),
              ],
            ),
          ),
        if (_history)
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 2, 18, 10),
            child: TextField(
              controller: _search,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _reload(),
              decoration: InputDecoration(
                hintText: 'Cari nomor DO atau customer',
                prefixIcon: const Icon(Icons.search),
                suffixIcon: IconButton(
                  onPressed: _reload,
                  tooltip: 'Cari',
                  icon: const Icon(
                    Icons.arrow_forward_rounded,
                    color: AppColors.primary,
                  ),
                ),
              ),
            ),
          ),
        Expanded(
          child: FutureBuilder<OrderPage>(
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
                      : 'Data penugasan belum dapat dimuat.',
                  onRetry: _reload,
                );
              }
              final page = snapshot.data!;
              final orders = _loadedOrders ?? page.orders;
              final canLoadMore = _loadedOrders == null
                  ? page.hasMore
                  : _loadedPage < _lastPage;
              if (orders.isEmpty) {
                return EmptyView(
                  title: _history
                      ? 'Riwayat masih kosong'
                      : 'Belum ada penugasan',
                  message: _history
                      ? 'Pengiriman yang sudah selesai akan tercatat di sini.'
                      : 'Penugasan DO baru akan ditampilkan di sini.',
                  icon: _history
                      ? Icons.history_rounded
                      : Icons.assignment_outlined,
                );
              }
              return Column(
                children: [
                  if (page.offline)
                    const Padding(
                      padding: EdgeInsets.fromLTRB(18, 2, 18, 0),
                      child: InfoBanner(
                        message: 'Menampilkan data tersimpan saat offline.',
                        tone: BannerTone.warning,
                        icon: Icons.cloud_off_rounded,
                      ),
                    ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 0, 20, 6),
                    child: Row(
                      children: [
                        Icon(
                          _history
                              ? Icons.task_alt_rounded
                              : Icons.assignment_outlined,
                          size: 15,
                          color: AppColors.muted,
                        ),
                        const SizedBox(width: 6),
                        Text(
                          '${orders.length} ${_history ? 'pengiriman' : 'penugasan'}'
                          '${canLoadMore ? '+' : ''}',
                          style: const TextStyle(
                            color: AppColors.muted,
                            fontSize: 12,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Expanded(
                    child: RefreshIndicator(
                      onRefresh: _refresh,
                      child: ListView.separated(
                        padding: const EdgeInsets.fromLTRB(18, 4, 18, 24),
                        physics: const AlwaysScrollableScrollPhysics(),
                        itemCount:
                            orders.length +
                            (canLoadMore || _loadingMore || _loadMoreFailed
                                ? 1
                                : 0),
                        separatorBuilder: (_, __) => const SizedBox(height: 12),
                        itemBuilder: (context, index) {
                          if (index == orders.length) {
                            return Center(
                              child: Padding(
                                padding: const EdgeInsets.only(top: 4),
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
                          final order = orders[index];
                          return OrderCard(
                            order: order,
                            onTap: () => _open(order),
                          );
                        },
                      ),
                    ),
                  ),
                ],
              );
            },
          ),
        ),
      ],
    ),
  );
}

class _FilterChip extends StatelessWidget {
  const _FilterChip({
    required this.label,
    required this.icon,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(right: 8),
    child: ChoiceChip(
      avatar: Icon(
        icon,
        size: 16,
        color: selected ? AppColors.white : AppColors.muted,
      ),
      label: Text(label),
      selected: selected,
      onSelected: (_) => onTap(),
      showCheckmark: false,
      backgroundColor: AppColors.white,
      selectedColor: AppColors.primary,
      side: BorderSide(
        color: selected ? AppColors.primary : AppColors.border,
      ),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(30)),
      labelStyle: TextStyle(
        color: selected ? AppColors.white : AppColors.muted,
        fontSize: 12.5,
        fontWeight: FontWeight.w700,
      ),
    ),
  );
}