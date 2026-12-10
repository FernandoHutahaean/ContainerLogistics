<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon-pjl.svg') }}">
    <title>Daftar Akun | {{ config('company.name') }}</title>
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
            <h1>Daftar Akun</h1>
            <p class="login-subtitle">Akun baru aktif setelah disetujui Super Admin</p>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('register') }}" class="login-form login-form-compact">
                @csrf
                <div class="login-field">
                    <label for="reg-name">Nama lengkap</label>
                    <input id="reg-name" name="name" maxlength="150" value="{{ old('name') }}" required>
                </div>
                <div class="login-field">
                    <label for="reg-email">Email operasional</label>
                    <input id="reg-email" name="email" type="email" maxlength="150" value="{{ old('email') }}" required>
                </div>
                <div class="login-field-pair">
                    <div class="login-field">
                        <label for="reg-phone">Nomor HP</label>
                        <input id="reg-phone" name="no_hp" maxlength="20" value="{{ old('no_hp') }}" required>
                    </div>
                    <div class="login-field">
                        <label for="reg-role">Peran</label>
                        <select id="reg-role" name="role" required>
                            <option value="admin" @selected(old('role', 'admin') === 'admin')>Admin Operasional</option>
                            <option value="mekanik" @selected(old('role') === 'mekanik')>Mekanik</option>
                        </select>
                    </div>
                </div>
                <div class="login-field-pair">
                    <div class="login-field">
                        <label for="reg-pass">Kata sandi</label>
                        <input id="reg-pass" name="password" type="password" minlength="8" required>
                    </div>
                    <div class="login-field">
                        <label for="reg-pass2">Konfirmasi sandi</label>
                        <input id="reg-pass2" name="password_confirmation" type="password" minlength="8" required>
                    </div>
                </div>
                <button class="login-submit-btn" type="submit">Kirim Pendaftaran</button>
            </form>
        </div>

        <div class="login-footer">
            <a class="login-register-link" href="{{ route('login') }}">&lsaquo; Kembali ke halaman masuk</a>
        </div>
    </section>

    <aside class="login-visual" aria-label="Armada kontainer CV Putra Jaya Logistik">
        <div class="login-visual-seam" aria-hidden="true"></div>
        <img class="login-visual-photo" src="{{ asset('images/login-port-hero.jpg') }}" alt="Truk kontainer CV Putra Jaya Logistik di terminal pelabuhan">
    </aside>
</main>
</body>
</html>
