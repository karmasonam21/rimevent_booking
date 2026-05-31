(function () {
    function setState(button, input, visible) {
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', visible ? 'true' : 'false');

        var icon = button.querySelector('i');
        if (!icon) return;
        icon.classList.toggle('bi-eye', !visible);
        icon.classList.toggle('bi-eye-slash', visible);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
            var field = button.closest('.password-field');
            var input = field ? field.querySelector('input') : null;
            if (!input) return;

            setState(button, input, input.type === 'text');
            button.addEventListener('click', function () {
                setState(button, input, input.type !== 'text');
            });
        });
    });
})();
