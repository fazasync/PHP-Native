'use strict';

// Konfirmasi sebelum aksi destruktif.
document.addEventListener('submit', function (event) {
    const form = event.target.closest('.js-confirm');
    if (!form) return;
    const message = form.dataset.message || 'Yakin ingin melanjutkan?';
    if (!window.confirm(message)) {
        event.preventDefault();
    }
});

// Info stok pada form transaksi.
(function () {
    const select = document.getElementById('item_id');
    if (!select) return;

    const info = document.getElementById('stok-info');
    const satuanLabel = document.getElementById('satuan-label');
    const qty = document.getElementById('quantity');
    const typeRadios = document.querySelectorAll('input[name="type"]');

    function tipe() {
        const checked = document.querySelector('input[name="type"]:checked');
        return checked ? checked.value : 'masuk';
    }

    function update() {
        const option = select.options[select.selectedIndex];
        const stok = option ? parseInt(option.dataset.stok, 10) : NaN;
        const satuan = option ? option.dataset.satuan : '';

        if (!option || !option.value || isNaN(stok)) {
            if (info) info.textContent = 'Pilih barang untuk melihat stok saat ini.';
            if (satuanLabel) satuanLabel.textContent = 'satuan';
            if (qty) qty.removeAttribute('max');
            return;
        }

        if (info) {
            info.innerHTML = 'Stok saat ini: <strong class="mono">' + stok.toLocaleString('id-ID') + '</strong> ' + satuan;
        }
        if (satuanLabel) satuanLabel.textContent = satuan;

        if (qty) {
            if (tipe() === 'keluar') {
                qty.max = String(stok);
            } else {
                qty.removeAttribute('max');
            }
        }
    }

    select.addEventListener('change', update);
    typeRadios.forEach(function (radio) { radio.addEventListener('change', update); });
    update();
})();
