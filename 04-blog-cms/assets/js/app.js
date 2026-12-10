/* Rembulan — interaksi kecil, tanpa dependensi. */
(function () {
  'use strict';

  // Konfirmasi untuk aksi destruktif (hapus tulisan).
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    var message = form.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });

  // Auto-slug dari judul; berhenti begitu pengguna menyunting slug manual.
  var title = document.getElementById('title');
  var slug = document.getElementById('slug');

  if (title && slug) {
    var slugTouched = slug.value.trim() !== '';

    slug.addEventListener('input', function () {
      slugTouched = true;
    });

    title.addEventListener('input', function () {
      if (slugTouched) return;
      slug.value = title.value
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    });
  }

  // Cegah kehilangan naskah saat menutup editor yang sudah diubah.
  var editor = document.querySelector('.form--editor');
  if (editor) {
    var dirty = false;
    editor.addEventListener('input', function () { dirty = true; });
    editor.addEventListener('submit', function () { dirty = false; });

    window.addEventListener('beforeunload', function (event) {
      if (!dirty) return;
      event.preventDefault();
      event.returnValue = '';
    });
  }
})();
