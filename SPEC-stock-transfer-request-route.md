# Spec: Stock Transfer - choose Direct or Via H.O. when answering a request

Single capability, so no capability map. (Root SPEC.md belongs to another open topic, so this one has its own file.)
Scope: Stock Transfer only (`stock_transfers.php`, `helpers/stock_transfers.php`, notifications, `tasks/stock-transfer/check.php`).

## Objective
Today, when Branch A uses **Request items** to ask Branch B for stock, Branch B (the one that has the item, "supplier") can only send it **straight to A**. The "Another branch (direct) / Via H.O." choice exists only on the **Send items** tab (screenshot 2). John wants that same choice available in the Request flow too.

**Rule (John, 10 Nov): whoever starts the transfer decides the route. The other side cannot change it.**
- Send items: the sender decides (already works, no change).
- Request items: the **requester** decides, at request time.

Users: branch users (the asked branch = supplier; the asking branch = requester) and H.O. Stock Control.

## Behaviour
- **Requester**, Request items form (screenshot 1): new **How should it be sent?** choice above "Send request", same wording and look as Send items: **Direct** (default, "The branch sends it straight to you.") / **Via H.O.** ("Stock Control verifies first, then forwards it."). Saved on the request.
- **Supplier**, "Answer this request" card (`stock_transfers.php` ~line 180): shows the requester's route as **read-only text** (e.g. "Route chosen by OBIC: Via H.O."). No radio, nothing to change. With item / Without item, attachment and courier modal stay as now. Decline stays as is.
- On Send:
  - **Direct**: REQUESTED -> FOR_RECEIVING. Requester receives, Stock Control approves at the end (as today).
  - **Via H.O.**: REQUESTED -> PENDING_VERIFY. Stock Control verifies and forwards to the requester (existing verify/forward step), requester receives, Stock Control approves. Requester gets one notification that it was sent via H.O.
- The route is enforced on the server: the send action ignores any posted route and uses the stored one.

## Assumptions (correct me now)
1. "Supplier" = the branch asked in the request (`from_loc`).
2. Requester decides; supplier follows (John, 10 Nov).
3. Via H.O. reuses existing statuses and the existing verify/forward screens; no new status. The requester's route is stored in the existing `route` column of the REQUESTED row (John approved, no schema change), so `sttr_can('send'/'decline')` and the Needs-my-action filter (`helpers/stock_transfers.php` lines 140 and 186) must stop requiring `route='DIRECT'` for REQUESTED rows.
4. Supplier form is otherwise unchanged (pre-filled items with editable qty, With/Without item, attachment, courier modal).
5. UI text English only.

## Commands
- Syntax: `php -l stock_transfers.php helpers/stock_transfers.php helpers/live_notifications.php tasks/stock-transfer/check.php` (every changed PHP file, one command)
- Check: `php tasks/stock-transfer/check.php` (isolated fixture DB, drops itself)

## Project structure
- `stock_transfers.php` - page + forms (answer-request card, POST `send_request`)
- `helpers/stock_transfers.php` - `sttr_send_request()` (~line 383), `sttr_can()`, `sttr_transition()`
- `helpers/live_notifications.php` - notify requester (direct) or Stock Control (via H.O.)
- `assets/stock_transfers.js/.css` - mode/courier UI (reuse, overwrite same filenames, bump `?v=`)
- `tasks/stock-transfer/check.php` - fixtures/assertions

## Code style
Match the file: `sttr_` function prefix, `function_exists` guards, `InvalidArgumentException` for user errors, `sttr_transition()` for status changes, one-line `sttr_h()` escaping. Example of the intended change in the service:
```php
$to = $t['route'] === 'VIA_HO' ? 'PENDING_VERIFY' : 'FOR_RECEIVING'; // route was set by the requester
sttr_transition($conn, $id, 'REQUESTED', $to, $a, 'SEND', $note, $sets);
```

## Testing strategy
`tasks/stock-transfer/check.php`, RED first then GREEN. Three scenarios only:
1. Request created Direct -> supplier sends -> FOR_RECEIVING, route DIRECT (existing behaviour unchanged).
2. Request created Via H.O. -> supplier sends -> PENDING_VERIFY, route VIA_HO; Stock Control verify forwards to the requester (FOR_RECEIVING at requester); requester receives; Stock Control approves; requester notified. Supplier can still Decline a Via H.O. request.
3. A posted `route` on send is ignored (stored route wins); invalid route on create falls back to DIRECT; non-supplier cannot send; re-sending an answered request is refused.
No browser or screenshot unless John asks.

## Boundaries
- Always: CSRF + `sttr_can()` permission check server-side; English UI; `php -l` batch; overwrite same asset names.
- Ask first: any schema change (not expected), new status, new dependency, deploy.
- Never: let a branch skip Stock Control's final approval; weaken existing checks; commit/deploy without approval.

## Success criteria
- Request items form has the Direct / Via H.O. choice, Direct preselected.
- Supplier sees the requester's route as read-only text and cannot change it, in the UI or by posting a different value.
- A sent Via H.O. request shows in Stock Control "Needs my action" and in the requester's list as "Pending (H.O. verify)".
- Direct path result is the same as today.
- 3 scenarios above pass; `php -l` clean.

## Decisions (John, 10 Nov)
- Requester gets one notification when the supplier sends via H.O.
- Whoever starts decides the route; the other side cannot change it.
- Route stored in the existing `route` column, no SQL.

## Open questions
None.
