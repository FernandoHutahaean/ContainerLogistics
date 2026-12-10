<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon-pjl.svg') }}">
    <title>Masuk | {{ config('company.name') }}</title>
    @vite(['resources/css/operations.css', 'resources/css/pjl-web.css'])
</head>
<body class="login-shell">
<main class="login-layout">
    <section class="login-card">
        <div class="login-brand-header">
            <img class="login-brand-icon" src="{{ asset('images/pjl-icon.svg') }}" alt="Logo PJL">
            <div class="login-brand-text">
                <strong>CV PUTRA JAYA LOGISTIK</strong>
                <span>CONTAINER TRUCKING &amp; LOGISTICS</span>
            </div>
        </div>

        <div class="login-form-wrap">
            <h1>Masuk ke Akun</h1>
            <p class="login-subtitle">Portal operasional armada &amp; kontainer</p>

            @if (session('account_status') === 'pending')
                <div class="alert alert-warning" role="alert"><strong>Menunggu Persetujuan Super Admin</strong> — Akun Anda sedang ditinjau dan belum dapat digunakan untuk masuk.</div>
            @elseif (session('account_status') === 'rejected')
                <div class="alert alert-danger" role="alert">Pendaftaran Anda ditolak. Hubungi Super Admin.</div>
            @elseif (session('account_status') === 'inactive')
                <div class="alert alert-danger" role="alert">Akun tidak aktif. Hubungi Super Admin.</div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('login') }}" class="login-form">
                @csrf
                <div class="login-field">
                    <label for="login-email">Email operasional</label>
                    <div class="login-input-wrap">
                        <span class="login-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        </span>
                        <input id="login-email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" placeholder="nama@pjl.local" required autofocus>
                    </div>
                </div>

                <div class="login-field">
                    <label for="login-password">Kata sandi</label>
                    <div class="login-input-wrap has-trailing">
                        <span class="login-input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="••••••••••••" required>
                        <button type="button" class="login-eye-btn" id="toggle-password" aria-label="Tampilkan kata sandi" aria-pressed="false">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" hidden><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
                        </button>
                    </div>
                </div>

                <div class="login-options-row">
                    <label class="login-remember">
                        <input name="remember" type="checkbox" value="1">
                        <span>Ingat perangkat ini</span>
                    </label>
                    <button type="button" class="login-forgot-link" id="forgot-password-trigger">Lupa kata sandi?</button>
                </div>

                <div class="alert alert-info" id="forgot-password-note" role="status" hidden>
                    Untuk reset kata sandi akun Web (Admin/Mekanik), silakan hubungi <strong>Super Admin PJL</strong> melalui menu Manajemen Pengguna.
                </div>

                <button class="login-submit-btn" type="submit">Masuk ke Dashboard</button>
            </form>
        </div>

        <div class="login-footer">
            <a class="login-register-link" href="{{ route('register') }}">Daftar akun / hubungi admin untuk akses &rsaquo;</a>
        </div>
    </section>

    <aside class="login-visual" aria-label="Armada kontainer CV Putra Jaya Logistik">
        <div class="login-visual-seam" aria-hidden="true"></div>
        <img class="login-visual-photo" src="{{ asset('images/login-port-hero.jpg') }}" alt="Truk kontainer CV Putra Jaya Logistik di terminal pelabuhan">
    </aside>
</main>

<script>
    (function () {
        const toggle = document.getElementById('toggle-password');
        const input = document.getElementById('login-password');
        if (toggle && input) {
            toggle.addEventListener('click', function () {
                const showing = input.type === 'text';
                input.type = showing ? 'password' : 'text';
                toggle.setAttribute('aria-pressed', String(!showing));
                toggle.setAttribute('aria-label', showing ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
                toggle.querySelector('.eye-open').hidden = !showing;
                toggle.querySelector('.eye-closed').hidden = showing;
            });
        }
        const forgot = document.getElementById('forgot-password-trigger');
        const note = document.getElementById('forgot-password-note');
        if (forgot && note) {
            forgot.addEventListener('click', function () {
                note.hidden = !note.hidden;
            });
        }
    })();
</script>
</body>
</html>
