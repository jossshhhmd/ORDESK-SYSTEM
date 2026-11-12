# Todo: MIS Ticketing (see plan.md)

- [x] Task 1: Migration + branch New Ticket + My Tickets
  - Acceptance: `migrations/V2_858_mis_ticketing.sql` creates `mis_tickets` + `mis_ticket_logs`; RETAIL creates ticket in any of 14 categories; sees only own branch; create logged; missing tables -> setup message.
  - Verify: `php tasks/mis-ticketing/check.php` (fixture DB, drops itself); `php -l mis_ticketing.php`
  - Files: migrations/V2_858_mis_ticketing.sql, mis_ticketing.php, tasks/mis-ticketing/check.php
- [x] Task 2: MIS queue + status update + branch cancel
  - Acceptance: MIS/ADMIN see all; filters + search work; allowed moves only; locked statuses refuse edits; REJECTED needs remark; branch cancels only PENDING; each change logged.
  - Verify: check.php; php -l
  - Files: mis_ticketing.php, tasks/mis-ticketing/check.php
- [x] Task 3: MIS-only categories
  - Acceptance: MIS form lists 17; RETAIL form lists 14; RETAIL POST with MIS-only key rejected server-side.
  - Verify: check.php
  - Files: mis_ticketing.php, tasks/mis-ticketing/check.php

## Checkpoint A
- [x] check.php PASS, php -l clean
- [ ] John tests on localhost (branch create, MIS update)

- [x] Task 4: Sidebar menu + MIS PENDING badge
  - Acceptance: RETAIL sees New Ticket / My Tickets; MIS + ADMIN see All Tickets with PENDING count; no error when tables missing.
  - Verify: php -l sidebar.php; check.php badge count assert
  - Files: sidebar.php
- [x] Task 5: UI polish (chips, search, empty states, mobile cards, English only)
  - Acceptance: every status maps to a chip; no non-English UI text; no slide drawers.
  - Verify: grep for inline style= in new markup; php -l
  - Files: mis_ticketing.php

## Checkpoint B
- [x] check.php PASS (one run), php -l batch clean
- [x] NEXT.md checkpoint updated
- [ ] John says GO PATCH -> single ZIP (SQL + files + README)
