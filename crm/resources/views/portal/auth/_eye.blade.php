{{-- Show / hide a password field: any button with data-cp-eye="<input id>". --}}
<script>
    document.querySelectorAll('[data-cp-eye]').forEach((button) => {
        const input = document.getElementById(button.dataset.cpEye);
        if (!input) return;
        button.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });
</script>
