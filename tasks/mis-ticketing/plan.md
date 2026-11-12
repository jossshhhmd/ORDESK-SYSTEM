# Implementation Plan: MIS Ticketing (Branch -> MIS)
Spec: `SPEC-mis-ticketing.md` (12 Nov 2026). Status: BUILT locally 12 Nov 2026 (V2.858).

## Overview
New page `mis_ticketing.php` modeled on `hr_ticketing.php`: RETAIL branch files IT tickets in 14 categories; MIS team (`ordesk_is_mis_team()`) + ADMIN work one shared queue and also file 3 "For MIS Only" tickets. Sidebar entries for RETAIL and MIS, PENDING badge for MIS.

## Architecture decisions
- Copy the `hr_ticketing.php` pattern (single page, modes via `?mode=`, prepared statements, flash + redirect, `ordesk_validate_uploaded_file`), no new framework or shared helper.
- Schema in a migration file `migrations/V2_858_mis_ticketing.sql` (John imports it), not runtime `CREATE TABLE`. Page shows a clear "MIS Ticketing is not set up yet" message when tables are missing.
- Categories = fixed PHP array with an `mis_only` flag. Server rejects MIS-only keys for non-MIS users.
- Statuses: PENDING, IN_PROGRESS, COMPLETED, REJECTED, CANCELLED. Locked: COMPLETED, REJECTED, CANCELLED. Allowed moves checked server-side in one function.
- Assumptions for open spec questions (until John answers): Alliance Concern stays in both; MIS-only = internal tickets MIS creates; Laptop Borrow = details text only; no assignment; no notifications.

## Dependency graph
```
migrations/V2_858_mis_ticketing.sql
   └── mis_ticketing.php (create -> list -> view/update)
          ├── sidebar.php (menu + badge)
          └── tasks/mis-ticketing/check.php (fixture DB)
```

## Tasks
1. **Migration + branch create/list (slice 1)**: SQL file; `mis_ticketing.php` with New Ticket form + My Tickets for RETAIL; category + MIS-only validation; log row on create. (M: 2 files + check.php)
2. **MIS queue + update (slice 2)**: All Tickets for MIS/ADMIN (status/category/branch filter, search); view ticket; status change + remarks with lock rules; branch cancel while PENDING; logs. (S: 1 file + check.php)
3. **MIS-only tickets (slice 3)**: MIS New Ticket shows all 17 categories; branch dropdown never shows the 3; server-side reject. (XS)
4. **Sidebar**: "MIS Ticketing" for RETAIL (New Ticket / My Tickets) and MIS (All Tickets + PENDING badge, guarded by table-exists). ADMIN link. (S: sidebar.php)
5. **UI polish**: status chips, search, empty states, mobile cards, English-only text, inline panels. (S)

### Checkpoint A (after 1-2): check.php PASS, php -l clean, John tests branch create + MIS update on localhost.
### Checkpoint B (after 3-5): full check.php PASS -> NEXT.md checkpoint -> GO PATCH (single ZIP incl. SQL + README).

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| Page deployed before SQL imported | High | tables-exist guard + setup message; README order: SQL first |
| RETAIL sees other branch tickets | High | every query filters by session branch; check.php asserts |
| sidebar.php is shared and already modified in working tree | Med | small additive edit only, php -l, no reformat |
| Attachment abuse | Med | reuse `ordesk_validate_uploaded_file` (same as HR) |

## Open questions (from spec, still unanswered)
1. Alliance Concern in both HR and MIS?  2. MIS-only = internal tickets?  3. Laptop Borrow extra fields?  4. Assign to MIS staff?  5. Notification bell now or later?
