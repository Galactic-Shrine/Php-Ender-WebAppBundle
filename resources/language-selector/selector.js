{
  const trigger = document.querySelector('[data-language-open]');
  const dialog = document.getElementById('ender-language-dialog');
  if (trigger && dialog instanceof HTMLDialogElement) {
    trigger.addEventListener('click', () => dialog.showModal());
    dialog.addEventListener('close', () => trigger.focus());
  }
}
