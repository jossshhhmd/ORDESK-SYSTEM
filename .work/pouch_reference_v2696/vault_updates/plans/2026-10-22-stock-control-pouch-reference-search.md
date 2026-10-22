---
tags: [plan, pouch, stock-control, search]
date: 2026-10-22
status: V2.696-local-applied-live-pending
---
# Stock Control pouch reference live search

## Requested outcome
Stock Control can find a pouch by a reference inside its contents without opening every View Details modal. Typing `12` automatically lists permitted pouches containing matching references, such as `REF#124285` and `REF#124293`, without Apply. First rollout is Stock Control Delivery Workspace, including its existing branch destination views. The screenshot shows pouch #196, target OGAL, with those two Additional Item references; the screenshot is a requirement example, not evidence that those records exist locally.

Planning history (superseded by actual V2.696 implementation below). Follow-up instruction, 22 October 2026: the implementation prompt must apply the patch to the local application, then produce only the latest changed-file live-hosting ZIP on Desktop. This supersedes the earlier staging-only implementation restriction for this task. Local application tests and live deployment remain unauthorized; the owner uploads and tests live. Application implementation is now V2.696; the local-test and deployment restrictions remain in force. Obsidian documentation updates are explicitly requested.

## Approved behavior (implemented locally as V2.696)
Follow [[rules/live-search-standard]]. Extend the existing pouch search rather than adding competing inputs. For Stock Control, move its input above the pouch lists, outside collapsed advanced filters; keep advanced controls accessible. Use `Search reference or pouch` and a short example such as `124285, REF#124285, or pouch code`.

Use approximately 300 ms debounce, literal case-insensitive substring matching, no minimum length and a clear action that removes only search. Accept `12`, `124285`, `REF#124285` and `ref124285`. Preserve stored values/leading zeros; normalize only the reference-prefix comparison. Search existing pouch metadata plus canonical item references, including Additional Items. One matching item is sufficient; multiple matching items in a pouch never duplicate its row. View Details continues to show complete contents.

Keep active tab, branch group, status/date/branch filters and input focus/caret. Search all authorized records in that view, before any pagination. If the selected branch/tab has no matches, show its accurate empty state without silently switching scope. Keep active/archive separation. Update filtered list counts consistently; global operational badges/totals retain their existing meaning. Preserve existing metadata search and all receive/dispatch/archive/delete actions.

Only effective Stock Control gets this new behavior, including System Admin acting as Stock Control via the current centralized checks. Do not broaden the existing stock-team helper blindly if it includes other departments. Branch/RETAIL, PMMD, manager oversight, genuine Admin and separate Pouch Tracking behavior remain outside this patch unless the owner later authorizes them.

## Current implementation evidence (read-only inspection, 22 October 2026)
- `pouch_delivery.php`: visible pouches are collected through `canViewPouch()` around lines 1820-1832; `pouchMatchesFilters()` around 1851-1894 searches pouch metadata, not item contents. Filtering precedes active/archive lists and branch grouping.
- The existing search is `pouch_search`, in the collapsed Search, Filters & Status Overview form around 4508-4572, with Apply Filter. PMMD has its own input around 4151; do not change its behavior accidentally.
- Tables and modals use `renderPouchListTable()` and `display_item_name`. Additional Item display names originate from `pouch_items.item_code`; linked-request names and `linked_request_no` must be handled according to current content semantics, not guessed numeric IDs.
- `helpers/pouch_contents.php`: `getPouchContents()` reads live Draft contents with reconciliation enabled. Non-Draft contents prefer `pouch_dispatch_items` snapshots and add only missing stable live item IDs. Search needs equivalent read-only selection semantics; do not call the reconciling Draft reader once per pouch/per keystroke.
- `setupPouchTabs()` uses the URL hash; `setupBranchGroups()` defaults to ALL. Any update mechanism must explicitly preserve the selected branch group as well as tab.
- Prefer the smallest scoped update using current vanilla PHP/JS patterns. Avoid new N+1 queries, schema changes, broad refactors or full content downloads on each keystroke. Inspect existing reusable search/update helpers before choosing the implementation.

## Implementation handoff and delivery
Copy-paste prompt: [[prompts/CODEX-STOCK-CONTROL-POUCH-REFERENCE-SEARCH]]. Read workspace/app/vault instructions and designated guides in order first. Back up affected files and apply the implementation locally at C:\xampp\htdocs\monitoring_system, as explicitly requested in the follow-up. Do not deploy to hosting or change real business data. Static code review, PHP/JS syntax and ZIP/manifest inspection only under current no-local-application-testing instruction. Provide up to three owner-run live verification groups: partial/exact reference matching and dedupe; clear/filter/tab/branch continuity and race/empty/error behavior; effective-role boundaries plus unchanged details/actions and responsive appearance. Mark these unrun until the owner tests them.

Use the next actually available patch number at implementation time; do not reserve a version from this plan. After local application, deliver C:\Users\John Joshua\Desktop\PATCH_V2_<next-available-version>_Stock_Control_Pouch_Reference_Search.zip. Package only latest-task changed complete files at exact relative paths, Filipino backup-first per-file live upload/rollback instructions, prerequisites, asset versions/sentinel as applicable and sizes/SHA-256 manifest. Verify packaged files match the final locally applied files. Add only individually proven missing dependencies. No full-system ZIP, cumulative resend, unchanged/unrelated files, backups, SQL or database changes planned. Include guide updates only where intentional implemented behavior makes them outdated. The owner manually uploads to hosting.

Update NEXT, module changelog and patch history after real implementation with exact version, files, package path and verification limits. Delivery status must follow the actual implementation entry below; live deployment requires owner confirmation. Keep last owner-confirmed live deployment unchanged unless the owner confirms an upload.


## V2.696 — Stock Control pouch reference live search (22 October 2026)

V2.696 (22 October 2026): applied locally with affected-file backups; Stock Control-only visible reference/pouch live search below Filters & Status Overview, ~300 ms/one-character/literal matching, optional REF prefix, Additional Item references, batched read-only canonical snapshot precedence, deduped rows, complete details, counts/empty states and search/tab/branch continuity through existing automatic page updates. Three runtime files only: `pouch_delivery.php`, `helpers/pouch_contents.php`, `assets/pouch_reference_search.js`; no SQL or dependency resend. Desktop ZIP: `C:\Users\John Joshua\Desktop\PATCH_V2_696_Stock_Control_Pouch_Reference_Search.zip`. Static review, 2 PHP lint, asset/extracted-inline JS syntax and ZIP paths/CRC/bytes/SHA-256/final-local equality verified. Local application/browser/functional/visual/live checks NOT RUN by instruction; owner uploads/tests. LIVE PENDING; last owner-confirmed live remains V2.683. Reference: [[rules/live-search-standard]].
