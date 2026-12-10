/**
 * Todo Produktif - small progressive enhancements
 */
(function () {
  'use strict';

  // Hindari submit ganda
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function () {
      var btn = form.querySelector('button[type="submit"]');
      if (!btn || btn.dataset.submitting === '1') return;
      btn.dataset.submitting = '1';
      window.setTimeout(function () {
        btn.disabled = true;
      }, 0);
    });
  });

  // Sembunyikan alert sukses otomatis
  var success = document.querySelector('.alert-success');
  if (success) {
    window.setTimeout(function () {
      success.style.transition = 'opacity 220ms ease, transform 220ms ease';
      success.style.opacity = '0';
      success.style.transform = 'translateY(-4px)';
      window.setTimeout(function () {
        if (success.parentNode) success.parentNode.removeChild(success);
      }, 240);
    }, 3200);
  }
})();
