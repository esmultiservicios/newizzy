(() => {
    const selector = 'button[data-password-for]';
    const controls = new Map();
    const announcements = new Map();

    function setVisibility(button, show) {
        const input = document.getElementById(button.dataset.passwordFor);
        if (!input || input.disabled) return;
        const start = input.selectionStart;
        const end = input.selectionEnd;
        const direction = input.selectionDirection;
        input.type = show ? 'text' : 'password';
        if (start !== null && end !== null) input.setSelectionRange(start, end, direction);
        button.setAttribute('aria-pressed', String(show));
        const icon = button.querySelector('.fa-eye, .fa-eye-slash');
        icon?.classList.toggle('fa-eye', !show);
        icon?.classList.toggle('fa-eye-slash', show);
        const label = show ? 'Ocultar contraseña' : 'Mostrar contraseña';
        button.setAttribute('aria-label', label);
        button.title = label + ' (F2 en el campo)';
    }

    function setup() {
        document.querySelectorAll(selector).forEach(button => {
            const input = document.getElementById(button.dataset.passwordFor);
            if (!input) return;
            const scope = input.closest('.modal, dialog') || document.body;
            if (!announcements.has(scope)) {
                const hint = document.createElement('span');
                hint.className = 'sr-only';
                hint.id = 'izzy-password-visibility-help-' + announcements.size;
                hint.textContent = 'Presiona F2 en el campo para mostrar u ocultar la contraseña.';
                const status = document.createElement('span');
                status.className = 'sr-only';
                status.setAttribute('role', 'status');
                scope.append(hint, status);
                announcements.set(scope, {hintId: hint.id, status});
            }
            const {hintId, status} = announcements.get(scope);
            controls.set(input, {button, status});
            const description = input.getAttribute('aria-describedby');
            input.setAttribute('aria-describedby', [description, hintId].filter(Boolean).join(' '));
            input.setAttribute('aria-keyshortcuts', 'F2');
            button.setAttribute('aria-controls', input.id);
            button.tabIndex = -1;
            button.title = 'Mostrar u ocultar contraseña (F2 en el campo)';
            setVisibility(button, input.type !== 'password');
        });

        document.addEventListener('mousedown', event => {
            if (event.target.closest?.(selector)) event.preventDefault();
        });
        document.addEventListener('click', event => {
            const button = event.target.closest?.(selector);
            if (!button) return;
            const input = document.getElementById(button.dataset.passwordFor);
            if (!input || input.disabled) return;
            event.preventDefault();
            setVisibility(button, input.type === 'password');
            input.focus({preventScroll:true});
        });
        document.addEventListener('keydown', event => {
            if (event.key !== 'F2' || event.repeat || event.shiftKey || event.altKey || event.ctrlKey || event.metaKey) return;
            const control = controls.get(event.target);
            if (!control || control.button.disabled || !control.button.getClientRects().length) return;
            const {button, status} = control;
            event.preventDefault();
            const show = event.target.type === 'password';
            setVisibility(button, show);
            status.textContent = show ? 'Contraseña visible.' : 'Contraseña oculta.';
        });
    }

    window.IzzyPasswordVisibility = {
        conceal(container) {
            container?.querySelectorAll(selector).forEach(button => setVisibility(button, false));
        }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setup, {once:true});
    else setup();
})();
