(() => {
  const dropdownSelector = '.lt-switcher__dropdown';

  if (typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function') {
    document.querySelectorAll(dropdownSelector + '[data-ledtranslate-popup]').forEach((fallback) => {
      const summary = fallback.querySelector('summary');
      const list = fallback.querySelector('.lt-switcher__list');
      const dialog = document.createElement('dialog');
      dialog.className = 'lt-switcher__dialog';
      dialog.setAttribute('aria-label', fallback.dataset.title);

      const heading = document.createElement('h2');
      heading.className = 'lt-switcher__dialog-title';
      heading.textContent = fallback.dataset.title;

      const close = document.createElement('button');
      close.type = 'button';
      close.className = 'lt-switcher__dialog-close';
      close.setAttribute('aria-label', fallback.dataset.closeLabel);
      close.textContent = '×';

      const open = document.createElement('button');
      open.type = 'button';
      open.className = 'lt-switcher__trigger lt-switcher__popup-trigger';
      open.setAttribute('aria-label', summary.getAttribute('aria-label'));
      open.setAttribute('aria-haspopup', 'dialog');
      open.append(...summary.childNodes);
      dialog.append(heading, close, list);
      fallback.replaceWith(open, dialog);

      open.addEventListener('click', () => {
        dialog.showModal();
        (list.querySelector('a[aria-current]') || list.querySelector('a') || close).focus();
      });
      close.addEventListener('click', () => dialog.close());
      dialog.addEventListener('close', () => {
        if (open.getClientRects().length) open.focus();
      });
      dialog.addEventListener('click', (event) => {
        if (event.target !== dialog) return;
        const { left, right, top, bottom } = dialog.getBoundingClientRect();
        if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) dialog.close();
      });
    });

    window.matchMedia('(max-width: 600px)').addEventListener('change', () => {
      document.querySelectorAll('.lt-switcher__dialog[open]').forEach((dialog) => {
        if (!dialog.previousElementSibling.getClientRects().length) dialog.close();
      });
    });
  }

  document.addEventListener('click', (event) => {
    document.querySelectorAll(dropdownSelector + '[open]').forEach((dropdown) => {
      if (!dropdown.contains(event.target)) dropdown.open = false;
    });
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const dropdown = event.target.closest?.(dropdownSelector + '[open]');
    if (!dropdown) return;
    event.preventDefault();
    dropdown.open = false;
    dropdown.querySelector('summary')?.focus();
  });
})();
