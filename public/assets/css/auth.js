/* Urbahan · sign-in and registration helpers. Progressive enhancement only:
   the forms work without this file, and the server still validates everything. */
(function () {
  'use strict';

  // Show / hide password
  document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    var input = document.getElementById(btn.getAttribute('aria-controls'));
    if (!input) return;
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  // Password strength (guidance only; the real rule is checked on the server)
  var pw = document.querySelector('[data-strength-input]');
  var meter = document.querySelector('[data-strength]');
  var hint = document.querySelector('[data-strength-hint]');
  var labels = ['Use at least 8 characters.', 'Weak. Add more characters.', 'Fair. Mix letters and numbers.', 'Good.', 'Strong.'];
  function score(v) {
    if (!v) return 0;
    var s = 0;
    if (v.length >= 8) s++;
    if (v.length >= 12) s++;
    if (/[a-z]/.test(v) && /[A-Z]/.test(v) && /\d/.test(v)) s++;
    if (/[^A-Za-z0-9]/.test(v) && v.length >= 8) s++;
    return Math.max(v.length < 8 ? 0 : 1, s);
  }
  if (pw && meter) {
    pw.addEventListener('input', function () {
      var l = score(pw.value);
      if (pw.value && pw.value.length < 8) l = 0;
      meter.setAttribute('data-l', String(l));
      if (hint) hint.textContent = pw.value ? labels[l] : labels[0];
    });
  }

  // Confirm password match
  var confirm = document.querySelector('[data-confirm-input]');
  var match = document.querySelector('[data-match]');
  if (pw && confirm && match) {
    var check = function () {
      if (!confirm.value) { match.textContent = ''; match.classList.remove('ok'); return; }
      var ok = confirm.value === pw.value;
      match.textContent = ok ? 'Passwords match.' : 'Passwords do not match yet.';
      match.classList.toggle('ok', ok);
    };
    confirm.addEventListener('input', check);
    pw.addEventListener('input', check);
  }

  // Block double submits and show progress
  document.querySelectorAll('form[data-auth]').forEach(function (form) {
    var btn = form.querySelector('button[type="submit"]');
    if (!btn) return;
    var label = btn.querySelector('[data-label]');
    var original = label ? label.textContent : '';
    form.addEventListener('submit', function (e) {
      if (form.getAttribute('data-busy') === '1') { e.preventDefault(); return; }
      form.setAttribute('data-busy', '1');
      btn.setAttribute('aria-busy', 'true');
      if (label && btn.getAttribute('data-busy-label')) label.textContent = btn.getAttribute('data-busy-label');
    });
    // Back/forward cache: restore the button when the page is shown again
    window.addEventListener('pageshow', function () {
      form.removeAttribute('data-busy');
      btn.removeAttribute('aria-busy');
      if (label) label.textContent = original;
    });
  });
})();