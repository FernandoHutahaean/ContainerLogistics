@extends('layouts.app')

@section('title', $pageTitle ?? 'Operasional')
@section('page-kicker', $pageKicker ?? 'PJL / CONTROL CENTER')
@section('page-title', $pageTitle ?? 'Ringkasan operasional')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <script defer src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
@endpush

@section('content')
    <section class="stats-grid" id="stats-grid" aria-label="Metrik operasional"></section>
    <section class="workspace" id="workspace" aria-live="polite">
        <div class="loading-state"><span class="spinner" aria-hidden="true"></span><p>Menyiapkan ruang kerja operasional...</p></div>
    </section>

    <dialog class="dialog do-dialog" id="do-dialog" aria-labelledby="do-dialog-title">
        <form id="do-form" class="dialog-form">
            <div class="dialog-heading">
                <div><p class="eyebrow">OPERASIONAL / DELIVERY ORDER</p><h2 id="do-dialog-title">Buat Delivery Order</h2><p class="muted">Input data pengiriman, lalu lanjut pilih armada dan supir.</p></div>
                <button type="button" class="icon-button" data-close-dialog aria-label="Tutup dialog">Tutup</button>
            </div>
            <div class="do-form-layout">
                <section class="do-document-panel" aria-labelledby="do-document-title">
                    <div><p class="eyebrow">DOKUMEN PENGIRIM</p><h3 id="do-document-title">DO / Surat Jalan Perusahaan</h3><p class="muted">Unggah PDF atau foto untuk referensi saat mengisi data.</p></div>
                    <label class="do-file-picker">Pilih berkas<input id="do-file-input" name="file_do_perusahaan" type="file" accept="application/pdf,image/jpeg,image/png"></label>
                    <div id="do-file-preview" class="do-file-preview"><span class="preview-mark" aria-hidden="true">PDF<br>JPG<br>PNG</span><p>Pratinjau dokumen tampil di sini.</p></div>
                </section>
                <div class="form-grid do-form-fields">
                    <label class="field-span">Sumber DO<select name="sumber_do" required><option value="perusahaan_pengirim">Perusahaan pengirim</option><option value="internal_pjl">Internal PJL</option></select></label>
                    <label class="field-span">Nomor DO perusahaan<input name="no_do_perusahaan" maxlength="100" placeholder="Nomor referensi pabrik / forwarder"></label>
                    <label class="field-span">Customer<select name="customer_id" id="customer-select" required><option value="">Pilih customer</option></select></label>
                    <p class="form-hint field-span" id="do-customer-empty-hint" hidden>Belum ada customer aktif. Tambahkan data Master Customer sebelum menyimpan Delivery Order.</p>
                    <label>Gudang / Lap<input name="lokasi_pickup_depo" maxlength="200" placeholder="UTC 1 / JICT" required></label>
                    <label>Depo Pengembalian Kontainer<input name="depo_kembali" maxlength="150" placeholder="Kosongkan jika sama dengan depo asal"></label>
                    <label>Alamat Gudang / Lap<input name="origin_address" required></label>
                    <label>Kapal<input name="nama_kapal" maxlength="120" placeholder="Nama kapal"></label>
                    <label>Tanggal tiba<input name="tgl_tiba" type="date"></label>
                    <label>No. B/L<input name="no_bl" maxlength="100"></label>
                    <label>No. AJU<input name="no_aju" maxlength="100"></label>
                    <label class="field-span">Alamat tujuan<input name="destination_address" required></label>
                    <label>Kota / kawasan tujuan<input name="kota_tujuan" maxlength="150" placeholder="Jakarta Utara" required></label>
                    <label>Nomor kontainer<input name="nomor_kontainer" maxlength="11" placeholder="Diisi supir bila belum tersedia" pattern="[A-Za-z]{4}[0-9]{6,7}" autocomplete="off" autocapitalize="characters"><small class="field-hint">Boleh kosong; supir dapat mengisi dari aplikasi.</small></label>
                    <label>Ukuran kontainer<select name="container_size" required><option value="20ft">20 ft</option><option value="40ft" selected>40 ft</option></select></label>
                    <label>Nomor segel<input name="nomor_segel" maxlength="80"></label>
                    <label>Party kontainer<input name="party_kontainer" maxlength="50" placeholder="1X40"></label>
                    <label>Jenis barang / muatan<input name="cargo_type" maxlength="120" required></label>
                    <label>Jumlah kontainer<input name="quantity" type="number" min="1" max="1000" value="1" required></label>
                    <label>Packages<input name="qty_packages" type="number" min="0" step="1"></label>
                    <label>Metric Ton<input name="qty_metric_ton" type="number" min="0" step="0.01"></label>
                    <label>Tanggal kirim<input name="order_date" type="date" required></label>
                    <label>Tarif internal / kontainer (Rp)<input name="unit_price" type="number" min="0" step="1" value="0" required></label>
                    <label>Mulai layanan<input name="planned_start_at" type="datetime-local" required></label>
                    <label>Selesai layanan<input name="planned_end_at" type="datetime-local" required></label>
                    <label class="field-span">Catatan<textarea name="notes" rows="3" placeholder="Catatan operasional tambahan"></textarea></label>
                    <div class="alert alert-danger field-span" id="do-form-error" role="alert" aria-live="polite" hidden></div>
                </div>
            </div>
            <div class="dialog-actions"><button class="button button-quiet" type="button" data-close-dialog>Batal</button><button class="button button-primary" id="do-submit-button" type="submit">Simpan &amp; lanjut tugaskan</button></div>
        </form>
    </dialog>
@endsection

@push('scripts')
    @vite('resources/js/operations.js')
@endpush
