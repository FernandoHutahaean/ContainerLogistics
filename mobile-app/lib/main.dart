import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:provider/provider.dart';

import 'app_theme.dart';
import 'core/api/api_client.dart';
import 'core/auth/session_controller.dart';
import 'core/realtime/reverb_service.dart';
import 'core/sync/outbox_repository.dart';
import 'features/auth/presentation/auth_pages.dart';
import 'features/chat/data/chat_repository.dart';
import 'features/chat/presentation/chat_page.dart';
import 'features/fleet/presentation/fleet_page.dart';
import 'features/home/presentation/home_page.dart';
import 'features/jobs/data/job_repository.dart';
import 'features/jobs/presentation/job_list_page.dart';
import 'features/notifications/presentation/notifications_page.dart';
import 'features/profile/presentation/profile_page.dart';
import 'features/tracking/data/live_tracking_service.dart';
import 'shared/widgets/pjl_widgets.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('id_ID');
  runApp(const DriverOperationsApp());
}

class DriverOperationsApp extends StatefulWidget {
  const DriverOperationsApp({super.key});

  @override
  State<DriverOperationsApp> createState() => _DriverOperationsAppState();
}

class _DriverOperationsAppState extends State<DriverOperationsApp> {
  late final _api = ApiClient();
  late final _outbox = OutboxRepository();
  late final _jobs = JobRepository(_api, _outbox);
  late final _chat = ChatRepository(_api, _outbox);
  late final _tracking = LiveTrackingService(_jobs);
  late final _reverb = ReverbService(_api);
  late final _session = SessionController(_api);
  StreamSubscription<List<ConnectivityResult>>? _connectivitySubscription;
  bool _resumeChecked = false;

  @override
  void initState() {
    super.initState();
    _session.addListener(_sessionChanged);
    unawaited(_session.bootstrap());
    unawaited(
      Connectivity()
          .checkConnectivity()
          .then((results) {
            final online = results.any(
              (result) => result != ConnectivityResult.none,
            );
            return _tracking.setNetworkAvailable(online, _session.account?.id);
          })
          .catchError((_) {}),
    );
    _connectivitySubscription = Connectivity().onConnectivityChanged.listen((
      results,
    ) {
      final online = results.any((result) => result != ConnectivityResult.none);
      final ownerId = _session.account?.id;
      final driverId = _session.account?.driverId ?? 0;
      unawaited(
        _tracking.setNetworkAvailable(online, ownerId).catchError((_) {}),
      );
      if (online && _session.signedIn && driverId > 0) {
        unawaited(_reverb.connect(driverId: driverId));
      } else if (!online) {
        unawaited(_reverb.disconnect());
      }
    });
  }

  void _sessionChanged() {
    if (_session.signedIn && !_resumeChecked) {
      _resumeChecked = true;
      final ownerId = _session.account!.id;
      final driverId = _session.account!.driverId;
      unawaited(
        _tracking.manualSync(ownerId).catchError((_) => const SyncReport()),
      );
      unawaited(_tracking.resumeActiveOrder(ownerId));
      if (driverId > 0) {
        unawaited(_reverb.connect(driverId: driverId));
      }
    } else if (!_session.signedIn) {
      _resumeChecked = false;
      unawaited(_tracking.stop());
      unawaited(_reverb.disconnect());
    }
  }

  @override
  void dispose() {
    _session.removeListener(_sessionChanged);
    _connectivitySubscription?.cancel();
    _reverb.dispose();
    _tracking.dispose();
    _session.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ChangeNotifierProvider.value(
    value: _session,
    child: MaterialApp(
      title: 'PJL Supir',
      debugShowCheckedModeBanner: false,
      theme: buildAppTheme(),
      home: Consumer<SessionController>(
        builder: (context, session, _) {
          if (session.loading) return const SplashScreen();
          if (!session.signedIn) return WelcomePage(session: session);
          return DriverShell(
            api: _api,
            jobs: _jobs,
            chat: _chat,
            outbox: _outbox,
            session: session,
            tracking: _tracking,
            reverb: _reverb,
          );
        },
      ),
    ),
  );
}

class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: AppColors.navy,
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const PjlLogo(size: 92, light: true),
          const SizedBox(height: 20),
          const Text(
            'CV Putra Jaya Logistik',
            style: TextStyle(
              color: AppColors.white,
              fontSize: 20,
              fontWeight: FontWeight.w800,
              letterSpacing: -0.3,
            ),
          ),
          const SizedBox(height: 6),
          const Text(
            'CONTAINER TRUCKING & LOGISTICS',
            style: TextStyle(
              color: AppColors.iceBorder,
              letterSpacing: 1.8,
              fontSize: 10,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 28),
          const SizedBox(
            width: 84,
            height: 3.5,
            child: LinearProgressIndicator(
              color: AppColors.white,
              backgroundColor: AppColors.white24,
            ),
          ),
        ],
      ),
    ),
  );
}

class DriverShell extends StatefulWidget {
  const DriverShell({
    super.key,
    required this.api,
    required this.jobs,
    required this.chat,
    required this.outbox,
    required this.session,
    required this.tracking,
    required this.reverb,
  });

  final ApiClient api;
  final JobRepository jobs;
  final ChatRepository chat;
  final OutboxRepository outbox;
  final SessionController session;
  final LiveTrackingService tracking;
  final ReverbService reverb;

  @override
  State<DriverShell> createState() => _DriverShellState();
}

class _DriverShellState extends State<DriverShell> {
  int _selectedIndex = 0;
  int _unreadChat = 0;
  StreamSubscription<ReverbEvent>? _reverbSub;

  @override
  void initState() {
    super.initState();
    _loadUnreadCount();
    _reverbSub = widget.reverb.events.listen((event) {
      if (event.event.contains('chat.message.sent') && _selectedIndex != 2) {
        if (mounted) setState(() => _unreadChat++);
      }
    });
  }

  @override
  void dispose() {
    _reverbSub?.cancel();
    super.dispose();
  }

  Future<void> _loadUnreadCount() async {
    try {
      final thread = await widget.chat.fetchMessages();
      if (mounted) setState(() => _unreadChat = thread.unreadDriver);
    } catch (_) {}
  }

  void _select(int index) {
    setState(() {
      _selectedIndex = index;
      if (index == 2) _unreadChat = 0;
    });
  }

  Future<void> _openNotifications() async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => NotificationsPage(repository: widget.jobs),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    extendBody: true,
    body: Stack(
      children: [
        IndexedStack(
          index: _selectedIndex,
          children: [
            HomePage(
              session: widget.session,
              repository: widget.jobs,
              tracking: widget.tracking,
              reverb: widget.reverb,
              onOpenOrders: () => _select(1),
              onOpenChat: () => _select(2),
              onOpenNotifications: _openNotifications,
              onOpenFleet: () => _select(3),
            ),
            JobListPage(
              repository: widget.jobs,
              session: widget.session,
              tracking: widget.tracking,
              scope: 'active',
              onOpenFleet: () => _select(3),
            ),
            ChatPage(
              chatRepository: widget.chat,
              session: widget.session,
              tracking: widget.tracking,
              reverb: widget.reverb,
              onUnreadChanged: (count) {
                if (mounted) setState(() => _unreadChat = count);
              },
            ),
            FleetPage(
              repository: widget.jobs,
              session: widget.session,
              tracking: widget.tracking,
            ),
            ProfilePage(
              session: widget.session,
              onOpenFleet: () => _select(3),
              onOpenChat: () => _select(2),
              onOpenNotifications: _openNotifications,
            ),
          ],
        ),

        // Floating 5-Icon White Pill Bottom Dock
        Positioned(
          left: 20,
          right: 20,
          bottom: 14,
          child: SafeArea(
            top: false,
            child: Container(
              height: 66,
              padding: const EdgeInsets.symmetric(horizontal: 10),
              decoration: BoxDecoration(
                color: AppColors.white,
                borderRadius: BorderRadius.circular(36),
                border: Border.all(color: AppColors.border),
                boxShadow: AppShadows.dock,
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceAround,
                children: [
                  _DockIcon(
                    icon: Icons.home_rounded,
                    tooltip: 'Beranda',
                    active: _selectedIndex == 0,
                    onTap: () => _select(0),
                  ),
                  _DockIcon(
                    icon: Icons.assignment_rounded,
                    tooltip: 'Penugasan',
                    active: _selectedIndex == 1,
                    onTap: () => _select(1),
                  ),
                  _DockIcon(
                    icon: Icons.chat_bubble_rounded,
                    tooltip: 'Chat Admin',
                    active: _selectedIndex == 2,
                    badgeCount: _unreadChat,
                    onTap: () => _select(2),
                  ),
                  _DockIcon(
                    icon: Icons.local_shipping_rounded,
                    tooltip: 'Armada & Riwayat',
                    active: _selectedIndex == 3,
                    onTap: () => _select(3),
                  ),
                  _DockIcon(
                    icon: Icons.person_rounded,
                    tooltip: 'Profil',
                    active: _selectedIndex == 4,
                    onTap: () => _select(4),
                  ),
                ],
              ),
            ),
          ),
        ),
      ],
    ),
  );
}

class _DockIcon extends StatelessWidget {
  const _DockIcon({
    required this.icon,
    required this.tooltip,
    required this.active,
    required this.onTap,
    this.badgeCount = 0,
  });

  final IconData icon;
  final String tooltip;
  final bool active;
  final VoidCallback onTap;
  final int badgeCount;

  @override
  Widget build(BuildContext context) => Tooltip(
    message: tooltip,
    child: InkWell(
      onTap: onTap,
      customBorder: const CircleBorder(),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        width: 48,
        height: 48,
        decoration: BoxDecoration(
          color: active ? AppColors.primary : Colors.transparent,
          shape: BoxShape.circle,
        ),
        child: Stack(
          alignment: Alignment.center,
          children: [
            Icon(
              icon,
              size: 23,
              color: active ? AppColors.white : AppColors.muted,
            ),
            if (badgeCount > 0)
              Positioned(
                top: 8,
                right: 8,
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 5,
                    vertical: 1.5,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.red,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: AppColors.white, width: 1.5),
                  ),
                  child: Text(
                    badgeCount > 9 ? '9+' : '$badgeCount',
                    style: const TextStyle(
                      color: AppColors.white,
                      fontSize: 9,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    ),
  );
}
