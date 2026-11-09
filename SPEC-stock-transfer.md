# Spec: Stock Transfer (Stock Control + Branch)

Status: DRAFT v3 for John's approval. No code, no SQL until approved. Patch number: check before naming (last seen V2.814).

## Objective
Branches (and H.O.) can send stock to another location and every step is tracked until Stock Control approves/posts it.
Users: Branch staff (OFAR, OGAL, OMEG, ORMI, OMOA, OBIC, SWASIA) create and receive. Stock Control (= H.O.) verifies, forwards and posts. Admin sees all.

Decided by John (9 Nov 2026, incl. answers to the open questions):
- New page `stock_transfers.php` with its own tables. `stock_requests.php` is NOT touched.
- Stock Control = H.O. = the verifier and the poster. H.O. acts as a 3rd party carrier, so H.O. can also be sender or receiver.
- Two routes, chosen by the sender:
  - **Via H.O.** (Branch -> H.O. -> Branch): Branch A sends to H.O. (status PENDING). Stock Control verifies, then H.O. sends it on to Branch B. Branch B receives. Stock Control reviews the receipt and approves.
  - **Direct Branch to Branch, request first** (example: OMEG has no item, OGAL has it): OMEG creates a **Request** to OGAL (items needed). OGAL sees it and either Declines or Sends. OMEG receives (attachment = proof, required). Stock Control is notified at once and approves/posts. (If the customer picks up at OGAL, OMEG just closes the request, no transfer.)
- Stock Control has exactly three decisions: **Approve** (= POSTED), **Reject**, **Pending** (hold).
- Twist: at the SEND step (before sending) the sender chooses **With item** or **Without item**. For a request, With item prefills the lines OMEG asked for and OGAL can change the sent qty.
- Notifications are in-app only for this patch. Email/Telegram is a LATER patch (settle the flow first).

### Notifications (in-app, same style as Pouch Delivery)
- On send: the receiving side gets a pop-up/bell showing who sent it (sender name + branch, transfer no).
- On receive: Stock Control gets a bell for checking. They open it, see the receipt and the attachment(s) the receiver added, then Approve / Reject / Pending.
- Reuse the existing bell (helpers/live_notifications.php). The plan step checks how Pouch Delivery does it.

### Status flow
```
VIA_HO : PENDING_VERIFY (branch sent to H.O.) -> FOR_RECEIVING (H.O. forwarded to Branch B; H.O. may count + attach) -> RECEIVED -> POSTED
DIRECT : REQUESTED (by receiver) -> FOR_RECEIVING (OGAL sent) -> RECEIVED -> POSTED   (OGAL may DECLINE at REQUESTED; OMEG may CANCEL its request before send)
Stock Control on RECEIVED: Approve -> POSTED | Reject -> REJECTED (note required) | Pending -> stays RECEIVED, flagged ON_HOLD with note
Before RECEIVED: sender may CANCEL; Stock Control may REJECT at PENDING_VERIFY.
```
Label PENDING = PENDING_VERIFY.

### Who can do what (acting role = effective $_SESSION role, see V2.684)
| Action | Who |
|---|---|
| Create Request (Direct) | Branch that needs the item (future receiver) |
| Accept-send / Decline a request, cancel own send | Branch that has the item (sender) |
| Create & send (Via H.O.) | Branch A, or Stock Control (H.O. as sender) |
| Verify / reject at PENDING_VERIFY, then forward to Branch B | Stock Control |
| Receive (full or with qty difference + note + attachment) | Destination only (branch workspace, or Stock Control when H.O. is the destination) |
| Approve / Reject / Pending on RECEIVED | Stock Control |
| View all | Stock Control, Admin; a branch sees only transfers where it is sender or receiver |

### With item vs Without item
- **With item**: lines of item code/name, qty, unit. At least 1 line, qty > 0. Receiver confirms each line (received qty, note if different).
- **Without item**: no lines. Required: description (what is being sent, e.g. box/pouch/documents), package count. Receiver confirms package count.
- Choice is locked after create. Changing it = cancel and create new.
- Both modes: optional "Reason / customer reference" text (e.g. "OMEG customer sale"). Receive step takes attachment(s) (proof photo).

## Tech Stack
PHP (plain, XAMPP), MySQL via `config/database.php` `$conn` prepared statements, CSRF via `require_csrf_for_post()`, module access via `ordesk_require_module_access`. Existing UI kit (assets/ordesk-ui.css). English-only UI text. No new dependency.

## Commands
```
Lint:  php -l stock_transfers.php && php -l helpers/stock_transfers.php   (all changed PHP in ONE command)
Check: php tasks/stock-transfer/check.php   (ONE run; creates its own fixture DB and drops it)
Dev:   http://localhost/monitoring_system/stock_transfers.php (John tests)
```
No browser/screenshot run unless John asks.

## Project Structure
```
stock_transfers.php            page controller (list, create, detail, actions)
helpers/stock_transfers.php    schema ensure, status machine, permissions, queries, notifications
assets/stock_transfers.css/js  only if the existing kit is not enough (overwrite same name, bump ?v=)
sidebar.php                    link under Stock Control + pending count badge
helpers/live_notifications.php hook for the send / receive bell
tasks/stock-transfer/          plan.md, todo.md, check.php
```
Tables (created by `sttr_ensure_schema`, same pattern as `stockreq_ensure_schema`; new tables only, no ALTER of existing):
- `stock_transfers` (id, transfer_no, route VIA_HO|DIRECT, mode WITH_ITEM|WITHOUT_ITEM, from_location, via_ho flag, to_location, status, on_hold, reason, description, package_count, created_by, verify/forward/receive/decision by+at+notes, timestamps)
- `stock_transfer_items` (transfer_id, item_code, item_name, unit, qty_sent, qty_received, note)
- `stock_transfer_attachments` (transfer_id, stage SEND|RECEIVE, stored name, original name, size, uploaded_by; same guarded download as stock_requests)
- `stock_transfer_logs` (transfer_id, action, from_status, to_status, actor, note, created_at)

## Code Style
Follow helpers/stock_requests.php: `function sttr_*()`, prepared statements, every transition in one function with `UPDATE ... WHERE id=? AND status=?` so a double click cannot move a status twice.
```php
function sttr_transition(mysqli $conn, int $id, string $from, string $to, array $actor, string $note): bool {
    $st = $conn->prepare("UPDATE stock_transfers SET status=? WHERE id=? AND status=?");
    $st->bind_param("sis", $to, $id, $from); $st->execute();
    if ($st->affected_rows !== 1) return false;   // someone else already moved it
    sttr_log($conn, $id, $from, $to, $actor, $note); return true;
}
```

## Testing Strategy
One `tasks/stock-transfer/check.php` run against a throwaway DB (dropped at the end, no leftovers). 3 scenarios only:
1. Via H.O. with item: Branch A create -> Stock Control verify + forward -> Branch B receive with qty difference + attachment -> Approve. Logs written, bells created for Branch B (on send) and Stock Control (on receive).
2. Direct request: OMEG requests -> OGAL declines (one case) or sends without item -> no verify step; only OMEG can receive; OGAL cannot receive; Stock Control Pending then Approve.
3. Guards: wrong role, wrong branch, double transition, with-item with 0 lines, same from/to, receive without attachment all rejected.
Plus `php -l`. Anything else goes to the next patch.

## Boundaries
- Always: CSRF on every POST, server-side role + branch check per action, log every transition, English UI text, hide the menu item for roles without access (sidebar and page tabs), guarded attachment download.
- Ask first: ALTER on existing tables, changing `stock_requests`/`stock_inventory`, new permissions/modules in access.php, email/Telegram, any on-hand inventory change.
- Never: edit the stock_requests.php flow, commit/push/deploy, store secrets, skip the status guard, let a branch act on a transfer that is not its own.

## Success Criteria
- A Via H.O. transfer cannot be received before Stock Control verifies and forwards it.
- A Direct transfer shows for the destination immediately (with the sender's name in the notification) and for Stock Control once received.
- Only the destination can receive; only Stock Control can verify, forward and decide.
- Stock Control can Approve, Reject or Pending; Reject needs a note; Pending does not post.
- With/Without item is chosen first and validated differently (lines vs description + package count).
- Every step has actor, time and note in the log; a double click never double-moves a status.
- No email is sent in this patch. `php -l` clean and check.php passes (3 scenarios).

## Assumptions (correct me or I proceed)
1. POSTED is a record/approval only, NO on-hand inventory change.
2. Stock Control posts BOTH routes.
3. Item entry is free text/code + qty (no item master table).
4. Locations = branches OFAR, OGAL, OMEG, ORMI, OMOA, OBIC, SWASIA + H.O.
5. New module key `STOCK_TRANSFERS` mapped like `STOCK_REQUESTS`.
6. Via H.O. is ONE record with two hops (A -> H.O., then H.O. -> B); Branch B is chosen at create.
7. Reject returns to the sender with a note; resubmit is a new transfer.
8. Receive needs at least 1 attachment (proof); send and H.O. forward attachments are optional. Same size limits as stock_requests.
9. A qty difference at receive does not block Approve; Stock Control sees it and decides.

## Open Questions
1. (Answered) Receive attachment required as proof.
2. (Answered) H.O. may also count and attach when forwarding (optional, not required).
3. (Answered) Request first: OMEG requests, OGAL sends, OMEG receives.

## Added in v3 (request step)
- New table `stock_transfer_requests` is NOT needed: a Direct transfer row starts at status REQUESTED with requested items in `stock_transfer_items` (qty_requested added); send fills qty_sent.
- Notifications: REQUESTED -> bell/pop-up to the sender branch (who is asking); FOR_RECEIVING -> bell/pop-up to the receiver with the sender's name; RECEIVED -> bell to Stock Control.
- Via H.O. stays sender-initiated (Branch A sends to H.O.). A request can later optionally route via H.O.; out of scope now.
- Decline needs a note. Declined/cancelled requests are closed, not posted.
- Open: does Stock Control also see Direct requests while REQUESTED (read-only), or only from RECEIVED? Assumed read-only visibility, no action.
