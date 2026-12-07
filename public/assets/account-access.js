document.querySelectorAll('.auth-password-toggle').forEach((button) => {
    const field = document.getElementById(button.getAttribute('aria-controls'));
    const label = field.labels[0].textContent.trim().toLowerCase();

    button.hidden = false;
    button.addEventListener('click', () => {
        const show = field.type === 'password';
        field.type = show ? 'text' : 'password';
        button.textContent = (show ? 'Hide ' : 'Show ') + label;
    });
});

document.getElementById('auth-error')?.focus();
