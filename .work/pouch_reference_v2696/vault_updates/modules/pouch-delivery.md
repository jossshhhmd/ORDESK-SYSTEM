---
tags: [module, pouch]
module_key: POUCH_DELIVERY
---
# Pouch Delivery / PMMD

Branch <-> Stock Management pouch na may courier (PMMD) flow. Status: `FOR_PMMD_PICKUP`, `IN_TRANSIT`, `HANDED_OVER`, tapos receipt sa destination. May Telegram integration para sa PMMD courier.

Module key (access): `POUCH_DELIVERY` - tingnan [[modules/access-security-core]].

## Files at functions (grep ang pangalan, wag basahin ang buong file)
| File | Laki | Mga function |
|---|---|---|
| `pouch_delivery.php` | 248KB | `h`, `pouchQtyText`, `pouchLinkedRequestedText`, `pouchLinkedReleaseText`, `pouchIsStockTeam`, `pouchIsPmmdTeam`, `pouchCourierOptions`, `pouchCourierLabel`, `pouchNormalizeCourier`, `pouchActiveOfficeStaffNames`, `pouchDeliveryLimitHours`, `pouchNormalizeClientActionAt`, `pouchDeliveryTimingInfo`, `flash`, `redirectSelf`, `getFlash`, `logActivity`, `generateCode`, `generateReceiptNo`, `getPouchById`, `getItemCount`, `sanitizeUploadFileName` ... (+65 pa; grep "function") |
| `helpers/pouch_contents.php` | 25KB | `pouch_contents_table_exists`, `pouch_contents_column_exists`, `pouch_contents_ensure_schema`, `pouch_contents_qty_text`, `pouch_contents_pouch`, `pouch_contents_claim_save_batch`, `pouch_contents_requested_text`, `pouch_contents_release_text`, `pouch_contents_reconcile_request_items`, `pouch_contents_live`, `pouch_contents_snapshot`, `getPouchContents`, `capturePouchContentsForDispatch` |
| `helpers/pmmd_delivery.php` | 13KB | `pmmdDeliveryEnsurePouchColumns`, `pmmdDeliveryNormalizeActionAt`, `pmmdDeliveryGetPouch`, `pmmdDeliveryLoadActor`, `pmmdDeliveryLogActivity`, `pmmdDeliveryResult`, `pmmdDeliveryStartTransit`, `pmmdDeliveryHandOver` |
| `helpers/telegram_pmmd.php` | 30KB | `telegramPmmdConfig`, `telegramPmmdEnsureTables`, `telegramPmmdApiRequest`, `telegramPmmdHtml`, `telegramPmmdActionSignature`, `telegramPmmdBuildCallbackData`, `telegramPmmdVerifyCallbackData`, `telegramPmmdGenerateLinkCode`, `telegramPmmdUseLinkCode`, `telegramPmmdGetLinkByUserId`, `telegramPmmdGetLinkByTelegramUser`, `telegramPmmdUnlinkUser`, `telegramPmmdGetPouchForMessage`, `telegramPmmdBuildPouchMessage`, `telegramPmmdUpsertMessageRecord`, `telegramPmmdSendOrEditPouchMessage`, `telegramPmmdNotifyPickupAvailable`, `telegramPmmdRefreshPouchMessages`, `telegramPmmdSendText`, `telegramPmmdAnswerCallback`, `telegramPmmdBotUsername` |

## Database tables
Nasa SCHEMA.md: `activity_logs`, `barcode_requests`, `pouch_dispatch_items`, `pouch_item_save_batches`, `pouch_items`, `pouch_receipts`, `stock_request_items`, `stock_requests`
Iba pang pangalan na nahuli sa SQL ng code (runtime tables; may ilang column name na nahuli, i-verify): `pouch_item_id`, `telegram_adl_links`, `telegram_pmmd_link_codes`, `telegram_pmmd_links`, `telegram_pmmd_messages`, `telegram_user_id`
Detalye ng columns: [[reference/schema-map]] o `grep -n "### `table`" SCHEMA.md`.

## POST actions na nakita (`$action ===`)
`add_item`, `add_items_bulk`, `archive_pouch`, `assign_to_branch`, `cancel_pouch`, `create_pouch`, `create_pouch_with_items`, `delete_pouch`, `dispatch_request_pouch`, `ho`, `pmmd_hand_over`, `pmmd_start_in_transit`, `receive_to_branch`, `receive_to_sm`, `restore_pouch`, `send_to_sm`

## Rules (mula sa RULES.md)
- Direction: Branch -> SM at SM -> Branch. PMMD ay courier movement lang; final receive ay sa destination.
- 72-hour transit timer ay nagsisimula sa `IN_TRANSIT` (hindi sa draft). `HANDED_OVER` != natanggap na ng destination.
- Bagong receipt = Receiver Name + Receiver ID Number (legacy signature columns para sa luma lang).
- Huwag payagan ang add/edit ng contents pagkatapos ng locked stage. Pouch updates ay dapat mag-sync sa linked Stock/Barcode requests; hindi dapat masira ang inventory/request data kapag nag-complete/cancel.

## Product requirements (PRD.md §4.3)
The system shall support:

- Branch Pouch: Branch → Stock Management;
- SM Pouch: Stock Management → Branch;
- item lists and attachments;
- assignment/dispatch/receipt history;
- PMMD courier states when PMMD is used;
- 72-hour transit measurement starting at `IN_TRANSIT`;
- final destination receive action;
- Receiver Name + Receiver ID Number for new receipts;
- historical compatibility with legacy receipt/signature data;
- Pouch Tracking and reports;
- linkage to Stock and Barcode requests without breaking request state.

Expected courier status sequence:

```text
Draft/Prepared
-> FOR_PMMD_PICKUP
-> IN_TRANSIT
-> HANDED_OVER
-> destination Receive
-> COMPLETED or domain-appropriate stored state
```

Direct/non-PMMD flows may use `SENT_TO_SM`, `FOR_RECEIVE`, or other existing states according to direction.

## Changelog (dagdagan pagkatapos ng bawat patch)
- V2.696 (22 October 2026): applied locally with affected-file backups; Stock Control-only visible reference/pouch live search below Filters & Status Overview, ~300 ms/one-character/literal matching, optional REF prefix, Additional Item references, batched read-only canonical snapshot precedence, deduped rows, complete details, counts/empty states and search/tab/branch continuity through existing automatic page updates. Three runtime files only: `pouch_delivery.php`, `helpers/pouch_contents.php`, `assets/pouch_reference_search.js`; no SQL or dependency resend. Desktop ZIP: `C:\Users\John Joshua\Desktop\PATCH_V2_696_Stock_Control_Pouch_Reference_Search.zip`. Static review, 2 PHP lint, asset/extracted-inline JS syntax and ZIP paths/CRC/bytes/SHA-256/final-local equality verified. Local application/browser/functional/visual/live checks NOT RUN by instruction; owner uploads/tests. LIVE PENDING; last owner-confirmed live remains V2.683. Reference: [[rules/live-search-standard]].

## Reference search - V2.696 local applied, live pending
Stock Control Delivery Workspace: extend visible pouch search to item references, including Additional Items. Type `12` to automatically match references such as `REF#124285`/`REF#124293`, without Apply. Keep tab/branch/filter context, one pouch row per match and complete details. Follow [[rules/live-search-standard]] as the reusable standard for future authorized search patches. Scope and current code findings: [[plans/2026-10-22-stock-control-pouch-reference-search]]. Copy-paste implementation prompt: [[prompts/CODEX-STOCK-CONTROL-POUCH-REFERENCE-SEARCH]]. Implemented locally as V2.696; only static/syntax/package checks performed; application/browser/live verification remains unrun.

Kaugnay: [[stock-requests-inventory]] [[telegram-integrations]] [[notifications]]
