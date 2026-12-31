/* V2.460: Replace only dashboard content. Every visit makes an authorized GET. */
(function () {
  'use strict';
  const nav = document.getElementById('adjustmentWorkspaceTabs');
  const form = document.getElementById('adjustmentDashboardFilters');
  if (!nav || !form || !window.fetch || !window.AbortController || !window.history.pushState) return;
  const workspaces = new Set(['overview', 'trends', 'location_company', 'analysis', 'management']);
  const status = document.createElement('div');
  status.setAttribute('role', 'status');
  status.setAttribute('aria-live', 'polite');
  status.style.cssText = 'padding:8px 14px;font-size:12px;color:#27518d';
  status.hidden = true;
  nav.after(status);
  let dirty = false;
  let running = false;
  let queued = null;
  let navigatingAway = false;
  form.addEventListener('input', () => { dirty = true; });
  form.addEventListener('change', () => { dirty = true; });
  form.addEventListener('submit', () => { navigatingAway = true; });
  window.addEventListener('pagehide', () => { navigatingAway = true; });
  // Back/Forward reloads the selected URL so access and freshness are checked.
  window.addEventListener('popstate', () => { navigatingAway = true; window.location.reload(); });
  function content() { return document.getElementById('adjustmentDashboardContent'); }
  function busy(on, label) {
    const current = content();
    if (current) {
      current.setAttribute('aria-busy', on ? 'true' : 'false');
      current.style.opacity = on ? '0.55' : '';
    }
    status.hidden = !on;
    status.textContent = on ? 'Loading ' + label + '…' : '';
  }
  function target(link) {
    const url = new URL(link.href, window.location.href);
    const here = new URL(window.location.href);
    const workspace = url.searchParams.get('workspace');
    const page = path => path.replace(/\.php$/, '');
    if (url.origin !== here.origin || page(url.pathname) !== page(here.pathname)
      || url.searchParams.get('view') !== 'dashboard' || url.searchParams.has('export')
      || url.searchParams.has('ajax') || !/^(?:20\d{2}|2100)$/.test(url.searchParams.get('year') || '')
      || !workspaces.has(workspace)) return null;
    return { url, workspace, label: link.textContent.trim() };
  }
  function commit(selection, payload) {
    if (payload.patch !== 'V2.460' || payload.workspace !== selection.workspace
      || typeof payload.html !== 'string' || typeof payload.publication !== 'string') throw new Error('Invalid tab response');
    const template = document.createElement('template');
    template.innerHTML = payload.html.trim();
    const replacement = template.content.firstElementChild;
    if (template.content.children.length !== 1 || !replacement
      || replacement.id !== 'adjustmentDashboardContent'
      || replacement.dataset.workspace !== selection.workspace
      || replacement.querySelector('script')) throw new Error('Invalid tab content');
    const current = content();
    if (!current) throw new Error('Missing dashboard');
    current.replaceWith(replacement);
    const notice = document.getElementById('adjustmentPublicationNotice');
    if (notice) notice.innerHTML = payload.publication;
    nav.querySelectorAll('a.workspace-tab').forEach(link => {
      const active = new URL(link.href, window.location.href).searchParams.get('workspace') === selection.workspace;
      link.classList.toggle('active', active);
      if (active) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
    });
    const workspaceInput = form.querySelector('[name="workspace"]');
    if (workspaceInput) workspaceInput.value = selection.workspace;
    const exportLink = document.getElementById('adjustmentDashboardExport');
    if (exportLink) {
      const exportUrl = new URL(selection.url.href);
      exportUrl.searchParams.set('export', 'xlsx');
      exportLink.href = exportUrl.href;
    }
    window.history.pushState(null, '', selection.url.href);
    // V2.658: shared dashboard standard - the Download Report button follows the tab (see dashboard_report_export.js).
    document.dispatchEvent(new CustomEvent('ordesk:workspace', { detail: { workspace: selection.workspace } }));
  }
  async function drain() {
    if (running) return;
    running = true;
    try {
      while (queued && !navigatingAway) {
        const selection = queued;
        queued = null;
        busy(true, selection.label);
        const requestUrl = new URL(selection.url.href);
        requestUrl.searchParams.set('ajax', 'workspace');
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), 30000);
        try {
          const response = await window.fetch(requestUrl.href, {
            method: 'GET', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
            headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
          });
          if (queued || navigatingAway) continue;
          if (dirty) { navigatingAway = true; window.location.assign(selection.url.href); return; }
          if (!response.ok || response.redirected || !(response.headers.get('Content-Type') || '').includes('application/json')) {
            throw new Error('Tab request failed');
          }
          const payload = await response.json();
          if (queued || navigatingAway) continue;
          if (dirty) { navigatingAway = true; window.location.assign(selection.url.href); return; }
          commit(selection, payload);
        } catch (error) {
          // An obsolete result/failure cannot replace the latest selection.
          if (queued || navigatingAway) continue;
          navigatingAway = true;
          window.location.assign(selection.url.href);
          return;
        } finally { window.clearTimeout(timer); }
      }
    } finally { running = false; if (!navigatingAway) busy(false, ''); }
  }
  nav.addEventListener('click', event => {
    const link = event.target.closest('a.workspace-tab');
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
      || event.shiftKey || event.altKey || dirty || navigatingAway
      || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
    const selection = target(link);
    if (!selection || !content()) return;
    event.preventDefault();
    if (!running && selection.workspace === content().dataset.workspace) return;
    queued = selection;
    // One request at a time; rapid clicks keep only the latest queued target.
    drain();
  });
}());
