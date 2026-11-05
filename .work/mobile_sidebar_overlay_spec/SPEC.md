# Spec: Mobile sidebar overlay

Status: APPROVED by John on 5 November 2026; plan awaiting review. Codex, 5 November 2026.

## Objective and assumptions
On mobile web, the opened shared sidebar must be readable and tappable. The screenshot shows the sidebar dimmed with the notification bell above it. The cause is suspected from CSS; phone/live behavior is not yet verified. Notification access should continue when the sidebar is closed. No role, data, or notification delivery changes.

## Success criteria
1. On a mobile viewport, opening Menu displays the sidebar above the backdrop; links, dropdowns, scrolling and Close remain usable.
2. Tapping outside or Close dismisses the sidebar; Menu and the notification bell work again. Desktop sidebar behavior stays unchanged.
3. Notification panel/toasts must not block the open sidebar; preserve their normal function after closing it. Actual phone acceptance remains owner verification under the no-browser rule.

## Current evidence and scope
`sidebar.php:1059` sets `.sidebar` z-index 1000 !important, while the mobile sidebar rule at 1889 specifies 10060 without !important and its backdrop at 1892 specifies 10055. `assets/ordesk-live-notifications.css:2` places notification elements at 99990 and above. These declarations support the suspected stacking conflict; other stacking contexts and live baseline remain unverified. V2.780 is local/packaged, live unverified. Shared sidebar is already modified; preserve existing work.

## Stack, structure and style
Existing PHP, vanilla JavaScript and CSS. Shared navigation is in `sidebar.php`; notification styling is in `assets/ordesk-live-notifications.css`. Follow existing targeted styles and preserve CRLF. Example existing rule: `html.ordesk-mobile-open .sidebar.ordesk-admin-sidebar{display:block!important}`.

## Verification and boundaries
After approved later phases, use `C:\xampp\php\php.exe -l sidebar.php` for changed PHP and `node --check <changed-js-file>` if JS changes; inspect targeted diff and comparable overlay patterns. At most three scenarios: sidebar interaction, close/notification, desktop. Browser/device/live checks are not authorized by project rules and remain unverified. No deployment, commit, schema, data, permissions or payment changes. Back up edited files and prepare the project-required non-cumulative package after implementation.

## Open questions
No blocker to the stated behavior. Exact live baseline and phone acceptance are unknown; do not assume V2.780 is deployed.

