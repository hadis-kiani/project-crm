// Vet Clinic CRM frontend helpers: modal dialogs, photo preview.
// Animations deliberately minimal (shared hosting, no build step).
(function () {
  function openModal(id) {
    var el = document.getElementById(id);
    if (!el) return;
    if (typeof el.showModal === 'function') { if (!el.open) el.showModal(); }
    else { el.setAttribute('open', ''); }
  }
  function closeModal(el) {
    if (!el) return;
    if (typeof el.close === 'function') el.close();
    else el.removeAttribute('open');
  }

  document.addEventListener('click', function (ev) {
    var opener = ev.target.closest('[data-open-modal]');
    if (opener) { openModal(opener.getAttribute('data-open-modal')); return; }
    var closer = ev.target.closest('[data-close-modal]');
    if (closer) {
      var dialog = closer.closest('dialog');
      closeModal(dialog);
    }
  });

  // Close on backdrop click
  document.addEventListener('click', function (ev) {
    if (ev.target && ev.target.tagName === 'DIALOG') closeModal(ev.target);
  });

  // Photo preview on file pick
  document.addEventListener('change', function (ev) {
    var input = ev.target.closest('[data-photo-input]');
    if (!input || !input.files || !input.files[0]) return;
    var dialog = input.closest('dialog');
    if (!dialog) return;
    var preview = dialog.querySelector('[data-photo-preview]');
    if (!preview) return;
    var url = URL.createObjectURL(input.files[0]);
    preview.src = url;
    preview.hidden = false;
  });
})();
