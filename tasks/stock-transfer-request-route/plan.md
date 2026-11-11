# Plan: Stock Transfer - requester chooses Direct / Via H.O. on a request
Spec: SPEC-stock-transfer-request-route.md (approved 10 Nov 2026). Status: DRAFT, awaiting Plan approval then GO PATCH. No code edited yet.

## Findings (source-checked)
- `route` is hard-wired DIRECT for requests: `helpers/stock_transfers.php:332` (insert).
- Four places treat "REQUESTED" as DIRECT-only and would hide a Via H.O. request from the supplier:
  `helpers/stock_transfers.php:140` (sttr_can send/decline), `:186` (needs-action filter),
  `helpers/live_notifications.php:515` (supplier bell), `sidebar.php:370` (sidebar badge count).
- `sttr_send_request()` (`:383-400`) always transitions REQUESTED -> FOR_RECEIVING; must go to PENDING_VERIFY when stored route is VIA_HO.
- Cancel (`:142`), verify/forward (`:146`, `:423`), receive, approve already work from PENDING_VERIFY with from=supplier, to=requester. No change.
- Detail timeline (`stock_transfers.php:110`) for VIA_HO has no "Requested" step, so a REQUESTED+VIA_HO row would show no active step.
- Stock Control bell already lists every PENDING_VERIFY row (`live_notifications.php:509`). Requester bell only fires at FOR_RECEIVING (`:517`).
- Existing check.php calls `sttr_create_request($conn,$a,$from,$reason,$items)`; new route param must be optional, last.

## Dependency order (one module, 5 small steps)
1. Service (helpers/stock_transfers.php): `sttr_create_request(..., $route='DIRECT')` stores VIA_HO only when exactly 'VIA_HO' (else DIRECT); log note unchanged. `sttr_can('send'/'decline')` and `sttr_action_where` drop `route==='DIRECT'` for REQUESTED. `sttr_send_request()` ignores any route input, picks target status from stored `$t['route']`.
2. Page (stock_transfers.php): POST `create_request` passes `$_POST['route']`; Request items form gets the Direct / Via H.O. radio (same `.stx-choice` markup/wording as Send items); answer card shows read-only "Route chosen by <requester branch>: Direct|Via H.O."; timeline prepends Requested step for VIA_HO rows whose first log is REQUEST.
3. Notifications + sidebar: drop `route='DIRECT'` at `live_notifications.php:515` and `sidebar.php:370`. New requester bell "Your request was sent via H.O." for `status='PENDING_VERIFY' AND to_loc=?` where the row has a REQUEST log (`EXISTS (SELECT 1 FROM stock_transfer_logs l WHERE l.transfer_id=stock_transfers.id AND l.action='REQUEST')`), so normal Via H.O. Send items do not notify the destination early.
4. Check (tasks/stock-transfer/check.php): RED first, then GREEN, 3 scenarios from the spec (Direct unchanged; Via H.O. request -> PENDING_VERIFY -> verify -> FOR_RECEIVING at requester -> receive -> approve, supplier can still Decline; posted route on send ignored, bad route on create -> DIRECT, non-supplier/re-send refused).
5. Batch: ONE `php -l` on all changed PHP files, ONE `php tasks/stock-transfer/check.php`. No browser, no screenshots. Package Desktop\Claude code\PATCH_V2_<next>_Stock_Transfer_Request_Route + ZIP (check next patch number first; last seen V2.824), no SQL, no CSS/JS change expected (reuse `.stx-choice`).

## Risks
- Sidebar and bell queries are shared code: only a WHERE clause is relaxed, REQUESTED rows only. Direct requests behave the same.
- A Via H.O. request that the supplier never answers stays REQUESTED (same as Direct today).
- Admin acting-as users read $_SESSION role; test uses branch actors like the existing check.

## Not in scope
Send items tab, Stock Control screens, schema, new status, deploy, commit.
