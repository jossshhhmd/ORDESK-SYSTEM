# Todo: Stock Transfer request route (DRAFT - NOT STARTED, awaiting GO PATCH)
- [ ] T01 RED: add 3 scenarios to tasks/stock-transfer/check.php; run once, expect failures. Verify: failures only in new asserts.
- [ ] T02 helpers/stock_transfers.php: create_request route param, sttr_can send/decline, action filter, send_request target status. Verify: T01 scenarios 1-3 pass.
- [ ] T03 stock_transfers.php: POST wiring, Request form radio, read-only route on answer card, timeline Requested step. Files: stock_transfers.php.
- [ ] T04 helpers/live_notifications.php + sidebar.php: relax route filter, requester "sent via H.O." bell.
- [ ] T05 Final batch: one php -l (all changed PHP), one check.php GREEN, package + ZIP on Desktop, update NEXT.md checkpoint + vault changelog.
