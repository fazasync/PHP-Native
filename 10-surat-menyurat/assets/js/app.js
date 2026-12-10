/**
 * Arsip Surat - perilaku UI kecil
 * - konfirmasi hapus
 * - pratinjau nama/ukuran lampiran terpilih
 */
(function () {
  'use strict';

  // Konfirmasi hapus surat
  document.addEventListener('submit', function (event) {
    var form = event.target.closest('.js-confirm-delete');
    if (!form) return;
    var name = form.getAttribute('data-name') || 'surat ini';
    var ok = window.confirm(
      'Hapus arsip "' + name + '"?\n\nSurat dan seluruh lampirannya akan dihapus permanen.'
    );
    if (!ok) {
      event.preventDefault();
    }
  });

  // Pratinjau lampiran
  var input = document.getElementById('lampiran');
  var preview = document.getElementById('file-preview');
  if (input && preview) {
    input.addEventListener('change', function () {
      preview.innerHTML = '';
      var files = Array.prototype.slice.call(input.files || []);
      if (!files.length) return;

      var max = 2 * 1024 * 1024;
      files.forEach(function (file) {
        var chip = document.createElement('span');
        chip.className = 'file-chip';
        var sizeKb = Math.max(1, Math.round(file.size / 1024));
        var label = file.name + ' (' + sizeKb + ' KB)';
        if (file.size > max) {
          label += ' — melebihi 2 MB';
          chip.style.borderColor = '#e7caca';
          chip.style.background = '#fbf2f2';
          chip.style.color = '#8a2f2f';
        }
        chip.textContent = label;
        preview.appendChild(chip);
      });
    });
  }
})();
