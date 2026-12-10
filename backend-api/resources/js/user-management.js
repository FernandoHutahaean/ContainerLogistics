const createDialog = document.querySelector('#user-create-dialog');
const actionDialog = document.querySelector('#user-action-dialog');
const actionForm = document.querySelector('#user-action-form');
const passwordFields = document.querySelector('#user-password-fields');
const passwordInputs = passwordFields?.querySelectorAll('input') || [];

document.querySelector('[data-open-user-create]')?.addEventListener('click', () => createDialog.showModal());
document.querySelectorAll('[data-close-user-dialog]').forEach(button => button.addEventListener('click', () => button.closest('dialog')?.close()));

document.querySelectorAll('[data-user-action]').forEach(button => {
    button.addEventListener('click', () => {
        const action = button.dataset.userAction;
        const passwordReset = action === 'password';
        const activate = button.dataset.active === '0';
        actionForm.action = `${actionDialog.dataset.endpoint}/${button.dataset.userId}/${passwordReset ? 'password' : 'status'}`;
        document.querySelector('#user-action-title').textContent = passwordReset
            ? 'Atur ulang kata sandi'
            : `${activate ? 'Aktifkan' : 'Nonaktifkan'} akun?`;
        document.querySelector('#user-action-copy').textContent = passwordReset
            ? `Kata sandi ${button.dataset.userName} akan diganti. Pengguna diminta membuat kata sandi baru saat masuk.`
            : `${button.dataset.userName} ${activate ? 'dapat kembali menggunakan' : 'akan kehilangan akses ke'} layanan PJL.`;
        document.querySelector('#user-action-active').value = activate ? '1' : '0';
        document.querySelector('#user-action-submit').textContent = passwordReset ? 'Simpan kata sandi' : (activate ? 'Aktifkan akun' : 'Nonaktifkan akun');
        document.querySelector('#user-action-submit').className = `button ${activate || passwordReset ? 'button-primary' : 'button-danger'}`;
        passwordFields.hidden = !passwordReset;
        passwordInputs.forEach(input => { input.required = passwordReset; input.value = ''; });
        actionDialog.showModal();
    });
});

document.querySelectorAll('dialog form').forEach(form => form.addEventListener('submit', () => {
    const submit = form.querySelector('[type="submit"]');
    if (submit) {
        submit.disabled = true;
        submit.textContent = 'Menyimpan...';
    }
}));
