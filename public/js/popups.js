(() => {
    const dialog = document.querySelector('[data-confirm-dialog]');

    if (dialog && typeof dialog.showModal === 'function') {
        setUpConfirmDialog(dialog);
    }

    document.querySelectorAll('[data-toast]').forEach(setUpToast);

    function setUpConfirmDialog(dialog) {
        const title = dialog.querySelector('[data-confirm-dialog-title]');
        const message = dialog.querySelector('[data-confirm-dialog-message]');
        const detail = dialog.querySelector('[data-confirm-dialog-detail]');
        const acceptButton = dialog.querySelector('[data-confirm-dialog-accept]');
        const cancelButton = dialog.querySelector('[data-confirm-dialog-cancel]');
        const defaults = {
            title: title.textContent,
            accept: acceptButton.textContent,
            cancel: cancelButton.textContent,
        };
        let pendingForm = null;
        let pendingSubmitter = null;
        let confirmedForm = null;

        document.addEventListener('submit', event => {
            const form = event.target;

            if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) {
                return;
            }

            if (form === confirmedForm) {
                return;
            }

            event.preventDefault();
            pendingForm = form;
            pendingSubmitter = event.submitter && event.submitter.form === form ? event.submitter : null;

            title.textContent = form.dataset.confirmTitle || defaults.title;
            message.textContent = form.dataset.confirm;
            detail.textContent = form.dataset.confirmDetail || '';
            detail.hidden = !form.dataset.confirmDetail;
            acceptButton.textContent = form.dataset.confirmButton || defaults.accept;
            cancelButton.textContent = form.dataset.confirmCancel || defaults.cancel;
            dialog.dataset.tone = form.dataset.confirmTone === 'primary' ? 'primary' : 'danger';
            dialog.returnValue = '';
            dialog.showModal();
            (dialog.dataset.tone === 'danger' ? cancelButton : acceptButton).focus();
        });

        dialog.addEventListener('close', () => {
            const form = pendingForm;
            const submitter = pendingSubmitter;
            pendingForm = null;
            pendingSubmitter = null;

            if (!form || dialog.returnValue !== 'confirm') {
                return;
            }

            form.classList.add('is-submitting');
            confirmedForm = form;

            if (typeof form.requestSubmit !== 'function') {
                form.submit();
            } else if (submitter) {
                form.requestSubmit(submitter);
            } else {
                form.requestSubmit();
            }

            confirmedForm = null;
        });

        dialog.addEventListener('click', event => {
            if (event.target !== dialog) {
                return;
            }

            const box = dialog.getBoundingClientRect();
            const clickedInside = event.clientX >= box.left && event.clientX <= box.right
                && event.clientY >= box.top && event.clientY <= box.bottom;

            if (!clickedInside) {
                dialog.close();
            }
        });

        window.addEventListener('pageshow', event => {
            if (event.persisted) {
                document.querySelectorAll('form.is-submitting').forEach(form => form.classList.remove('is-submitting'));
            }
        });
    }

    function setUpToast(toast) {
        const closeButton = toast.querySelector('[data-toast-close]');

        if (closeButton) {
            closeButton.hidden = false;
            closeButton.addEventListener('click', () => toast.classList.add('toast--dismissed'));
        }

        toast.addEventListener('animationend', event => {
            if (event.target !== toast || event.animationName !== 'toast-leave') {
                return;
            }

            const hadFocus = toast.contains(document.activeElement);
            toast.remove();

            if (hadFocus) {
                document.getElementById('main-content')?.focus({preventScroll: true});
            }
        });
    }
})();
