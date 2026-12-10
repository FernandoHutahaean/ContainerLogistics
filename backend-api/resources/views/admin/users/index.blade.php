@extends('layouts.app')

@section('title', 'Manajemen Pengguna')
@section('page-kicker', 'AKSES / USERS')
@section('page-title', 'Manajemen Pengguna')

@section('content')
<section class="approval-wrap user-management">
    <header class="approval-head">
        <div><p class="eyebrow">KONTROL AKSES</p><h2>Pengguna Web & Supir</h2><p class="muted">Akun baru dari halaman ini langsung aktif. Akun supir dibuat melalui Master Supir.</p></div>
        <button class="button button-primary" type="button" data-open-user-create>+ Buat akun operasional</button>
    </header>
    @if (session('user_message'))<div class="approval-message" role="status">{{ session('user_message') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <section class="approval-card">
        <nav class="approval-tabs" aria-label="Filter status akun">
            @foreach ([['all', 'Semua', $counts->sum()], ['active', 'Aktif', $counts['active'] ?? 0], ['pending', 'Menunggu ACC', $counts['pending'] ?? 0], ['rejected', 'Ditolak', $counts['rejected'] ?? 0]] as [$key, $label, $count])
                <a class="approval-tab{{ $status === $key ? ' is-active' : '' }}" href="{{ route('admin.users.index', ['status' => $key]) }}">{{ $label }} <b>{{ $count }}</b></a>
            @endforeach
        </nav>
        @if ($users->isEmpty())
            <div class="empty-state"><span class="empty-mark">PJL</span><strong>Tidak ada akun pada status ini</strong><p>Pengguna baru akan muncul di sini sesuai status persetujuannya.</p></div>
        @else
            <div class="table-panel">
                <div class="table-scroll"><table>
                    <thead><tr><th>Pengguna</th><th>Role</th><th>Kontak</th><th>Status akun</th><th>Terdaftar</th><th>Tindakan</th></tr></thead>
                    <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td data-label="Pengguna"><strong class="cell-strong">{{ $user->name }}</strong><small class="cell-muted">{{ $user->email }}</small></td>
                            <td data-label="Role">{{ ['admin' => 'Admin Operasional', 'mekanik' => 'Mekanik', 'supir' => 'Supir'][$user->role] ?? $user->role }}</td>
                            <td data-label="Kontak">{{ $user->no_hp ?: $user->driver?->phone ?: '—' }}</td>
                            <td data-label="Status akun"><span class="status-badge status-{{ $user->status }}">{{ strtoupper($user->status) }}{{ $user->status === 'active' && ! $user->is_active ? ' · NONAKTIF' : '' }}</span></td>
                            <td data-label="Terdaftar">{{ $user->created_at?->timezone(config('company.timezone'))->format('d M Y') ?: '—' }}</td>
                            <td data-label="Tindakan">
                                @if ($user->status === 'active')
                                    <div class="account-actions">
                                        <button class="button button-small button-quiet" type="button" data-user-action="password" data-user-id="{{ $user->id }}" data-user-name="{{ $user->name }}">Reset kata sandi</button>
                                        <button class="button button-small {{ $user->is_active ? 'button-danger' : 'button-primary' }}" type="button" data-user-action="status" data-user-id="{{ $user->id }}" data-user-name="{{ $user->name }}" data-active="{{ $user->is_active ? '1' : '0' }}">{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </div>
                                @elseif ($user->status === 'pending')
                                    <a class="button button-small button-primary" href="{{ route('admin.accounts.pending') }}">Tinjau akun</a>
                                @else
                                    <span class="cell-muted">Tidak ada tindakan</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <div class="pagination">{{ $users->links() }}</div>
            </div>
        @endif
    </section>
</section>

<dialog class="dialog" id="user-create-dialog">
    <form class="dialog-form" method="post" action="{{ route('admin.users.store') }}">
        @csrf
        <div class="dialog-heading"><div><p class="eyebrow">PENGGUNA / AKUN BARU</p><h2>Buat akun operasional</h2><p class="muted">Status langsung aktif dan perubahan kata sandi diwajibkan saat login pertama.</p></div><button class="icon-button" type="button" data-close-user-dialog aria-label="Tutup">×</button></div>
        <div class="form-grid">
            <label>Nama lengkap<input name="name" maxlength="150" required></label>
            <label>Email<input name="email" type="email" maxlength="150" required></label>
            <label>Nomor HP<input name="no_hp" maxlength="20" required></label>
            <label>Role<select name="role" required><option value="admin">Admin Operasional</option><option value="mekanik">Mekanik</option></select></label>
            <label>Kata sandi awal<input name="password" type="password" minlength="12" autocomplete="new-password" required></label>
            <label>Konfirmasi kata sandi<input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
        </div>
        <div class="dialog-actions"><button class="button button-quiet" type="button" data-close-user-dialog>Batal</button><button class="button button-primary" type="submit">Buat akun aktif</button></div>
    </form>
</dialog>
<dialog class="dialog" id="user-action-dialog" data-endpoint="{{ url('/admin/users') }}">
    <form class="dialog-form" id="user-action-form" method="post">
        @csrf
        <input type="hidden" name="_method" value="PATCH">
        <input type="hidden" name="is_active" id="user-action-active">
        <div class="dialog-heading"><div><p class="eyebrow">PENGGUNA / KEAMANAN</p><h2 id="user-action-title">Kelola akun</h2><p class="muted" id="user-action-copy"></p></div><button class="icon-button" type="button" data-close-user-dialog aria-label="Tutup">×</button></div>
        <div class="form-grid" id="user-password-fields" hidden>
            <label>Kata sandi baru<input name="password" type="password" minlength="12" autocomplete="new-password"></label>
            <label>Konfirmasi kata sandi<input name="password_confirmation" type="password" minlength="12" autocomplete="new-password"></label>
        </div>
        <div class="dialog-actions"><button class="button button-quiet" type="button" data-close-user-dialog>Batal</button><button class="button button-primary" id="user-action-submit" type="submit">Simpan</button></div>
    </form>
</dialog>
@endsection

@push('scripts')
    @vite('resources/js/user-management.js')
@endpush
