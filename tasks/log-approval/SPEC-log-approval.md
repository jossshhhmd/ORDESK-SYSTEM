# SPEC: LOG Approval (duplicate of LGT Approval)

Status: **APPROVED** by John on 2026-12-16 ("approve na", schema approved). Next: Homer writes PLAN-log-approval.md. No code yet.
Source answers (John 2026-12-16): same flow, different approver; own tables; same roles as LGT; full duplicate; LOG is a separate person with his own account; desks fully separate; requester picks by sidebar link; LOG has its own Accounting flow with no amount limit; LOG and LGT never mixed anywhere.

## Goal
A second, fully separate approval desk, "LOG Approval", that works exactly like the live LGT Approval, but:
- the final approver is boss **LOG**, a separate person with his own ORDESK account (not the LGT/CEO approver),
- numbers are **LOG-001, LOG-002...** (own sequence),
- data lives in **its own tables** (`log_approval*`), and LGT tables, data and behaviour stay untouched,
- LOG and LGT are never mixed for any user: own queue, own bells/badges/push, own Accounting/Treasury flow, own wording.

## Users
| Who | What they do in LOG Approval |
|---|---|
| Boss LOG (approver, identified by the LOG approver list, see below) | Queue, approve (sets priority) / return / decline, dashboard, approved forms. Sees ONLY LOG requests |
| Boss LGT (CEO role) | Nothing in LOG. Keeps seeing ONLY LGT requests |
| Department staff, Manager, TC (the same roles that see LGT), including SilverWorks users | New request, resubmit, cancel, see own section's requests, receiving sections mark Done. They pick the boss by sidebar link: "LOG Approval" or "LGT Approval" |
| Accounting / Cash Management | Separate LOG flow: "Send to LOG", LOG releases table, return, mark paid. LGT flow unchanged |
| System Admin | Read everything, acting mode for tests, System Admin-only bulk delete (+ reset LOG-001 when empty) |

## Decisions (John 2026-12-16, replace the old open questions)
1. **Who is LOG:** an existing ORDESK account on a config list, NOT a role and NOT the CEO role. No role/permission-list change in `users.php:278,322` or `admin_users_control.php:76`.
   - The list lives in ONE place: `helpers/access.php` (already loaded on every page, including `live_notifications.php` and `push_worker.php`), as an overridable constant, same pattern as `ORDESK_PAYMENT_LGT_LIMIT` (`helpers/accounting_payments.php:7`):
     `if (!defined('ORDESK_LOG_APPROVER_EMAILS')) define('ORDESK_LOG_APPROVER_EMAILS', ['<log email>']);`
   - Keyed by **email** (lower-cased), not user id, because ids differ between localhost and live.
   - One function `ordesk_is_log_approver()` (in `helpers/access.php`) compares `$_SESSION['email']` with the list. Access, sidebar, bell, push, dashboard and `loa_*` call only this function.
   - The LOG account must NOT have role CEO (CEO role = LGT approver, `ca_can_decide` `helpers/ceo_approvals.php:171-172`, `live_notifications.php:931`). If it ever does, `ordesk_is_log_approver()` wins for LOG and the account still gets LGT rights from its role: that would mix desks, so the build adds a check in `tasks/log-approval/check.php` and System Check warns when a listed email has role CEO.
2. **Desks fully separate:** LOG sees only LOG requests, the CEO only LGT requests. Bells, badges, push and dashboard cards are separate (module key `LOG_APPROVALS` vs `CEO_APPROVALS`). The LOG approver gets no LGT access: `helpers/access.php` returns NONE for `CEO_APPROVALS` when `ordesk_is_log_approver()` (one guard line; only LGT-side change besides the sidebar order).
3. **Requester picks the boss in the sidebar:** two links, no dropdown in the form. Each form shows its own title ("LOG Approval - New Request" / existing LGT title).
4. **Accounting:** LOG has its own Accounting/Treasury flow with **no amount limit**: any LOG item (approved LOG request, or a ticket Accounting sends to LOG) can go to Accounting / be sent to LOG regardless of amount. The 50k rule (`ORDESK_PAYMENT_LGT_LIMIT`, `ap_needs_lgt` `helpers/accounting_payments.php:427`) stays for LGT only and never routes to LOG. Interpretation: Accounting chooses "Send to LOG" manually per ticket; nothing auto-routes to LOG.
5. **Sidebar order:** "LOG Approval" ON TOP, "LGT Approval" directly BELOW.
6. **Never mixed:** every LOG screen, Accounting chip, table, button, bell and email says "LOG"; LGT text stays "LGT". No neutral combined wording ("Boss approval") anywhere.
7. **Same roles as LGT** see LOG Approval (`LOG_APPROVALS` access block = copy of `CEO_APPROVALS`, approver swapped).
8. **Schema APPROVED:** 4 `log_approval*` tables, LOG-001 sequence, `log_approval_id` on `acc_payment_tickets` + `acc_payment_releases`, status `FOR_LOG`. One clean `.sql`, CREATE IF NOT EXISTS / safe ALTERs, no information_schema verification.

## Recommended approach: copy with a new prefix and leave LGT files alone
**Literal copy of the LGT helper + 4 pages under a new `loa_` prefix, reusing every table-free helper.** Do not parameterise the live LGT helper.

Why not one parameterised helper keyed by a "kind":
- `helpers/ceo_approvals.php` hardcodes the 4 table names in about 60 queries. `ca_ready()` uses a function-static cache (`:37`) that breaks as soon as two kinds share it. `ca_next_no`, `ca_bulk_delete`, `ca_treasury_*` and `ca_list` all embed `ceo_approval*`.
- About 140 existing check assertions (`tasks/ceo-approval-tickets`, `lgt-*`, `accounting-payment-lgt`) call `ca_*` directly. Rewriting a live module risks LGT, the boss's daily tool.
- Cost: about 2,000 duplicated lines. Accepted; merge goes under Later.

Rules for the copy:
- New prefix `loa_`. Table-free helpers are **called, not copied**: `ca_request_types`, `ca_type_label`, `ca_priorities`, `ca_statuses`, `ca_picker_groups`, `ca_manager_heads`, `ca_requesting_groups`, `ca_group_of`, `ca_clean_input`, `ca_form_style`, `ceaf_title`, `ca_real_admin`, plus `ap_*` (rows/exec/tx/store_files/form_token). `helpers/log_approvals.php` does `require_once helpers/ceo_approvals.php` (read-only use).
- Copied: everything that touches a table or names the approver (`ready`, `get`, `logs`, `involved`, `can_view`, `can_decide`, `actor`, `next_no`, `log`, `create`, `insert_request`, `decide`, `resubmit`, `cancel`, `reopen`, `revise`, `mark_done`, `bulk_delete`, `treasury_*`, `releases`, `acc_*`, `release_paid`, `list`, `to_act`, `counts`, `dash_rows`, `dash_model`, `form_card_html`, `approved_*`).
- `loa_actor()`: `is_approver = ordesk_is_log_approver()` replaces `is_ceo`; `can_request = !is_approver && !is_admin && level('LOG_APPROVALS') === 'MANAGE'` (CEO has NONE on `LOG_APPROVALS`, see access block). `loa_can_decide` = `is_approver || is_admin`.
- Every copied user-visible string says **LOG**, never LGT.

## MVP (build now)
### New files
| File | Copy of | Notes |
|---|---|---|
| `helpers/log_approvals.php` | `helpers/ceo_approvals.php` | `loa_*`; tables `log_approval*`; upload subfolder `log_approvals`; `loa_display_no` -> `LOG-001` |
| `log_approvals.php` | `ceo_approvals.php` | modes new/queue/involved/view/dashboard/delete; module key `LOG_APPROVALS` |
| `log_approval_form.php` | `ceo_approval_form.php` | printable approved form, "Approved by LOG" |
| `log_approval_file.php` | `ceo_approval_file.php` | serves ONLY `private_storage/log_approvals/` (realpath + prefix check, `loa_can_view` IDOR re-check, same headers/CSP) |
| `log_approved_forms.php` | `ceo_approved_forms.php` | approved forms list + batch PDF |
| `migrations/V2_xxxx_log_approvals.sql` | DDL below | approved; John imports it |
| `tasks/log-approval/check.php` | mirrors `tasks/ceo-approval-tickets` + `lgt-bulk-delete` + `lgt-approved-forms` + `lgt-treasury` | own fixture DB, dropped at the end |

CSS/JS reuse: `assets/ceo_approvals.css`, `assets/lgt_dashboard.js` as they are. `assets/lgt_approved.js` hardcodes `ceo_approval_file.php` (`:38,:185`) and `ceo_approved_forms.php` (`:156`): add an optional `data-ap-base` read with the LGT URLs as default, so LGT output stays identical.

### Shared files edited (additive; LGT behaviour unchanged except the 2 guards named)
| File:line | Change |
|---|---|
| `helpers/access.php` (new, near `ordesk_is_ceo`) | `ORDESK_LOG_APPROVER_EMAILS` constant + `ordesk_is_log_approver()` |
| `helpers/access.php:676-679` | New `LOG_APPROVALS` block = copy of CEO_APPROVALS, approver = `ordesk_is_log_approver()`; CEO role gets NONE for `LOG_APPROVALS` |
| `helpers/access.php` CEO_APPROVALS block | LOG approver gets NONE for `CEO_APPROVALS` (guard, Decision 2) |
| `helpers/access.php:792` | `"LOG_APPROVALS" => "LOG_APPROVALS"` |
| `sidebar.php:2055-2071` | Inside the existing `$sb_cea_html` capture, insert the "LOG Approval" link BEFORE the LGT link (echoed into all 14 Home variants + collapsed/mobile: one edit). Shown only if `ordesk_can_access_module("LOG_APPROVALS")`; mode pick: queue for LOG approver/Admin, involved when open receiver rows, else new |
| `helpers/live_notifications.php:197, :282` | Add `LOG_APPROVALS` to the module list + signature tables (`log_approvals`, `log_approval_involved`) |
| `helpers/live_notifications.php:918-977` | Copy the block for `log_approval*`. Local `LOG-` formatter. Approver branch keyed on `ordesk_is_log_approver()`, not `$_SESSION['role']==='CEO'` (`:931`) |
| `helpers/live_notifications.php:1212-1216` | Same one-badge-per-request dedup for `LOG_APPROVALS` |
| `assets/ordesk-live-notifications.js:87, 412-415, 433, 490` | Map `log_approvals.php` -> `LOG_APPROVALS`, badge selector `a[href^='log_approvals.php']`, view redirect |
| `push_worker.php:26` | Add `LOG_APPROVALS` to the hardcoded module list |
| `helpers/admin_user_control.php:304` | Menu preview gets "LOG Approval" above "LGT Approval" for the same roles |
| `dashboard.php:832-851, 1560` | LOG approver home card: LOG pending count + "LOG Approvals" link (LOG approver only; CEO card unchanged) |

### Accounting Payments + Treasury (LOG's own flow; separate build slice, last)
Today (LGT): `acc_payment_tickets.ceo_approval_id`, `acc_payment_releases.ceo_approval_id` (unique `uq_apr_ca_no`), status `FOR_LGT`, `ap_send_lgt` (`helpers/accounting_payments.php:461`), 50k auto-route `ORDESK_PAYMENT_LGT_LIMIT` (`:7`, `:427`), LGT releases table `accounting_payments.php:451-470`, `ca_release_paid` (`:92`).
LOG (new, parallel, no amount limit):
- Status `FOR_LOG` ("For LOG Approval") in `ap_statuses` (`:10`), chip list (`accounting_payments.php:491`), dashboard counters (`dashboard.php:592, 1422-1431`).
- `ap_send_log` + "Send to LOG" button next to "Send to LGT" (`accounting_payments.php:380`), allowed for ANY amount. Creates a PENDING LOG row linked by `log_approval_id`. LOG approve -> ticket APPROVED; return/decline mirror LGT.
- Cash Management: a separate table "LOG requests" (copy of `:451-470`) fed by `loa_treasury_list`; `loa_release_paid` action. LGT table stays "LGT requests".
- Approved LOG requests can be sent to Accounting with no amount check.
- Bell keys: "G" for LOG releases (LGT uses "L", tickets "R").
- LGT columns, statuses, 50k rule and queries are not changed.

### DDL (APPROVED; one .sql, no verification queries)
```sql
CREATE TABLE IF NOT EXISTS log_approvals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    approval_no VARCHAR(20) NOT NULL UNIQUE,
    requester_id INT NULL, requester_name VARCHAR(190) NULL, requester_email VARCHAR(190) NULL,
    requester_department VARCHAR(100) NOT NULL, requester_group VARCHAR(100) NOT NULL, requester_branch VARCHAR(20) NULL,
    description TEXT NOT NULL,
    request_type VARCHAR(30) NULL, request_type_other VARCHAR(80) NULL,
    payee VARCHAR(180) NULL,
    priority VARCHAR(10) NOT NULL DEFAULT 'NORMAL', priority_reason VARCHAR(255) NULL,
    date_needed DATE NULL, budget_amount DECIMAL(14,2) NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'PENDING',
    ceo_comment TEXT NULL,            -- same column name as LGT so copied queries stay 1:1; holds LOG's comment
    decided_by INT NULL, decided_at DATETIME NULL,
    file_path VARCHAR(255) NULL, file_name VARCHAR(255) NULL, file_mime VARCHAR(120) NULL, file_size INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_la_status_updated (status, updated_at),
    INDEX idx_la_dept_status (requester_department, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS log_approval_involved (
    id INT AUTO_INCREMENT PRIMARY KEY, approval_id INT NOT NULL, department VARCHAR(100) NOT NULL,
    sort_no TINYINT NOT NULL DEFAULT 1, status VARCHAR(6) NOT NULL DEFAULT 'OPEN',
    done_by INT NULL, done_note VARCHAR(500) NULL, done_at DATETIME NULL,
    UNIQUE KEY uq_lai_approval_dept (approval_id, department),
    INDEX idx_lai_dept_status (department, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS log_approval_logs (
    id INT AUTO_INCREMENT PRIMARY KEY, approval_id INT NOT NULL, approval_no VARCHAR(20) NULL,
    action VARCHAR(40) NOT NULL, details TEXT NULL, old_status VARCHAR(12) NULL, new_status VARCHAR(12) NULL,
    actor_id INT NULL, actor_email VARCHAR(190) NULL, role VARCHAR(40) NULL, department VARCHAR(100) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_lal_approval (approval_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS log_approval_seq (
    id TINYINT NOT NULL PRIMARY KEY, last_no INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO log_approval_seq (id, last_no) VALUES (1, 0);

-- Accounting link (shared tables, additive, nullable):
ALTER TABLE acc_payment_tickets  ADD COLUMN IF NOT EXISTS log_approval_id INT NULL, ADD INDEX IF NOT EXISTS idx_acc_log (log_approval_id);
ALTER TABLE acc_payment_releases ADD COLUMN IF NOT EXISTS log_approval_id INT NULL AFTER ceo_approval_id,
                                 ADD UNIQUE KEY IF NOT EXISTS uq_apr_log_no (log_approval_id, release_no);
```
`status` columns are VARCHAR, so `FOR_LOG` needs no ALTER. (`ADD INDEX IF NOT EXISTS` / `ADD COLUMN IF NOT EXISTS` are MariaDB syntax; Homer confirms the live server is MariaDB, else use the project's existing safe-ALTER pattern.)

### Numbering, files, keys
- Sequence: `log_approval_seq` row 1, `last_no=last_no+1` inside the transaction (copy of `ca_next_no` `:305`), stored `LOG-0001`, shown `LOG-001`. Resets only via System Admin bulk delete "reset" when the table is empty (copy of `:493`).
- Uploads: `ap_store_files(..., 'log_approvals', ...)` -> `private_storage/log_approvals/`. The file endpoint rejects any other prefix.
- Module key `LOG_APPROVALS`; bell kinds `LOG_PENDING`, `LOG_CANCELLED`, `LOG_DONE`, `LOG_UPDATE`, `LOG_ACT`, `LOG_RELEASE_PAID`, `LOG_COMPLETE`, `LOG_ACC_RETURN`.

### Role / permission matrix
| Actor | LOG_APPROVALS | CEO_APPROVALS (LGT) | Decide LOG | Request LOG | Bulk delete LOG |
|---|---|---|---|---|---|
| LOG approver (listed email) | VIEW, all LOG | NONE | yes | no | no |
| LGT/CEO boss | NONE | unchanged | no | no | no |
| System Admin (own / acting) | VIEW, all LOG | unchanged | yes (testing) | no | yes (`ca_real_admin`) |
| Staff / Manager / TC incl. SilverWorks | MANAGE: own + own section + receiving once APPROVED | unchanged | no | yes | no |

## Later (not now)
- Merge LGT and LOG into one kind-keyed helper: big refactor of a live module; only once both are stable.
- Generic "N bosses" engine: nobody asked; two bosses do not justify it.
- Combined "All approvals" inbox: John wants them never mixed.
- Admin UI to edit the LOG approver list: one constant is enough for one person.
- Renaming `ceo_comment` / `CEO-0001` storage: cosmetic, touches live data.

## Acceptance criteria
1. With the SQL imported and LOG's email on the list, a staff user (e.g. SilverWorks) opens "LOG Approval", submits `LOG-001`; only LOG sees it in his queue, approves with a priority; receiving sections get "Action needed" and mark Done. Return, decline, resubmit, cancel, reopen, revise behave like LGT.
2. The CEO account sees no LOG link, no LOG bell, no LOG count; the LOG account sees no LGT link, no LGT bell, no LGT count; direct URL `ceo_approvals.php` as LOG and `log_approvals.php` as CEO are denied.
3. LGT is unaffected: `ceo_approval_seq` does not move, no row in `ceo_approvals`. All existing checks pass **unchanged**: `tasks/ceo-approval-tickets` (incl. `:309` CEO module_counts = only `CEO_APPROVALS`), `lgt-approved-forms`, `lgt-bulk-delete`, `lgt-treasury` (a/form/p), `lgt-treasury-flow`, `accounting-payment-lgt`, `lgt-request`, `admin-ticketing` (`:329,:331`).
4. Sidebar for requester roles: "LOG Approval" directly above "LGT Approval" in every Home variant, collapsed and mobile; each link has its own badge.
5. A LOG attachment is stored under `private_storage/log_approvals/`; `log_approval_file.php?id=` returns 403/404 for a user who cannot view it and never serves a `ceo_approvals/` path.
6. Bell/push: LOG items under `LOG_APPROVALS`, one badge per request, badge clears on open, push works (push_worker list).
7. Only the real System Admin can bulk delete LOG rows (involved + logs + files); "reset" restarts LOG-001 only when empty.
8. Approved forms page + batch PDF work for LOG with LOG numbers and attachments.
9. Accounting: "Send to LOG" works for a ticket of any amount (test PHP 1,000 and PHP 250,000) -> `FOR_LOG` + PENDING LOG row; LOG approve -> ticket APPROVED; LOG releases show only in "LOG requests"; mark paid -> LOG request Complete. A ticket of PHP 50,000+ still auto-routes to LGT only, never LOG.
10. Without the SQL imported, LOG pages show "LOG Approvals is not set up yet." and LGT/Accounting pages do not error. With an empty approver list, nobody can decide LOG (only System Admin) and no error.
11. All UI text English, LOG wording on every LOG surface, no "LGT" on LOG screens and vice versa. `php -l` passes; `tasks/log-approval/check.php` passes.

## Impact / Heads-up
| Area | Why it could break | How to check |
|---|---|---|
| LGT access for CEO | New guard in CEO_APPROVALS block could deny the real CEO if the list is wrong | check.php: CEO email not listed -> CEO_APPROVALS level unchanged; `ceo-approval-tickets` passes unchanged |
| Sidebar, 14 Home variants + collapsed/mobile | One shared `$sb_cea_html` block (`sidebar.php:2055-2083`); Monthly Supplies/Admin Tickets appended at `:2080`, so insertion order matters | render desktop + collapsed + mobile; LOG above LGT |
| Accounting Payments / Cash Management | Shared tables + status list; a wrong `FOR_LOG` path can strand tickets; 50k auto-route must stay LGT | `accounting-payment-lgt` unchanged + criterion 9 |
| Shared JS `lgt_approved.js` | Hardcoded LGT URLs; param change could alter LGT output | `lgt-approved-forms` check unchanged |
| Push / bells | `push_worker.php:26` hardcoded list; `live_notifications.php:931` keys on role CEO | criteria 2 and 6 |

## Suggestions (bug-preventing, optional)
- check.php asserts both ways: a LOG action never writes `ceo_approval*`, an LGT action never writes `log_approval*`.
- System Check row: "LOG approver list" shows the listed email(s), whether each account exists, is active, and does not have role CEO.
- Different chip colours for "LOG-" and "LGT-" numbers in Accounting.

## UI preview (sidebar, requester roles; desktop, collapsed, mobile)
```
Desktop                     Collapsed      Mobile menu
Home                        [H]            Home
LOG Approval        (1)     [LOG] 1        LOG Approval    (1)
LGT Approval        (3)     [LGT] 3        LGT Approval    (3)
Monthly Supplies            [MS]           Monthly Supplies
Admin Tickets ...           [AT]           Admin Tickets ...

LOG approver account          CEO account
Home                          Home
LOG Approval (5)  <- queue    LGT Approval (3)  <- queue
(no LGT link)                 (no LOG link)
```
Pages: 1:1 copy of LGT pages, titled "LOG Approvals" / "LOG Approval - New Request".
Better ideas (optional):
1. (Recommended) Different nav icon or accent colour for LOG, so the two stacked links are not twins.
2. "Approver: LOG" line under the form title to prevent filing to the wrong boss.
3. Later only: none mixing LOG and LGT (John: never mixed).

## Open questions (non-blocking)
1. What is LOG's ORDESK login email (and is it a separate non-CEO account)? Build uses a placeholder in `ORDESK_LOG_APPROVER_EMAILS` until John gives it.
