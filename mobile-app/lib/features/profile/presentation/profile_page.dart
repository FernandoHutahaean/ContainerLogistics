import 'package:flutter/material.dart';

import '../../../app_theme.dart';
import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../shared/widgets/pjl_widgets.dart';

class ProfilePage extends StatelessWidget {
  const ProfilePage({
    super.key,
    required this.session,
    required this.onOpenFleet,
    this.onOpenChat,
    this.onOpenNotifications,
  });

  final SessionController session;
  final VoidCallback onOpenFleet;
  final VoidCallback? onOpenChat;
  final VoidCallback? onOpenNotifications;

  @override
  Widget build(BuildContext context) {
    final account = session.account!;
    final expiry = DateTime.tryParse(account.licenseExpiresAt);
    final daysToExpiry = expiry?.difference(DateTime.now()).inDays;
    final simWarning = daysToExpiry != null && daysToExpiry < 30;
    final simExpired = daysToExpiry != null && daysToExpiry < 0;

    return Scaffold(
      backgroundColor: AppColors.canvas,
      appBar: AppBar(title: const Text('Profil')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 6, 20, 110),
        children: [
          if (session.offline)
            const InfoBanner(
              message: 'Profil tersimpan ditampilkan saat offline.',
              tone: BannerTone.warning,
              icon: Icons.cloud_off_rounded,
            ),

          // Kartu profil bersih tanpa gradient gelap berat
          AppCard(
            padding: const EdgeInsets.all(20),
            child: Column(
              children: [
                DriverAvatar(
                  url: account.profilePhotoUrl,
                  name: account.name,
                  size: 80,
                ),
                const SizedBox(height: 12),
                Text(
                  account.name,
                  textAlign: TextAlign.center,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    color: AppColors.text,
                    fontSize: 19,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 3),
                Text(
                  account.email,
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: AppColors.muted, fontSize: 13),
                ),
                const SizedBox(height: 12),
                StatusPill(account.taskStatus),
                const SizedBox(height: 10),
                const Text(
                  'Foto profil dikelola oleh Admin PJL.',
                  style: TextStyle(color: AppColors.muted, fontSize: 11),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),

          if (simWarning)
            InfoBanner(
              message: simExpired
                  ? 'Masa berlaku SIM sudah lewat. Segera hubungi Admin PJL.'
                  : 'Masa berlaku SIM tersisa $daysToExpiry hari. Segera perpanjang.',
              tone: simExpired ? BannerTone.error : BannerTone.warning,
              icon: Icons.badge_outlined,
            ),

          AppCard(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Informasi Pengemudi',
                  style: TextStyle(
                    color: AppColors.text,
                    fontSize: 14.5,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 6),
                _ProfileRow(
                  icon: Icons.phone_outlined,
                  label: 'Nomor HP',
                  value: account.phone.isEmpty ? '-' : account.phone,
                ),
                _ProfileRow(
                  icon: Icons.badge_outlined,
                  label: 'Nomor SIM',
                  value: account.licenseNumber.isEmpty
                      ? '-'
                      : account.licenseNumber,
                ),
                _ProfileRow(
                  icon: Icons.event_outlined,
                  label: 'Masa berlaku SIM',
                  value: account.licenseExpiresAt.isEmpty
                      ? '-'
                      : formatDate(account.licenseExpiresAt),
                  warning: simWarning,
                ),
                _ProfileRow(
                  icon: Icons.home_work_outlined,
                  label: 'Alamat',
                  value: account.address.isEmpty ? '-' : account.address,
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),

          _MenuTile(
            icon: Icons.local_shipping_outlined,
            title: 'Status Armada & Unit',
            subtitle: 'Kesehatan oli, ban, rem, dan lapor kendala',
            color: AppColors.primary,
            background: AppColors.ice,
            onTap: onOpenFleet,
          ),
          const SizedBox(height: 10),
          _MenuTile(
            icon: Icons.chat_bubble_outline_rounded,
            title: 'Hubungi Admin',
            subtitle: 'Chat real-time dengan Admin Operasional PJL',
            color: AppColors.primary,
            background: AppColors.ice,
            onTap: onOpenChat ?? () => _showHelp(context),
          ),
          if (onOpenNotifications != null) ...[
            const SizedBox(height: 10),
            _MenuTile(
              icon: Icons.notifications_none_rounded,
              title: 'Notifikasi Operasional',
              subtitle: 'DO baru, pesan admin, dan status bengkel',
              color: AppColors.primary,
              background: AppColors.ice,
              onTap: onOpenNotifications!,
            ),
          ],
          const SizedBox(height: 10),
          _MenuTile(
            icon: Icons.logout_rounded,
            title: 'Keluar dari Akun',
            subtitle: 'Akhiri sesi pada perangkat ini',
            color: AppColors.redDark,
            background: AppColors.redSoft,
            onTap: () => _logout(context),
          ),
          const SizedBox(height: 20),
          const Center(
            child: Text(
              'CV PUTRA JAYA LOGISTIK',
              style: TextStyle(
                color: AppColors.muted,
                letterSpacing: 1.4,
                fontSize: 10,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _logout(BuildContext context) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        icon: const CircleAvatar(
          radius: 26,
          backgroundColor: AppColors.redSoft,
          child: Icon(Icons.logout_rounded, color: AppColors.red, size: 26),
        ),
        title: const Text('Keluar dari aplikasi?', textAlign: TextAlign.center),
        content: const Text(
          'Sesi akun supir akan diakhiri pada perangkat ini.',
          textAlign: TextAlign.center,
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            style: FilledButton.styleFrom(backgroundColor: AppColors.red),
            child: const Text('Keluar'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await session.logout();
    } on ApiFailure catch (failure) {
      await session.signOutLocal();
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Sesi lokal ditutup. ${failure.message}')),
        );
      }
    }
  }

  void _showHelp(BuildContext context) => showDialog<void>(
    context: context,
    builder: (_) => AlertDialog(
      title: const Text('Bantuan Operasional'),
      content: const Text(
        'Hubungi Admin Operasional PJL untuk bantuan akun, penugasan, atau status unit.',
      ),
      actions: [
        FilledButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Mengerti'),
        ),
      ],
    ),
  );
}

class _ProfileRow extends StatelessWidget {
  const _ProfileRow({
    required this.icon,
    required this.label,
    required this.value,
    this.warning = false,
  });

  final IconData icon;
  final String label;
  final String value;
  final bool warning;

  @override
  Widget build(BuildContext context) {
    final color = warning ? AppColors.amberDark : AppColors.primary;
    final soft = warning ? AppColors.amberSoft : AppColors.ice;
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(
              color: soft,
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, size: 18, color: color),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  style: const TextStyle(
                    color: AppColors.muted,
                    fontSize: 11,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  value,
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w700,
                    color: warning ? AppColors.amberDark : AppColors.text,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _MenuTile extends StatelessWidget {
  const _MenuTile({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.color,
    required this.background,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final Color color;
  final Color background;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => AppCard(
    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
    onTap: onTap,
    child: Row(
      children: [
        Container(
          width: 42,
          height: 42,
          decoration: BoxDecoration(
            color: background,
            borderRadius: BorderRadius.circular(12),
          ),
          child: Icon(icon, color: color, size: 22),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: TextStyle(
                  color: color == AppColors.redDark
                      ? AppColors.redDark
                      : AppColors.text,
                  fontWeight: FontWeight.w700,
                  fontSize: 14,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                subtitle,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: AppColors.muted, fontSize: 11.5),
              ),
            ],
          ),
        ),
        const Icon(Icons.chevron_right_rounded, color: AppColors.muted),
      ],
    ),
  );
}
