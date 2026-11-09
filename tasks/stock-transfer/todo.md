# Todo: Stock Transfer

- [x] Task 1: Foundation helper (S, 1 file: helpers/stock_transfers.php)
  - Acceptance: `sttr_ensure_schema` creates stock_transfers / _items / _attachments / _logs; status constants; `sttr_can()`; `sttr_transition()` with status guard + log; `sttr_create_request()` (DIRECT, REQUESTED) and `sttr_create_via_ho()` (PENDING_VERIFY); validation (from!=to, items>0 for requests, locations in allowed list).
  - Verify: php -l; check.php scenario guards (same from/to, 0 lines)
  - Depends: none

- [x] Task 2: Actions + attachments (M, 2 files: helpers/stock_transfers.php, tasks/stock-transfer/check.php)
  - Acceptance: decline (note), cancel, send (choose WITH_ITEM prefilled / WITHOUT_ITEM description+package_count), verify+forward (optional count/attach), receive (>=1 attachment, qty received + note), decide Approve->POSTED / Reject (note) / Pending (ON_HOLD, note); only destination receives; only Stock Control verifies/decides; double transition returns false.
  - Verify: check.php 3 scenarios (Via H.O. with item; Direct request -> decline, then send without item; guards) on a throwaway DB dropped at the end
  - Depends: 1

- [x] Task 3: Page (M, 1-3 files: stock_transfers.php, assets/stock_transfers.css/js only if the kit is not enough)
  - Acceptance: list (my / incoming / for stock control by role + status chips), New Request form, Via H.O. form, detail with log + attachments + role-based action buttons, With/Without item choice at send, CSRF on all POST, guarded download_attachment, English only, modern UI (context header, back link, empty/error states), inline panels (no drawers).
  - Verify: php -l; selector/function grep
  - Depends: 2

- [x] Task 4: Wiring (M, 3 files: helpers/access.php, sidebar.php, helpers/live_notifications.php)
  - Acceptance: module `STOCK_TRANSFERS` (stock team + branch users, admin) in catalog/access/notification map; sidebar link + pending count; bell: FOR_RECEIVING -> destination (shows sender name + transfer no), REQUESTED -> sender branch, RECEIVED/PENDING_VERIFY -> Stock Control; hidden for roles without access.
  - Verify: php -l x3; grep module key in all three
  - Depends: 3

- [ ] Task 5: Final batch (XS)
  - Acceptance: ONE `php -l` command for all changed PHP + ONE check.php run; fix + single rerun only; update vault NEXT.md/patch note; Desktop patch folder + zip (overwrite same asset names, ?v= bump) only on John's GO PATCH; no commit/deploy.
  - Verify: both pass

## Checkpoints
- After Task 2: check.php green (logic proven before any UI).
- After Task 4: lint clean, John reviews before packaging.
