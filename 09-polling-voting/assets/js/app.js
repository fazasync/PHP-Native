// Polling — interaksi kecil, tanpa dependency.
(function () {
    'use strict';

    // Tambah kolom opsi jawaban pada form admin (maks 8).
    const addBtn = document.getElementById('add-option');
    const fields = document.getElementById('option-fields');

    if (addBtn && fields) {
        addBtn.addEventListener('click', function () {
            const count = fields.querySelectorAll('input[name="options[]"]').length;
            if (count >= 8) {
                addBtn.disabled = true;
                addBtn.textContent = 'Maksimal 8 opsi';
                return;
            }
            const input = document.createElement('input');
            input.type = 'text';
            input.name = 'options[]';
            input.maxLength = 120;
            input.placeholder = 'Opsi jawaban';
            fields.appendChild(input);
            input.focus();
            if (fields.querySelectorAll('input[name="options[]"]').length >= 8) {
                addBtn.disabled = true;
                addBtn.textContent = 'Maksimal 8 opsi';
            }
        });
    }

    // Cegah submit vote ganda saat tombol diklik berkali-kali.
    document.querySelectorAll('.vote-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            const btn = form.querySelector('button[type="submit"]');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Mengirim…';
            }
        });
    });
})();
