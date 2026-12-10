import 'dart:ui';

import 'package:flutter/material.dart';

import '../../../app_theme.dart';
import '../../../core/api/api_client.dart';
import '../../../core/auth/session_controller.dart';
import '../../../shared/widgets/pjl_widgets.dart';

// ---------------------------------------------------------------------------
// Welcome Hero (Full-Bleed, Clean Top, Stacked Title, Frosted Glass Pills)
// ---------------------------------------------------------------------------

class WelcomePage extends StatefulWidget {
  const WelcomePage({super.key, required this.session});

  final SessionController session;

  @override
  State<WelcomePage> createState() => _WelcomePageState();
}

class _WelcomePageState extends State<WelcomePage> {
  final _pageController = PageController();
  int _slideIndex = 0;

  static const _slides = <(String, Alignment)>[
    ('assets/images/hero_port.jpg', Alignment.center),
    ('assets/images/hero_trucks.jpg', Alignment.center),
    ('assets/images/hero_port.jpg', Alignment.centerRight),
  ];

  @override
  void dispose() {
    _pageController.dispose();
    super.dispose();
  }

  void _openLoginSheet() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      builder: (_) => _LoginBottomSheet(
        session: widget.session,
        onSwitchToSignup: () {
          Navigator.pop(context);
          _openRegisterSheet();
        },
        onForgotPassword: () {
          Navigator.pop(context);
          Navigator.push(
            context,
            MaterialPageRoute<void>(
              builder: (_) => ResetPasswordPage(session: widget.session),
            ),
          );
        },
      ),
    );
  }

  void _openRegisterSheet() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      builder: (_) => _RegisterBottomSheet(
        session: widget.session,
        onSwitchToLogin: () {
          Navigator.pop(context);
          _openLoginSheet();
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.sizeOf(context);
    return Scaffold(
      backgroundColor: AppColors.navy,
      body: Stack(
        fit: StackFit.expand,
        children: [
          // Full-bleed swipeable documentary photography
          PageView.builder(
            controller: _pageController,
            itemCount: _slides.length,
            onPageChanged: (index) => setState(() => _slideIndex = index),
            itemBuilder: (_, index) {
              final slide = _slides[index];
              return Image.asset(
                slide.$1,
                fit: BoxFit.cover,
                alignment: slide.$2,
                errorBuilder: (_, __, ___) => Container(
                  decoration: const BoxDecoration(gradient: AppGradients.hero),
                ),
              );
            },
          ),

          // Gradasi gelap halus hanya di bagian bawah agar teks terbaca jelas
          IgnorePointer(
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  stops: const [0.0, 0.48, 0.78, 1.0],
                  colors: [
                    Colors.transparent,
                    Colors.transparent,
                    const Color(0x99081426),
                    const Color(0xE6081426),
                  ],
                ),
              ),
            ),
          ),

          // Bagian atas sengaja BERSIH (tanpa logo atau header teks)
          SafeArea(
            child: Padding(
              padding: EdgeInsets.fromLTRB(
                24,
                0,
                24,
                (size.height * 0.04).clamp(24.0, 42.0),
              ),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.end,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'CV Putra\nJaya\nLogistik',
                    style: TextStyle(
                      color: AppColors.white,
                      fontSize: 40,
                      fontWeight: FontWeight.w800,
                      height: 1.05,
                      letterSpacing: -1.1,
                    ),
                  ),
                  const SizedBox(height: 18),
                  // Slide pill indicator (— • •)
                  Row(
                    children: List.generate(_slides.length, (index) {
                      final active = index == _slideIndex;
                      return GestureDetector(
                        onTap: () => _pageController.animateToPage(
                          index,
                          duration: const Duration(milliseconds: 300),
                          curve: Curves.easeOutCubic,
                        ),
                        child: AnimatedContainer(
                          duration: const Duration(milliseconds: 220),
                          margin: const EdgeInsets.only(right: 8),
                          height: 6,
                          width: active ? 26 : 6,
                          decoration: BoxDecoration(
                            color: active
                                ? AppColors.white
                                : AppColors.white.withValues(alpha: 0.45),
                            borderRadius: BorderRadius.circular(10),
                          ),
                        ),
                      );
                    }),
                  ),
                  const SizedBox(height: 26),
                  // 2 tombol kapsul frosted glass sejajar
                  Row(
                    children: [
                      Expanded(
                        child: _FrostedPillButton(
                          label: 'Log in',
                          filled: true,
                          onTap: _openLoginSheet,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: _FrostedPillButton(
                          label: 'Sign up',
                          filled: false,
                          onTap: _openRegisterSheet,
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _FrostedPillButton extends StatelessWidget {
  const _FrostedPillButton({
    required this.label,
    required this.filled,
    required this.onTap,
  });

  final String label;
  final bool filled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: BorderRadius.circular(32),
    child: BackdropFilter(
      filter: ImageFilter.blur(sigmaX: 14, sigmaY: 14),
      child: Material(
        color: filled
            ? AppColors.white.withValues(alpha: 0.28)
            : AppColors.white.withValues(alpha: 0.14),
        child: InkWell(
          onTap: onTap,
          child: Container(
            height: 54,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(32),
              border: Border.all(
                color: AppColors.white.withValues(alpha: filled ? 0.55 : 0.34),
                width: 1.2,
              ),
            ),
            child: Text(
              label,
              style: const TextStyle(
                color: AppColors.white,
                fontSize: 15.5,
                fontWeight: FontWeight.w700,
                letterSpacing: -0.1,
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

// ---------------------------------------------------------------------------
// Bottom Sheet Log in
// ---------------------------------------------------------------------------

class _LoginBottomSheet extends StatefulWidget {
  const _LoginBottomSheet({
    required this.session,
    required this.onSwitchToSignup,
    required this.onForgotPassword,
  });

  final SessionController session;
  final VoidCallback onSwitchToSignup;
  final VoidCallback onForgotPassword;

  @override
  State<_LoginBottomSheet> createState() => _LoginBottomSheetState();
}

class _LoginBottomSheetState extends State<_LoginBottomSheet> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _showPassword = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.session.login(_email.text, _password.text);
      if (mounted) Navigator.pop(context);
    } on ApiFailure catch (failure) {
      if (!mounted) return;
      if (failure.code == 'pending_approval' ||
          (failure.status == 403 && failure.message.contains('Menunggu'))) {
        await PendingApprovalDialog.show(context);
      } else if (failure.code == 'rejected') {
        setState(
          () => _error = 'Pendaftaran Anda ditolak. Hubungi Super Admin.',
        );
      } else {
        setState(() => _error = failure.message);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _showContactAdmin() {
    showDialog<void>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Hubungi Admin Operasional'),
        content: const Text(
          'Untuk bantuan aktivasi akun supir atau reset akses, hubungi Admin Operasional CV Putra Jaya Logistik.',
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

  @override
  Widget build(BuildContext context) {
    final inset = MediaQuery.viewInsetsOf(context).bottom;
    return SafeArea(
      top: false,
      child: SingleChildScrollView(
        padding: EdgeInsets.fromLTRB(24, 12, 24, 24 + inset),
        child: Form(
          key: _form,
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
              const SizedBox(height: 22),
              const Text(
                'Log in',
                style: TextStyle(
                  color: AppColors.text,
                  fontSize: 24,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.4,
                ),
              ),
              const SizedBox(height: 4),
              const Text(
                'Masuk ke aplikasi operasional supir PJL',
                style: TextStyle(color: AppColors.muted, fontSize: 13.5),
              ),
              const SizedBox(height: 18),
              if (_error != null)
                InfoBanner(message: _error!, tone: BannerTone.error),
              TextFormField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(
                  labelText: 'Email atau No. HP',
                  hintText: 'nando@pjl.local',
                  prefixIcon: Icon(Icons.mail_outline_rounded),
                ),
                validator: (value) => value == null || value.trim().isEmpty
                    ? 'Masukkan email atau nomor HP.'
                    : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _password,
                obscureText: !_showPassword,
                textInputAction: TextInputAction.done,
                onFieldSubmitted: (_) => _submit(),
                decoration: InputDecoration(
                  labelText: 'Kata sandi',
                  prefixIcon: const Icon(Icons.lock_outline_rounded),
                  suffixIcon: IconButton(
                    onPressed: () =>
                        setState(() => _showPassword = !_showPassword),
                    icon: Icon(
                      _showPassword
                          ? Icons.visibility_off_outlined
                          : Icons.visibility_outlined,
                    ),
                  ),
                ),
                validator: (value) => value == null || value.isEmpty
                    ? 'Kata sandi wajib diisi.'
                    : null,
              ),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  onPressed: widget.onForgotPassword,
                  child: const Text('Lupa sandi?'),
                ),
              ),
              const SizedBox(height: 4),
              FilledButton(
                onPressed: _busy ? null : _submit,
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(54),
                  backgroundColor: AppColors.primary,
                ),
                child: _busy
                    ? const _ButtonSpinner()
                    : const Text('Log in'),
              ),
              const SizedBox(height: 16),
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const Text(
                    'Belum punya akun?',
                    style: TextStyle(color: AppColors.muted, fontSize: 13),
                  ),
                  TextButton(
                    onPressed: widget.onSwitchToSignup,
                    child: const Text('Sign up'),
                  ),
                ],
              ),
              Center(
                child: TextButton(
                  onPressed: _showContactAdmin,
                  style: TextButton.styleFrom(
                    foregroundColor: AppColors.muted,
                    minimumSize: const Size(0, 36),
                  ),
                  child: const Text(
                    'Hubungi Admin',
                    style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Bottom Sheet Sign up (Pendaftaran Supir -> Pending Approval Super Admin)
// ---------------------------------------------------------------------------

class _RegisterBottomSheet extends StatefulWidget {
  const _RegisterBottomSheet({
    required this.session,
    required this.onSwitchToLogin,
  });

  final SessionController session;
  final VoidCallback onSwitchToLogin;

  @override
  State<_RegisterBottomSheet> createState() => _RegisterBottomSheetState();
}

class _RegisterBottomSheetState extends State<_RegisterBottomSheet> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _sim = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _showPassword = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _phone.dispose();
    _sim.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.session.register(
        name: _name.text,
        email: _email.text,
        phone: _phone.text,
        licenseNumber: _sim.text,
        password: _password.text,
      );
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (_) => AlertDialog(
          icon: const CircleAvatar(
            radius: 28,
            backgroundColor: AppColors.amberSoft,
            child: Icon(
              Icons.schedule_rounded,
              color: AppColors.amber,
              size: 30,
            ),
          ),
          title: const Text(
            'Menunggu Persetujuan Super Admin',
            textAlign: TextAlign.center,
          ),
          content: const Text(
            'Pendaftaran supir berhasil dikirim. Akun akan aktif setelah disetujui Super Admin di Portal Web.',
            textAlign: TextAlign.center,
          ),
          actions: [
            FilledButton(
              onPressed: () => Navigator.pop(context),
              style: FilledButton.styleFrom(
                minimumSize: const Size.fromHeight(48),
              ),
              child: const Text('Mengerti'),
            ),
          ],
        ),
      );
      if (mounted) Navigator.pop(context);
    } on ApiFailure catch (failure) {
      if (mounted) setState(() => _error = failure.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final inset = MediaQuery.viewInsetsOf(context).bottom;
    return SafeArea(
      top: false,
      child: SingleChildScrollView(
        padding: EdgeInsets.fromLTRB(24, 12, 24, 24 + inset),
        child: Form(
          key: _form,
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
              const SizedBox(height: 20),
              const Text(
                'Sign up',
                style: TextStyle(
                  color: AppColors.text,
                  fontSize: 24,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.4,
                ),
              ),
              const SizedBox(height: 4),
              const Text(
                'Daftar akun supir baru · Memerlukan persetujuan Super Admin',
                style: TextStyle(color: AppColors.muted, fontSize: 13),
              ),
              const SizedBox(height: 16),
              if (_error != null)
                InfoBanner(message: _error!, tone: BannerTone.error),
              TextFormField(
                controller: _name,
                textCapitalization: TextCapitalization.words,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(
                  labelText: 'Nama lengkap',
                  prefixIcon: Icon(Icons.person_outline_rounded),
                ),
                validator: (v) => v == null || v.trim().length < 3
                    ? 'Masukkan nama lengkap.'
                    : null,
              ),
              const SizedBox(height: 11),
              TextFormField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(
                  labelText: 'Email',
                  prefixIcon: Icon(Icons.mail_outline_rounded),
                ),
                validator: (v) => v == null || !v.contains('@')
                    ? 'Masukkan email yang valid.'
                    : null,
              ),
              const SizedBox(height: 11),
              TextFormField(
                controller: _phone,
                keyboardType: TextInputType.phone,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(
                  labelText: 'No. HP / WhatsApp',
                  prefixIcon: Icon(Icons.phone_outlined),
                ),
                validator: (v) => v == null || v.trim().length < 8
                    ? 'Masukkan nomor HP yang valid.'
                    : null,
              ),
              const SizedBox(height: 11),
              TextFormField(
                controller: _sim,
                textCapitalization: TextCapitalization.characters,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(
                  labelText: 'Nomor SIM (B2 Umum)',
                  prefixIcon: Icon(Icons.badge_outlined),
                ),
              ),
              const SizedBox(height: 11),
              TextFormField(
                controller: _password,
                obscureText: !_showPassword,
                textInputAction: TextInputAction.done,
                onFieldSubmitted: (_) => _submit(),
                decoration: InputDecoration(
                  labelText: 'Kata sandi (min. 8 karakter)',
                  prefixIcon: const Icon(Icons.lock_outline_rounded),
                  suffixIcon: IconButton(
                    onPressed: () =>
                        setState(() => _showPassword = !_showPassword),
                    icon: Icon(
                      _showPassword
                          ? Icons.visibility_off_outlined
                          : Icons.visibility_outlined,
                    ),
                  ),
                ),
                validator: (v) => v == null || v.length < 8
                    ? 'Kata sandi minimal 8 karakter.'
                    : null,
              ),
              const SizedBox(height: 18),
              FilledButton(
                onPressed: _busy ? null : _submit,
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(54),
                ),
                child: _busy
                    ? const _ButtonSpinner()
                    : const Text('Kirim Pendaftaran'),
              ),
              const SizedBox(height: 12),
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const Text(
                    'Sudah punya akun?',
                    style: TextStyle(color: AppColors.muted, fontSize: 13),
                  ),
                  TextButton(
                    onPressed: widget.onSwitchToLogin,
                    child: const Text('Log in'),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ButtonSpinner extends StatelessWidget {
  const _ButtonSpinner();

  @override
  Widget build(BuildContext context) => const SizedBox(
    width: 22,
    height: 22,
    child: CircularProgressIndicator(strokeWidth: 2.2, color: AppColors.white),
  );
}

// ---------------------------------------------------------------------------
// Reset kata sandi
// ---------------------------------------------------------------------------

class ResetPasswordPage extends StatefulWidget {
  const ResetPasswordPage({super.key, required this.session});

  final SessionController session;

  @override
  State<ResetPasswordPage> createState() => _ResetPasswordPageState();
}

class _ResetPasswordPageState extends State<ResetPasswordPage> {
  final _email = TextEditingController();
  final _token = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  bool _sent = false;
  bool _busy = false;
  String? _error;
  String? _message;

  @override
  void dispose() {
    _email.dispose();
    _token.dispose();
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _request() async {
    if (!_email.text.contains('@')) {
      setState(() => _error = 'Masukkan email yang valid.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _message = null;
    });
    try {
      await widget.session.requestPasswordReset(_email.text);
      if (mounted) {
        setState(() {
          _sent = true;
          _message =
              'Jika email terdaftar, instruksi reset kata sandi telah dikirim.';
        });
      }
    } on ApiFailure catch (failure) {
      if (mounted) setState(() => _error = failure.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reset() async {
    if (_token.text.trim().isEmpty ||
        _password.text.length < 8 ||
        _password.text != _confirmation.text) {
      setState(
        () => _error =
            'Periksa token serta kata sandi baru (minimal 8 karakter dan harus sama).',
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
      _message = null;
    });
    try {
      await widget.session.resetPassword(
        email: _email.text,
        token: _token.text,
        password: _password.text,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Kata sandi berhasil diperbarui.')),
        );
        Navigator.pop(context);
      }
    } on ApiFailure catch (failure) {
      if (mounted) setState(() => _error = failure.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Reset Kata Sandi')),
    body: SafeArea(
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 28),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Pulihkan akses akun',
              style: TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.w800,
                color: AppColors.text,
              ),
            ),
            const SizedBox(height: 6),
            const Text(
              'Masukkan email operasional Anda untuk menerima token reset kata sandi.',
              style: TextStyle(color: AppColors.muted, fontSize: 13.5),
            ),
            const SizedBox(height: 18),
            if (_error != null)
              InfoBanner(message: _error!, tone: BannerTone.error),
            if (_message != null)
              InfoBanner(message: _message!, tone: BannerTone.success),
            AppCard(
              padding: const EdgeInsets.all(18),
              child: Column(
                children: [
                  TextField(
                    controller: _email,
                    enabled: !_sent,
                    keyboardType: TextInputType.emailAddress,
                    decoration: const InputDecoration(
                      labelText: 'Email operasional',
                      prefixIcon: Icon(Icons.mail_outline_rounded),
                    ),
                  ),
                  const SizedBox(height: 14),
                  if (!_sent)
                    FilledButton(
                      onPressed: _busy ? null : _request,
                      style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(52),
                      ),
                      child: _busy
                          ? const _ButtonSpinner()
                          : const Text('Kirim Instruksi Reset'),
                    ),
                  if (_sent) ...[
                    TextField(
                      controller: _token,
                      decoration: const InputDecoration(
                        labelText: 'Token dari email',
                        prefixIcon: Icon(Icons.key_outlined),
                      ),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: _password,
                      obscureText: true,
                      decoration: const InputDecoration(
                        labelText: 'Kata sandi baru',
                        prefixIcon: Icon(Icons.lock_outline_rounded),
                      ),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: _confirmation,
                      obscureText: true,
                      decoration: const InputDecoration(
                        labelText: 'Konfirmasi kata sandi baru',
                        prefixIcon: Icon(Icons.lock_reset_outlined),
                      ),
                    ),
                    const SizedBox(height: 16),
                    FilledButton(
                      onPressed: _busy ? null : _reset,
                      style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(52),
                      ),
                      child: _busy
                          ? const _ButtonSpinner()
                          : const Text('Simpan Kata Sandi Baru'),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
}
