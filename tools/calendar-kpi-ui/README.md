# Calendar KPI detail assets

Scoped Tailwind 4.3.4, daisyUI 5.7.50 and Alpine 3.17.5 build. Hosting receives compiled assets only; no Node/npm/CDN required there.

From this folder: `npm ci --ignore-scripts --no-audit --no-fund`, then `npm run build`.
The lockfile pins dependencies. Input scans only `audit_calendar.php`, with `tw:` utilities and `kpi-` daisyUI components. No Preflight or global daisyUI theme; custom styles target `#acalKpiDetails` only.
Output: `assets/audit_calendar_kpi_ui.css` and `assets/calendar_kpi_alpine.min.js`. Keep `assets/calendar_kpi_ui.LICENSE.txt` in the upload.
When updating Alpine, update the version guard in build.cjs and the PHP script URL together. Run `php tasks/calendar-kpi-ui/ui.test.php` and `node tasks/calendar-kpi-ui/ui.test.cjs` from the project root.

Sources: https://tailwindcss.com/docs/preflight, https://daisyui.com/docs/config/, https://alpinejs.dev/essentials/installation.
