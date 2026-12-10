import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:intl/intl.dart';

import '../../app_theme.dart';

class PjlLogo extends StatelessWidget {
  const PjlLogo({super.key, this.size = 54, this.light = false});

  final double size;
  final bool light;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    padding: EdgeInsets.all(size * .06),
    decoration: BoxDecoration(
      color: AppColors.white,
      borderRadius: BorderRadius.circular(size * .26),
      border: Border.all(
        color: light ? AppColors.white : AppColors.iceBorder,
        width: 1.5,
      ),
      boxShadow: light ? AppShadows.raised : AppShadows.soft,
    ),
    clipBehavior: Clip.antiAlias,
    child: SvgPicture.asset(
      'assets/images/pjl-icon.svg',
      fit: BoxFit.contain,
      placeholderBuilder: (_) => _logoFallback(size),
      errorBuilder: (_, __, ___) => _logoFallback(size),
    ),
  );

  Widget _logoFallback(double size) => Center(
    child: Text(
      'PJL',
      style: TextStyle(
        color: AppColors.primary,
        fontSize: size * .29,
        fontWeight: FontWeight.w900,
        letterSpacing: -.5,
      ),
    ),
  );
}

class PjlHeaderLogo extends StatelessWidget {
  const PjlHeaderLogo({super.key, this.height = 38});

  final double height;

  @override
  Widget build(BuildContext context) => SvgPicture.asset(
    'assets/images/pjl-logo.svg',
    height: height,
    fit: BoxFit.contain,
    placeholderBuilder: (_) => _fallback,
    errorBuilder: (_, __, ___) => _fallback,
  );

  Widget get _fallback => Container(
    width: height * 3.2,
    height: height,
    alignment: Alignment.center,
    decoration: BoxDecoration(
      color: AppColors.ice,
      borderRadius: BorderRadius.circular(AppRadius.sm),
    ),
    child: Text(
      'PJL',
      style: TextStyle(
        color: AppColors.navy,
        fontSize: height * .42,
        fontWeight: FontWeight.w900,
      ),
    ),
  );
}

class DriverAvatar extends StatelessWidget {
  const DriverAvatar({super.key, this.url, required this.name, this.size = 48});

  final String? url;
  final String name;
  final double size;

  @override
  Widget build(BuildContext context) {
    final initials = name
        .trim()
        .split(RegExp(r'\s+'))
        .where((part) => part.isNotEmpty)
        .take(2)
        .map((part) => part[0].toUpperCase())
        .join();
    return Container(
      padding: const EdgeInsets.all(2.5),
      decoration: const BoxDecoration(
        shape: BoxShape.circle,
        gradient: AppGradients.action,
      ),
      child: CircleAvatar(
        radius: size / 2,
        backgroundColor: AppColors.ice,
        foregroundImage: url == null ? null : CachedNetworkImageProvider(url!),
        onForegroundImageError: url == null ? null : (error, stack) {},
        child: Text(
          initials.isEmpty ? 'P' : initials,
          style: TextStyle(
            color: AppColors.primary,
            fontSize: size * .3,
            fontWeight: FontWeight.w800,
          ),
        ),
      ),
    );
  }
}

class StatusPill extends StatelessWidget {
  const StatusPill(this.status, {super.key, this.label});

  final String status;
  final String? label;

  /// (warna teks & titik, warna latar)
  (Color, Color) _palette() => switch (status) {
    'siap_berangkat' ||
    'tersedia' ||
    'selesai' ||
    'active' ||
    'terverifikasi' => (AppColors.greenDark, AppColors.greenSoft),
    'dalam_perjalanan' || 'bertugas' => (AppColors.primary, AppColors.ice),
    'terkunci_servis' ||
    'dibatalkan' ||
    'rejected' ||
    'ditolak' => (AppColors.redDark, AppColors.redSoft),
    'belum_diunggah' => (AppColors.muted, AppColors.slateSoft),
    _ => (AppColors.amberDark, AppColors.amberSoft),
  };

  @override
  Widget build(BuildContext context) {
    final (foreground, background) = _palette();
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(30),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 6,
            height: 6,
            decoration: BoxDecoration(
              color: foreground,
              shape: BoxShape.circle,
            ),
          ),
          const SizedBox(width: 6),
          Flexible(
            child: Text(
              label ?? _label(status),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: foreground,
                fontSize: 11,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        ],
      ),
    );
  }

  String _label(String value) => switch (value) {
    'siap_berangkat' => 'Siap Berangkat',
    'dalam_perjalanan' => 'Dalam Perjalanan',
    'terkunci_servis' => 'Terkunci Servis',
    'tersedia' => 'Tersedia',
    'selesai' => 'Selesai',
    'bertugas' => 'Bertugas',
    'standby' => 'Standby',
    'ditolak' => 'Ditolak',
    'belum_diunggah' => 'Belum Diunggah',
    'menunggu_sinkronisasi' => 'Menunggu Sinkronisasi',
    'terverifikasi' => 'Terverifikasi',
    'menunggu' => 'Menunggu Verifikasi',
    _ => value,
  };
}

class AppCard extends StatelessWidget {
  const AppCard({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(18),
    this.color = AppColors.white,
    this.onTap,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final Color color;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.lg);
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: color,
        borderRadius: radius,
        border: Border.all(
          color: color == AppColors.white
              ? AppColors.border
              : AppColors.iceBorder,
        ),
        boxShadow: AppShadows.soft,
      ),
      child: Material(
        color: Colors.transparent,
        borderRadius: radius,
        child: InkWell(
          onTap: onTap,
          borderRadius: radius,
          child: Padding(padding: padding, child: child),
        ),
      ),
    );
  }
}

class SectionHeading extends StatelessWidget {
  const SectionHeading(this.title, {super.key, this.trailing});

  final String title;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      Container(
        width: 4,
        height: 18,
        decoration: BoxDecoration(
          gradient: AppGradients.action,
          borderRadius: BorderRadius.circular(4),
        ),
      ),
      const SizedBox(width: 9),
      Expanded(
        child: Text(
          title,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: Theme.of(context).textTheme.titleMedium?.copyWith(
            fontWeight: FontWeight.w800,
            color: AppColors.navy,
          ),
        ),
      ),
      if (trailing != null) trailing!,
    ],
  );
}

enum BannerTone { error, success, warning, info }

class InfoBanner extends StatelessWidget {
  const InfoBanner({
    super.key,
    required this.message,
    this.tone = BannerTone.info,
    this.icon,
  });

  final String message;
  final BannerTone tone;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final (foreground, background, border, defaultIcon) = switch (tone) {
      BannerTone.error => (
        AppColors.redDark,
        AppColors.redSoft,
        AppColors.redBorder,
        Icons.error_outline_rounded,
      ),
      BannerTone.success => (
        AppColors.greenDark,
        AppColors.greenSoft,
        AppColors.greenBorder,
        Icons.check_circle_outline_rounded,
      ),
      BannerTone.warning => (
        AppColors.amberDark,
        AppColors.amberSoft,
        AppColors.amberBorder,
        Icons.warning_amber_rounded,
      ),
      BannerTone.info => (
        AppColors.primaryDark,
        AppColors.ice,
        AppColors.iceBorder,
        Icons.info_outline_rounded,
      ),
    };
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 16),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.md),
        border: Border.all(color: border),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon ?? defaultIcon, color: foreground, size: 20),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              message,
              style: TextStyle(
                color: foreground,
                fontWeight: FontWeight.w600,
                fontSize: 12.5,
                height: 1.4,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class LoadingView extends StatelessWidget {
  const LoadingView({super.key, this.label = 'Memuat data...'});

  final String label;

  @override
  Widget build(BuildContext context) => Center(
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 64,
          height: 64,
          decoration: BoxDecoration(
            color: AppColors.white,
            shape: BoxShape.circle,
            boxShadow: AppShadows.soft,
          ),
          padding: const EdgeInsets.all(18),
          child: const CircularProgressIndicator(strokeWidth: 3),
        ),
        const SizedBox(height: 14),
        Text(
          label,
          style: const TextStyle(
            color: AppColors.muted,
            fontWeight: FontWeight.w600,
            fontSize: 13,
          ),
        ),
      ],
    ),
  );
}

class EmptyView extends StatelessWidget {
  const EmptyView({
    super.key,
    required this.title,
    required this.message,
    this.icon = Icons.local_shipping_outlined,
  });

  final String title;
  final String message;
  final IconData icon;

  @override
  Widget build(BuildContext context) => Center(
    child: SingleChildScrollView(
      padding: const EdgeInsets.all(32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 84,
            height: 84,
            decoration: BoxDecoration(
              color: AppColors.ice,
              shape: BoxShape.circle,
              border: Border.all(color: AppColors.iceBorder),
            ),
            child: Icon(icon, color: AppColors.primary, size: 38),
          ),
          const SizedBox(height: 20),
          Text(
            title,
            style: Theme.of(context).textTheme.titleMedium?.copyWith(
              fontWeight: FontWeight.w800,
              color: AppColors.navy,
            ),
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 8),
          Text(
            message,
            style: const TextStyle(
              color: AppColors.muted,
              height: 1.5,
              fontSize: 13,
            ),
            textAlign: TextAlign.center,
          ),
        ],
      ),
    ),
  );
}

class ErrorView extends StatelessWidget {
  const ErrorView({super.key, required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: SingleChildScrollView(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 76,
            height: 76,
            decoration: const BoxDecoration(
              color: AppColors.redSoft,
              shape: BoxShape.circle,
            ),
            child: const Icon(
              Icons.cloud_off_outlined,
              color: AppColors.red,
              size: 36,
            ),
          ),
          const SizedBox(height: 16),
          Text(
            message,
            textAlign: TextAlign.center,
            style: const TextStyle(
              color: AppColors.muted,
              height: 1.5,
              fontSize: 13,
            ),
          ),
          const SizedBox(height: 18),
          OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh),
            label: const Text('Coba Lagi'),
          ),
        ],
      ),
    ),
  );
}

class PendingApprovalDialog extends StatelessWidget {
  const PendingApprovalDialog({super.key});

  static Future<void> show(BuildContext context) => showDialog<void>(
    context: context,
    builder: (_) => const PendingApprovalDialog(),
  );

  @override
  Widget build(BuildContext context) => AlertDialog(
    icon: const CircleAvatar(
      radius: 28,
      backgroundColor: AppColors.amberSoft,
      child: Icon(Icons.schedule_rounded, color: AppColors.amber, size: 30),
    ),
    title: const Text(
      'Menunggu Persetujuan Super Admin',
      textAlign: TextAlign.center,
    ),
    content: const Text(
      'Akun Anda sudah terdaftar dan sedang ditinjau. Anda dapat masuk setelah akun disetujui.',
      textAlign: TextAlign.center,
    ),
    actionsPadding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
    actions: [
      FilledButton(
        onPressed: () => Navigator.pop(context),
        style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(50)),
        child: const Text('Mengerti'),
      ),
    ],
    actionsAlignment: MainAxisAlignment.center,
  );
}

String formatDate(String value) {
  final parsed = DateTime.tryParse(value);
  if (parsed == null) return value.isEmpty ? '-' : value;
  return DateFormat('d MMM yyyy', 'id_ID').format(parsed.toLocal());
}

String formatDateTime(String value) {
  final parsed = DateTime.tryParse(value);
  if (parsed == null) return value.isEmpty ? '-' : value;
  return DateFormat('d MMM yyyy, HH:mm', 'id_ID').format(parsed.toLocal());
}

class ConnectionStatusBanner extends StatelessWidget {
  const ConnectionStatusBanner({
    super.key,
    required this.online,
    required this.gpsActive,
    required this.reverbConnected,
    required this.pendingCount,
    required this.syncing,
    required this.onSyncNow,
  });

  final bool online;
  final bool gpsActive;
  final bool reverbConnected;
  final int pendingCount;
  final bool syncing;
  final VoidCallback onSyncNow;

  @override
  Widget build(BuildContext context) {
    final isOfflineMode = !online || pendingCount > 0;
    final bg = isOfflineMode ? AppColors.amberSoft : AppColors.greenSoft;
    final border = isOfflineMode ? AppColors.amberBorder : AppColors.greenBorder;
    final fg = isOfflineMode ? AppColors.amberDark : AppColors.greenDark;
    final dotColor = isOfflineMode ? AppColors.amber : AppColors.green;

    final title = !online
        ? 'Mode Offline • Data Tersimpan & Siap Sinkron'
        : pendingCount > 0
        ? 'Siap Sinkron • $pendingCount data tertunda'
        : gpsActive
        ? 'Online • Live GPS Aktif'
        : 'Online • Live GPS Siap';

    final subtitle = !online
        ? (pendingCount > 0
              ? '$pendingCount data checkpoint/foto/GPS tersimpan lokal. Akan tersinkron otomatis saat jaringan kembali.'
              : 'Jaringan terputus. Aktivitas tetap tersimpan aman di perangkat.')
        : pendingCount > 0
        ? 'Tekan tombol untuk segera mengirim antrean data ke server PJL.'
        : reverbConnected
        ? 'Terhubung real-time ke server PJL & Laravel Reverb.'
        : 'Terhubung ke API PJL • Menyambungkan saluran real-time...';

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(AppRadius.md),
        border: Border.all(color: border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 9,
                height: 9,
                decoration: BoxDecoration(
                  color: dotColor,
                  shape: BoxShape.circle,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  title,
                  style: TextStyle(
                    color: fg,
                    fontSize: 12.5,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: reverbConnected
                      ? AppColors.green.withValues(alpha: .16)
                      : AppColors.navy.withValues(alpha: .08),
                  borderRadius: BorderRadius.circular(99),
                ),
                child: Text(
                  reverbConnected ? 'WS LIVE' : (online ? 'API OK' : 'OFFLINE'),
                  style: TextStyle(
                    color: reverbConnected ? AppColors.greenDark : fg,
                    fontSize: 9.5,
                    fontWeight: FontWeight.w800,
                    letterSpacing: .5,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 5),
          Text(
            subtitle,
            style: TextStyle(
              color: fg.withValues(alpha: .9),
              fontSize: 11,
              fontWeight: FontWeight.w600,
              height: 1.35,
            ),
          ),
          if (isOfflineMode) ...[
            const SizedBox(height: 10),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: syncing ? null : onSyncNow,
                icon: syncing
                    ? const SizedBox(
                        width: 15,
                        height: 15,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: AppColors.white,
                        ),
                      )
                    : const Icon(Icons.sync_rounded, size: 17),
                label: Text(
                  syncing ? 'Menyinkronkan...' : 'Sinkronkan Sekarang',
                ),
                style: FilledButton.styleFrom(
                  backgroundColor: AppColors.primary,
                  minimumSize: const Size.fromHeight(42),
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  textStyle: const TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
