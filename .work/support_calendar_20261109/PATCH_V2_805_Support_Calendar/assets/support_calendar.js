/* patch-v2.805-support-calendar */
(() => {
  const form = document.querySelector('[data-sc-form]');
  if (!form) return;
  let dirty = false;
  form.addEventListener('input', () => {
    dirty = true;
    const confirm = form.querySelector('[name="intent"][value="commit"]');
    if (confirm) confirm.disabled = true;
  });
  form.addEventListener('submit', () => { dirty = false; });
  const close = document.querySelector('[data-sc-cancel]');
  document.querySelectorAll('a').forEach(link => link.addEventListener('click', event => {
    if (!dirty) return;
    if (!window.confirm('Discard unsaved calendar changes?')) event.preventDefault();
    else dirty = false;
  }));
  window.addEventListener('beforeunload', event => {
    if (dirty) { event.preventDefault(); event.returnValue = ''; }
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && close) { event.preventDefault(); close.click(); }
  });
  form.querySelector('select, input:not([type="hidden"])')?.focus({ preventScroll: true });
})();
