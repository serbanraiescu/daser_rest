<dialog id="allergen-dialog" class="allergen-dialog" aria-labelledby="allergen-dialog-title">
    <div class="allergen-dialog-panel">
        <div class="allergen-dialog-header">
            <button type="button" class="allergen-close" data-allergen-close lang="ro">Închide <span aria-hidden="true">×</span></button>
        </div>
        <div class="allergen-dialog-content">
            <x-allergen-information title-id="allergen-dialog-title" />
        </div>
    </div>
</dialog>
<script>
    (() => {
        const dialog = document.getElementById('allergen-dialog');
        if (!dialog || typeof dialog.showModal !== 'function') return;

        let trigger = null;
        let pointerStartedOnBackdrop = false;
        const isOutside = event => {
            const rect = dialog.getBoundingClientRect();
            return event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom;
        };

        document.querySelectorAll('[data-allergen-trigger]').forEach(link => {
            link.setAttribute('aria-haspopup', 'dialog');
            link.setAttribute('aria-controls', dialog.id);
        });
        document.addEventListener('click', event => {
            const link = event.target.closest('[data-allergen-trigger]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

            event.preventDefault();
            if (dialog.open) return;

            trigger = link;
            dialog.showModal();
            document.documentElement.classList.add('allergen-dialog-open');
            dialog.querySelector('.allergen-dialog-content').scrollTop = 0;
            dialog.querySelector('.allergen-information').focus({ preventScroll: true });
        });
        dialog.querySelector('[data-allergen-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('pointerdown', event => {
            pointerStartedOnBackdrop = event.target === dialog && isOutside(event);
        });
        dialog.addEventListener('click', event => {
            if (pointerStartedOnBackdrop && event.target === dialog && isOutside(event)) dialog.close();
            pointerStartedOnBackdrop = false;
        });
        dialog.addEventListener('close', () => {
            document.documentElement.classList.remove('allergen-dialog-open');
            trigger?.focus({ preventScroll: true });
        });
    })();
</script>
