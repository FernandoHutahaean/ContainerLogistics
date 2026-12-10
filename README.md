# CV Putra Jaya Logistik

Monorepo aplikasi operasional logistik kontainer: Laravel Web/REST API di `backend-api/` dan aplikasi Flutter Supir di `mobile-app/`.

## Menjalankan Backend Lokal

1. Jalankan MySQL dari XAMPP. Pastikan PHP 8.2+, Composer, Node.js, dan npm tersedia.
2. Dari PowerShell:

```powershell
Set-Location backend-api
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
composer install
php artisan key:generate
```

Atur koneksi database lokal pada `backend-api/.env`, lalu jalankan:

```powershell
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
php artisan serve --host=0.0.0.0 --port=8000
```

`npm run dev` menjalankan Vite dalam mode watch saat mengembangkan Web. Untuk Apache XAMPP, letakkan repo di `htdocs` dan gunakan URL `http://localhost/container-logistics/backend-api/public`.

## Menjalankan Aplikasi Supir

```powershell
Set-Location mobile-app
flutter pub get
flutter run
```

Konfigurasi bawaan emulator Android memakai Apache XAMPP melalui `10.0.2.2`. Bila backend berjalan dengan `php artisan serve`, jalankan:

```powershell
flutter run `
  --dart-define=API_BASE_URL=http://10.0.2.2:8000/api `
  --dart-define=STORAGE_BASE_URL=http://10.0.2.2:8000/storage
```

Untuk ponsel fisik, hubungkan ponsel dan PC ke jaringan yang sama, buka akses firewall, lalu ganti `10.0.2.2` dengan alamat IPv4 PC. Contoh URL Apache XAMPP:

```powershell
flutter run `
  --dart-define=API_BASE_URL=http://192.168.1.10/container-logistics/backend-api/public/api `
  --dart-define=STORAGE_BASE_URL=http://192.168.1.10/container-logistics/backend-api/public/storage
```

Ganti `192.168.1.10` dengan alamat PC lokal. Build rilis wajib memakai endpoint HTTPS dan konfigurasi penandatanganan Android; HTTP hanya untuk pengembangan lokal.

## Pemeriksaan Flutter

```powershell
Set-Location mobile-app
flutter analyze
flutter test
flutter build apk --release
```