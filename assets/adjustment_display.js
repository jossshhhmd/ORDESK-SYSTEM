/* V2.473: Record display uses existing values; no request or aggregation. */
(function () {
  'use strict';
  const modes = new Set(['total', 'percent', 'both']);
  const storageKey = 'ordesk.adjustment.recordDisplay.v2.473';
  let mode = 'total';
  try {
    const saved = window.sessionStorage.getItem(storageKey);
    if (modes.has(saved)) mode = saved;
  } catch (_) { /* Display still works when browser storage is unavailable. */ }
  function dashboard() { return document.getElementById('adjustmentDashboardContent'); }
  function render() {
    const root = dashboard();
    if (!root) return;
    root.dataset.recordDisplay = mode;
    root.querySelectorAll('[data-adjustment-record-value]').forEach(value => {
      const total = value.dataset.total;
      const percent = value.dataset.percent;
      value.textContent = mode === 'percent' ? percent : mode === 'both' ? total + ' (' + percent + ')' : total;
    });
    root.querySelectorAll('[data-adjustment-display-mode]').forEach(button => {
      const active = button.dataset.adjustmentDisplayMode === mode;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }
  const root = dashboard();
  if (!root) return;
  document.addEventListener('click', event => {
    const button = event.target.closest ? event.target.closest('[data-adjustment-display-mode]') : null;
    const current = dashboard();
    if (!button || !current || !current.contains(button) || !modes.has(button.dataset.adjustmentDisplayMode)) return;
    mode = button.dataset.adjustmentDisplayMode;
    try { window.sessionStorage.setItem(storageKey, mode); } catch (_) {}
    render();
  });
  // Shared tab navigation replaces this root; preserve the choice on the new content.
  if (window.MutationObserver && root.parentElement) {
    const observer = new window.MutationObserver(changes => {
      if (changes.some(change => Array.from(change.addedNodes).some(node => node.id === 'adjustmentDashboardContent'))) render();
    });
    observer.observe(root.parentElement, { childList: true });
  }
  render();
}());
