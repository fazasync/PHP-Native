(() => {
    const dialog = document.getElementById('register-dialog');
    const select = document.getElementById('event-select');
    const note = document.getElementById('quota-note');
    const submit = document.querySelector('[data-submit]');

    const updateQuotaNote = () => {
        if (!select || !note) return;
        const option = select.options[select.selectedIndex];
        const left = option ? option.dataset.left : undefined;

        if (!option || !option.value) {
            note.textContent = 'Pilih event untuk melihat sisa kuota.';
            note.classList.remove('is-warn');
            if (submit) submit.disabled = false;
            return;
        }

        if (left === '0') {
            note.textContent = 'Kuota event ini sudah penuh. Silakan pilih event lain.';
            note.classList.add('is-warn');
            if (submit) submit.disabled = true;
            return;
        }

        note.textContent = 'Sisa kuota: ' + left + ' kursi. Kode tiket akan dibuat setelah formulir dikirim.';
        note.classList.remove('is-warn');
        if (submit) submit.disabled = false;
    };

    const openDialog = (eventId) => {
        if (!dialog) return;
        if (select && eventId) {
            select.value = String(eventId);
        }
        updateQuotaNote();

        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
        } else {
            // Fallback: tampilkan sebagai overlay sederhana.
            dialog.setAttribute('open', '');
            dialog.classList.add('dialog-fallback');
            document.body.style.overflow = 'hidden';
        }
    };

    const closeDialog = () => {
        if (!dialog) return;
        if (typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
            dialog.classList.remove('dialog-fallback');
            document.body.style.overflow = '';
        }
    };

    document.querySelectorAll('[data-register]').forEach((button) => {
        button.addEventListener('click', () => {
            if (button.disabled) return;
            openDialog(button.dataset.event || '');
        });
    });

    document.querySelectorAll('[data-close]').forEach((button) => {
        button.addEventListener('click', closeDialog);
    });

    // Klik area backdrop (di luar form) menutup dialog.
    if (dialog) {
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) closeDialog();
        });

        // Server merender <dialog open> saat validasi gagal: naikkan ke modal.
        if (dialog.hasAttribute('open') && typeof dialog.showModal === 'function') {
            dialog.removeAttribute('open');
            dialog.showModal();
        } else if (dialog.hasAttribute('open') && typeof dialog.showModal !== 'function') {
            dialog.classList.add('dialog-fallback');
            document.body.style.overflow = 'hidden';
        }
    }

    if (select) {
        select.addEventListener('change', updateQuotaNote);
        updateQuotaNote();
    }

    const printButton = document.querySelector('[data-print]');
    if (printButton) {
        printButton.addEventListener('click', () => window.print());
    }
})();
