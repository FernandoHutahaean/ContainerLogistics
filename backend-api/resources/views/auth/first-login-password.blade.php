<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon-pjl.svg') }}">
    <title>Ganti Kata Sandi | {{ config('company.name') }}</title>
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
            <h1>Ganti Kata Sandi</h1>
            <p class="login-subtitle">Kata sandi awal wajib diganti sebelum membuka dashboard</p>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('password.first-login.update') }}" class="login-form">
                @csrf
                <div class="login-field">
                    <label for="cur-pass">Kata sandi saat ini</label>
                    <input id="cur-pass" name="current_password" type="password" autocomplete="current-password" required>
                </div>
                <div class="login-field">
                    <label for="new-pass">Kata sandi baru (min. 12 karakter)</label>
                    <input id="new-pass" name="password" type="password" minlength="12" autocomplete="new-password" required>
                </div>
                <div class="login-field">
                    <label for="new-pass2">Konfirmasi kata sandi baru</label>
                    <input id="new-pass2" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required>
                </div>
                <button class="login-submit-btn" type="submit">Simpan Kata Sandi Baru</button>
            </form>
        </div>

        <div class="login-footer">
            <form method="post" action="{{ route('logout') }}">@csrf<button class="login-forgot-link" type="submit">Keluar dari akun &rsaquo;</button></form>
        </div>
    </section>

    <aside class="login-visual" aria-label="Armada kontainer CV Putra Jaya Logistik">
        <div class="login-visual-seam" aria-hidden="true"></div>
        <img class="login-visual-photo" src="{{ asset('images/login-port-hero.jpg') }}" alt="Truk kontainer CV Putra Jaya Logistik di terminal pelabuhan">
    </aside>
</main>
</body>
</html>
