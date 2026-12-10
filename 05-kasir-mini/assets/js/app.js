(() => {
    'use strict';

    const rupiahFmt = new Intl.NumberFormat('id-ID');
    const rupiah = (n) => 'Rp ' + rupiahFmt.format(Math.max(0, Math.round(n)));

    document.querySelectorAll('[data-pos]').forEach((form) => {
        const rows = Array.from(form.querySelectorAll('[data-row]'));
        const totalEl = form.querySelector('[data-total]');
        const countEl = form.querySelector('[data-count]');
        const changeEl = form.querySelector('[data-change]');
        const bayar = form.querySelector('[data-bayar]');
        let prevTotal = 0;

        const hitung = () => {
            let total = 0;
            let count = 0;

            rows.forEach((row) => {
                const input = row.querySelector('.pos-row__qty');
                const max = parseInt(input.max, 10) || 0;
                let qty = parseInt(input.value, 10);
                if (!Number.isFinite(qty) || qty < 0) qty = 0;
                if (qty > max) {
                    qty = max;
                    input.value = max ? String(max) : '';
                }

                const sub = qty * (parseInt(input.dataset.price, 10) || 0);
                row.querySelector('[data-line]').textContent = rupiah(sub);
                row.classList.toggle('is-filled', qty > 0);

                total += sub;
                count += qty;
            });

            totalEl.textContent = rupiah(total);
            countEl.textContent = count + ' item';

            // Isi uang diterima otomatis selama kasir belum mengetik nominal lain.
            if (bayar.value === '' || parseInt(bayar.value, 10) === prevTotal) {
                bayar.value = total > 0 ? String(total) : '';
            }
            prevTotal = total;

            const dibayar = parseInt(bayar.value, 10) || 0;
            changeEl.textContent = rupiah(dibayar - total);
            changeEl.classList.toggle('is-short', dibayar > 0 && dibayar < total);
        };

        rows.forEach((row) => {
            row.querySelector('.pos-row__qty').addEventListener('input', hitung);
        });
        bayar.addEventListener('input', hitung);
        hitung();
    });

    // Pencarian produk di layar kasir.
    const filter = document.querySelector('[data-filter]');
    if (filter) {
        filter.addEventListener('input', () => {
            const q = filter.value.trim().toLowerCase();
            document.querySelectorAll('[data-row]').forEach((row) => {
                row.hidden = q !== '' && !row.textContent.toLowerCase().includes(q);
            });
        });
    }

    // Konfirmasi hapus.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm || 'Lanjutkan?')) {
                event.preventDefault();
            }
        });
    });

    // Cetak struk.
    document.querySelectorAll('[data-print]').forEach((btn) => {
        btn.addEventListener('click', () => window.print());
    });
})();
