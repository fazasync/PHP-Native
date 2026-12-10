/**
 * SIPERU - small progressive enhancements.
 * - Mobile nav toggle
 * - Confirm before admin status actions
 * - Guard: jam_selesai must be after jam_mulai (client-side hint)
 */
(function () {
  'use strict';

  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.querySelector('[data-nav]');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    // Close nav when a link is clicked (mobile).
    nav.addEventListener('click', function (e) {
      var link = e.target.closest('a');
      if (!link) return;
      nav.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
    });

    // Reset on resize to desktop.
    var mq = window.matchMedia('(min-width: 721px)');
    function handleMq(e) {
      if (e.matches) {
        nav.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
      }
    }
    if (mq.addEventListener) mq.addEventListener('change', handleMq);
    else if (mq.addListener) mq.addListener(handleMq);
  }

  // Confirm destructive/important admin actions.
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-confirm]');
    if (!btn) return;
    var msg = btn.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
    if (!window.confirm(msg)) {
      e.preventDefault();
    }
  });

  // Time range guard on booking form.
  var start = document.getElementById('jam_mulai');
  var end = document.getElementById('jam_selesai');
  function syncTimeMin() {
    if (!start || !end) return;
    if (start.value) {
      end.min = start.value;
    } else {
      end.removeAttribute('min');
    }
    if (start.value && end.value && end.value <= start.value) {
      end.setCustomValidity('Jam selesai harus lebih dari jam mulai.');
    } else {
      end.setCustomValidity('');
    }
  }
  if (start && end) {
    start.addEventListener('change', syncTimeMin);
    end.addEventListener('change', syncTimeMin);
    end.addEventListener('input', syncTimeMin);
    syncTimeMin();
  }

  // Auto-hide success alerts after a short while (non-error).
  var success = document.querySelector('.alert-success');
  if (success) {
    setTimeout(function () {
      success.style.transition = 'opacity 260ms ease, transform 260ms ease';
      success.style.opacity = '0';
      success.style.transform = 'translateY(-4px)';
      setTimeout(function () {
        if (success.parentNode) success.parentNode.removeChild(success);
      }, 280);
    }, 4200);
  }
})();
