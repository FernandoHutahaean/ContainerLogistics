const dialog = document.querySelector('#account-action-dialog');
const form = document.querySelector('#account-action-form');
const rejectionField = document.querySelector('#account-rejection-field');

document.querySelectorAll('[data-account-action]').forEach(button => {
    button.addEventListener('click', () => {
        const action = button.dataset.accountAction;
        form.action = `${dialog.dataset.endpoint}/${button.dataset.accountId}/${action}`;
        document.querySelector('#account-action-title').textContent = action === 'approve' ? 'Setujui akun?' : 'Tolak pendaftaran?';
        document.querySelector('#account-action-copy').textContent = `${button.dataset.accountName} akan ${action === 'approve' ? 'mendapat akses aktif' : 'ditolak'} setelah keputusan disimpan.`;
        document.querySelector('#account-action-submit').textContent = action === 'approve' ? 'Setujui akun' : 'Tolak akun';
        document.querySelector('#account-action-submit').className = `button ${action === 'approve' ? 'button-primary' : 'button-danger'}`;
        rejectionField.hidden = action !== 'reject';
        form.elements.alasan.value = '';
        dialog.showModal();
    });
});

document.querySelectorAll('[data-close-account-dialog]').forEach(button => button.addEventListener('click', () => dialog.close()));
form?.addEventListener('submit', () => {
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    submit.textContent = 'Menyimpan...';
});
