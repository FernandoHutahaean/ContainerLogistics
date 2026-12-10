@extends('layouts.app')

@section('title', 'Persetujuan Akun')
@section('page-kicker', 'AKSES / APPROVALS')
@section('page-title', 'Persetujuan Akun')

@section('content')
<section class="approval-wrap">
    <header class="approval-head">
        <div><p class="eyebrow">KONTROL AKSES</p><h2>Permintaan akun</h2><p class="muted">Hanya Super Admin dapat mengaktifkan atau menolak akun baru.</p></div>
        <a class="button button-quiet" href="{{ route('admin.users.index') }}">Manajemen Pengguna <span aria-hidden="true">→</span></a>
    </header>
    @if (session('approval_message'))<div class="approval-message" role="status">{{ session('approval_message') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <section class="approval-card">
        <nav class="approval-tabs" aria-label="Filter status akun">
            @foreach ([['pending', 'Menunggu', $pendingCount], ['active', 'Disetujui', $activeCount], ['rejected', 'Ditolak', $rejectedCount], ['all', 'Semua', $pendingCount + $activeCount + $rejectedCount]] as [$key, $label, $count])
                <a class="approval-tab{{ $status === $key ? ' is-active' : '' }}" href="{{ route('admin.accounts.pending', ['status' => $key]) }}">{{ $label }} @if ($key === 'pending' || $count > 0)<b>{{ $count }}</b>@endif</a>
            @endforeach
        </nav>
        @if ($accounts->isEmpty())
            <div class="empty-state"><span class="empty-mark">PJL</span><strong>{{ $status === 'pending' ? 'Semua permintaan sudah ditinjau' : 'Tidak ada akun pada filter ini' }}</strong><p>Permintaan pendaftaran baru berstatus pending akan muncul di halaman ini.</p></div>
        @else
            <div class="table-panel">
                <div class="table-scroll"><table>
                    <thead><tr><th>Nama & Email</th><th>Role</th><th>Nomor HP</th><th>Tanggal daftar</th><th>Status</th><th>Tindakan</th></tr></thead>
                    <tbody>
                    @foreach ($accounts as $account)
                        <tr>
                            <td data-label="Nama & Email"><strong class="cell-strong">{{ $account->name }}</strong><small class="cell-muted">{{ $account->email }}</small></td>
                            <td data-label="Role">{{ ['admin' => 'Admin Operasional', 'mekanik' => 'Mekanik', 'supir' => 'Supir'][$account->role] ?? $account->role }}</td>
                            <td data-label="Nomor HP">{{ $account->no_hp ?: 'Belum diisi' }}</td>
                            <td data-label="Tanggal daftar">{{ $account->created_at?->timezone(config('company.timezone'))->format('d M Y, H:i') ?: '—' }}</td>
                            <td data-label="Status"><span class="status-badge status-{{ $account->status }}">{{ strtoupper($account->status) }}</span></td>
                            <td data-label="Tindakan">
                                @if ($account->status === 'pending')
                                    <div class="approval-actions">
                                        <button type="button" class="button button-small button-primary" data-account-action="approve" data-account-id="{{ $account->id }}" data-account-name="{{ $account->name }}">Setujui</button>
                                        <button type="button" class="button button-small button-danger" data-account-action="reject" data-account-id="{{ $account->id }}" data-account-name="{{ $account->name }}">Tolak</button>
                                    </div>
                                @else
                                    <span class="cell-muted">Sudah ditinjau</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <div class="pagination">{{ $accounts->links() }}</div>
            </div>
        @endif
    </section>
</section>

<dialog class="dialog" id="account-action-dialog" data-endpoint="{{ url('/admin/accounts') }}">
    <form class="dialog-form" id="account-action-form" method="post">
        @csrf
        <div class="dialog-heading"><div><p class="eyebrow">AKSES / KEPUTUSAN</p><h2 id="account-action-title">Tinjau akun</h2><p class="muted" id="account-action-copy"></p></div><button class="icon-button" type="button" data-close-account-dialog aria-label="Tutup">×</button></div>
        <label class="form-field" id="account-rejection-field" hidden>Alasan penolakan (opsional)<textarea name="alasan" rows="4" maxlength="2000" placeholder="Jelaskan informasi yang perlu diperbaiki"></textarea></label>
        <div class="dialog-actions"><button class="button button-quiet" type="button" data-close-account-dialog>Batal</button><button class="button button-primary" id="account-action-submit" type="submit">Konfirmasi</button></div>
    </form>
</dialog>
@endsection

@push('scripts')
    @vite('resources/js/account-approval.js')
@endpush
