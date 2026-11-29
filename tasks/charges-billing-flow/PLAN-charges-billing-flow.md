# PLAN: Charges Billing Flow (MVP)

Spec: `SPEC-charges-billing-flow.md` (approved by John 2026-11-27). The schema (ADD COLUMN only, one clean `.sql`) and the new module key `CHARGES_SUBMIT` are approved.
Where this plan and the spec differ, John's decisions win (vault NEXT.md lines 16-21, rounds 1-4).
Agents: **V** = veronica (backend), **K** = karen (UI, impeccable + frontend-ui-engineering). Ponytail full. No commit or deploy.

## Decisions locked (override the spec)
- Each dept/section/branch sees ONLY its own charges. Admin and Audit see everything. Glaiza (Audit Manager) is unchanged; she only gains the Head Office view with Department + Section columns.
- Audit TC/Manager are NOT branch-scoped. Spec item 3 "Audit TC/Manager: branch IN" is DROPPED. The 6-branch scope is for **ADL** (Cherry).
- Retail sees the Audit-made charges on its own branch, including the AR. These rows are read-only and appear only when APPROVED or legacy NULL.
- Every submit or resubmit sends a bell to BOTH Billing AND Audit. Only Billing (and Admin) can Approve or Return.
- Withdraw = submitter sets `status='CANCELLED'`, `billing_status='CANCELLED'`, and a reason is required. Billing and Audit see it as history together with the reason.
- H.O scope = department + section. A dept MANAGER sees every section of the department, a section MANAGER/TC sees their own section, and STAFF see their own `created_by` rows.
- Bulk and Import stay Audit-only and their rows stay `billing_status NULL` (Q4 parked).
- Dashboard and Download Report totals count only `billing_status IS NULL OR billing_status='APPROVED'`.
- The ADL scope also applies to the shared Charges Dashboard and Download Report. Billing, HR and MIS keep today's dashboard view.

## ADL branch list (Q2): where it lives
Grep found no per-user branch assignment:
- `admin_users_control.php:75` `$workspaceOptions` is only a filter.
- `helpers/card_approvals.php:400` matches the name 'CHERRY' only as a fallback.
- `helpers/access.php:289` `ordesk_is_adl_team()` = department ADL.
- `helpers/telegram_adl.php:11` is the bot `Adlocampos_bot`, so ADL today = the Ocampos area.

**Proposal (no schema):** add one constant list in `helpers/charges_monitoring.php`, `acm_adl_scope_branches()` returning `['OMEG','OMOA','OGAL','OBIC','ORMI','OFAR']`. It applies to every `ordesk_is_adl_team()` user. Add the comment `// shortcut: all ADL accounts = Ocampos 6; upgrade to an admin-editable table when a second ADL area exists`.
- These codes exist in the Directory: `helpers/charges_entry_catalog.php:226-259`, group OCAMPOS.
- The Directory group OCAMPOS is NOT used as the list, because it holds at least one more branch (line ~251).
- The alternative, a table `charge_scope_branches(user_id, branch_code)` plus an admin screen, would be a new table. That is outside the "ADD COLUMN only" approval, so it is listed in Later and the Open questions.

## $action whitelist (charges_monitoring.php:253-645; plus new actions)
| Action (line) | Allowed | Notes |
|---|---|---|
| save_record (253) NEW | anyone with CHARGES_SUBMIT view `entry` | Non-Audit: branch must be a Directory branch (273-276 rule applies to ALL non-Audit). Retail: forced to `ordesk_current_branch()`, tampered = reject. `save_mode=POSTED` is ignored for everyone: new = DRAFT + SUBMITTED |
| save_record (253) EDIT | Audit: DRAFT with billing_status NULL (today). Submitter scope: only when billing_status='RETURNED' | The edit becomes a resubmit (see below) |
| post_record (413) | Audit only | Blocked when billing_status IN ('SUBMITTED','RETURNED') |
| cancel_record (417) | Audit only (today) | Unchanged for legacy/approved rows |
| reverse_record (421) | Audit only | Unchanged |
| add_settlement (435) | Audit only | Unchanged |
| save_bulk_records (470) | Audit only | Rows stay NULL |
| delete_imported_audit_data (593) | `$canResetAuditImport` (today) | The WHERE also gets `billing_status IS NULL` |
| upload_import / commit_import / undo_import (609/623/641) | Audit only | Rows stay NULL |
| billing_resubmit NEW | creator, or same dept+section MANAGER/TC, or same retail branch; must be in scope | RETURNED -> SUBMITTED, resubmit_count+1 |
| billing_withdraw NEW | same as resubmit | SUBMITTED/RETURNED -> CANCELLED, reason 5-500 |
| billing_return NEW | Billing or Admin | SUBMITTED -> RETURNED, reason 5-500 |
| billing_approve NEW | Billing or Admin | SUBMITTED -> APPROVED + status POSTED, posted_by/at, AR required |
| billing_replace_ar NEW | Billing or Admin | APPROVED only, logged |
| ar_download GET NEW | anyone with the row in scope | Re-runs the scope check |
Any action not in this table returns 403 for non-Audit users. Unknown actions keep today's behaviour for Audit.

## Tasks

### Phase 1: Foundation (V)
**T1 Schema: migration + ensure_schema** (V, needs John approval: already approved, ADD COLUMN only)
- Files:
  - NEW `migrations/V2_xxx_charges_billing.sql`. Check `migrations/` for the next free number.
  - `helpers/charges_monitoring.php:539-780` (`acm_ensure_schema` add-column list, near 768).
- Change: add the 10 columns and 2 indexes from spec item 5. Also add `billing_status` value `CANCELLED` (VARCHAR, so no enum change is needed). The `.sql` is plain `ALTER TABLE ... ADD COLUMN`, with no information_schema and no verification queries.
- Check: `php -l`. The ensure_schema runs twice on the fixture DB without error.

**T2 `acm_actor()` + `acm_scope_where()`** (V, needs John approval: permission scope)
- Files: `helpers/charges_monitoring.php` (new functions after `acm_ensure_schema`, ~780).
- Change:
  - `acm_actor()` returns `kind` (ADMIN / AUDIT / BILLING / ADL / DEPT_MANAGER / SECTION_MANAGER / STAFF / RETAIL) plus uid, dept, section, branch.
  - `AUDIT` reuses the `$isAudit` rule from charges_monitoring.php:28.
  - `BILLING` reuses the dept rule at `helpers/admin_user_control.php:314`.
  - `RETAIL` uses `ordesk_is_branch_user()` (access.php:205) and `ordesk_current_branch()` (access.php:161).
  - `ADL` uses `ordesk_is_adl_team()` (access.php:289).
  - Section source: Grep `users` for a section column (commit a967625 "SYSTEM ADMIN DEPT AND SECTION"). If there is none, section = '' and section managers fall back to department scope. Report this.
  - Pattern: `ap_actor()` at helpers/accounting_payments.php:40.
  - `acm_scope_where($conn, $actor, $alias='c')` returns:
    - ADMIN/AUDIT/BILLING: `1=1`
    - ADL: `c.branch_section IN (6)`
    - DEPT_MANAGER: `c.submitter_department=dept`
    - SECTION_MANAGER: `+ AND c.submitter_section=sec`
    - STAFF: `c.created_by=uid`
    - RETAIL: `(c.submitter_branch=br OR (c.branch_section=br AND (c.billing_status IS NULL OR c.billing_status='APPROVED')))`
  - Also add `acm_actor_can($actor, $actionOrView)` holding the whitelist above.
- Check: `php -l`. The check.php scope group covers this.

**T3 Module key `CHARGES_SUBMIT`** (V, needs John approval: already approved)
- Files:
  - `helpers/access.php:354-355` (module list, `always_on` like CHARGES_DASHBOARD)
  - `helpers/access.php:551` area (module access)
  - `helpers/access.php:648` area (manage level)
- Change: CHARGES_SUBMIT is always on for logged-in users. CHARGES_MONITORING is left untouched, so the Audit grant stays as it is.
- Check: `php -l`. Grep that `CHARGES_MONITORING` callers are unchanged.

### Checkpoint A: `php -l` T1-T3, schema runs on the fixture.

### Phase 2: Flow (V)
**T4 Gate + view whitelist** (V)
- Files: `charges_monitoring.php:20-29` (gate), `:230-238` (view list).
- Change:
  - Line 20 becomes `ordesk_require_module_access('CHARGES_SUBMIT', ...)`.
  - Line 21 keeps `ordesk_require_module_manage_on_post("CHARGES_MONITORING")` ONLY for Audit-only actions. Move it into the action dispatch, after the whitelist.
  - Remove the hard `ordesk_forbidden` at :29. Replace it with `$acmActor = acm_actor(); if kind===''` forbidden.
  - Views: add `my` and `billing`. If a view is not allowed, redirect to the first allowed view (STAFF -> entry, Billing -> billing). There must never be a blank page.
  - Keep `require_csrf_for_post()` (:22) first.
- Check: `php -l`. Scenario "STAFF ?view=records -> redirect".

**T5 Scope on list + record + every POST id** (V)
- Files:
  - `charges_monitoring.php:67-77` `acm_get_record`: add the `$scope` param and AND it into the WHERE.
  - `:183` `$where = ['1=1', acm_scope_where(...)]`.
  - `:259/264, 408-409, 438-439`: pass the scope. Out of scope = "Charge record not found."
- Check: scenario "guessed record= id -> not found".

**T6 New entry -> SUBMITTED + submitter fields** (V)
- Files: `charges_monitoring.php:253-403` (save_record).
- Change:
  - Non-Audit users: `$detailsEntry` Directory check for all entries. Retail branch is forced and tampering is rejected. `$postNow=false`.
  - On INSERT (:390-392), add `billing_status='SUBMITTED'` and `submitter_department/section/branch` taken from `acm_actor()` (session, never POST).
  - Audit new entries also go in as SUBMITTED.
  - On UPDATE (:376-384): non-Audit only when `billing_status='RETURNED'`, then set SUBMITTED and `resubmit_count+1`.
  - Add the idempotent token `ap_form_token*` (helpers/accounting_payments.php:425-446).
- Check: transitions group.

**T7 Billing transitions + post block** (V)
- Files: `charges_monitoring.php:405-433` (post block) and a new action block after :433.
- Change:
  - post_record: throw when billing_status is SUBMITTED or RETURNED.
  - New actions billing_return / billing_approve / billing_resubmit / billing_withdraw / billing_replace_ar.
  - Each one: lock with `acd_lock`, scoped `acm_get_record`, check the from-state, `UPDATE ... WHERE billing_status=<from>` with affected_rows=1, then `acd_log` (old/new, reason, actor), commit. Follow `ap_transition` (helpers/accounting_payments.php:223).
  - Approve also sets `status='POSTED'`, posted_by/email/at, `acd_sync`.
  - AR: `ap_store_files($_FILES['ar'], true, 'AR', 1, 'charge_billing')` (accounting_payments.php:154).
  - Withdraw also sets `status='CANCELLED'` and reason into billing_reason + log.
- Check: transitions group, plus a non-Billing approve -> 403.

**T8 AR download endpoint** (V)
- Files: `charges_monitoring.php` GET handler near :240 (`?ar=<id>`), or reuse the accounting payment file download. Grep `ap_store_files` callers for the download file and copy its headers and path guard.
- Change: scoped `acm_get_record`, then stream the file with the path inside the storage root.
- Check: an out-of-scope user gets "not found".

**T9 Delete-imported guard** (V)
- Files: `helpers/charges_monitoring.php:2336` `acm_delete_imported_audit_data` WHERE, and the cleanup refs in `admin_data_cleanup.php` (Grep `audit_charge_monitoring`).
- Change: add `AND billing_status IS NULL`.
- Check: Grep the WHERE clauses.

### Checkpoint B: `php -l` all, check.php group 1 (transitions) passes.

### Phase 3: Dashboard + notifications (V)
**T10 Dashboard/Download Report totals + ADL scope** (V)
- Files: `audit_dashboard.php:681-688` (`$scopeRows` query, the single source for KPIs, charts, export :717 and the Download Report).
- Change:
  - Append `AND (c.billing_status IS NULL OR c.billing_status='APPROVED')`.
  - For ADL only, append `acm_scope_where`. Billing, HR and MIS are unchanged.
  - Also scope the option lists at :528-587 for ADL, so no other branch names leak. Minimal fix: filter `$areaOptions`/branch options through the scope.
- Check: group 3, totals before = after on legacy rows. ADL sees only the 6.

**T11 Bell + sidebar badge** (V)
- Files:
  - `helpers/live_notifications.php:80-100` (ctx: add is_billing, is_audit)
  - a new block after the billing_tickets block (:688-718), using `ordesk_live_add` (:120)
  - `sidebar.php:1009` (pending count)
- Change:
  - Billing and Audit get SUBMITTED items (actionable for Billing, info for Audit) and CANCELLED from the last 7 days, with the reason.
  - The submitter scope gets RETURNED (actionable, with the reason) and APPROVED from the last 7 days.
  - Badge: Billing = SUBMITTED count, submitter = RETURNED count. The Audit count must not double-count.
- Check: count per role in check.php group 2.

### Checkpoint C: `php -l` all, check.php all 3 groups.

### Phase 4: UI (K)
Rules for every K task:
- Read vault `rules/ui-global-overrides.md` first and prefix CSS with the page class.
- Tabs wrap. No drawers, no horizontal scroll, no scrollbars inside cards.
- Status cards are not filters.
- English only.
- Render desktop + mobile once before the ZIP.

**T12 Sidebar per role** (K)
- Files: `sidebar.php:2554-2571` (Audit block, unchanged) plus a new Charges group for non-Audit kinds, near the read-only Dashboard link :2803 / :283.
- Change: use `acm_actor_can`.
  - Billing: Dashboard, Billing Review, Records.
  - Dept/Section manager: New Entry, Records.
  - STAFF: New Entry, My Entries.
  - Retail: New Entry, Records.
  - ADL: Dashboard (scoped) + Records, read-only.
  - Hide items in BOTH the sidebar and the page tabs.
- Check: collapsed sidebar (105px), mobile, Admin Access banner, role-hidden items.

**T13 Page tabs + Records views** (K)
- Files: `charges_monitoring.php` view tabs/records markup (Grep `view=records` in the HTML section, after :650).
- Change:
  - Page tabs come from `acm_actor_can`.
  - Wrap tabs: Branch (Retail) = `area_ho<>'H.O'`, Head Office = `area_ho='H.O'`. Retail and STAFF never get H.O.
  - H.O table adds Department + Section columns (Glaiza).
  - Add a Billing chip column and a Billing-status filter (Submitted/Returned/Approved/Cancelled/Legacy) to the existing checkbox filter.
  - "My Entries" = the same Records table with the STAFF scope (spec Better idea 1).
- Check: render desktop + mobile, last column inside the card.

**T14 Billing Review queue + detail actions** (K)
- Files: `charges_monitoring.php` record detail panel (Grep `record=`/detail markup), `assets/charges_monitoring.css` (if present, else the page `<style>`, prefixed).
- Change:
  - The queue is Records filtered to SUBMITTED.
  - The inline detail panel has [Return] (reason textarea 5-500) and [Approve + AR] (one file).
  - Submitter on RETURNED: a reason banner at the top of the edit form, plus [Resubmit] and [Withdraw].
  - AR link for in-scope users.
  - Statuses read "Submitted / Returned / Approved / Cancelled / Approved (legacy)".
- Check: render, mobile actions stack full width.

### Checkpoint D: `php -l` batch + check.php, render (2 shots), then delete the shots.

## check.php (`tasks/charges-billing-flow/check.php`, own fixture DB, drops it at the end; max 3 groups)
1. **Transitions**:
   - new non-import = DRAFT+SUBMITTED
   - return without a reason fails, with a reason -> RETURNED
   - resubmit -> SUBMITTED, count 1
   - approve without AR fails, with AR -> APPROVED+POSTED
   - withdraw -> CANCELLED with the reason
   - post_record blocked on SUBMITTED
   - non-Billing approve -> 403/exception
   - wrong from-state -> 0 rows
2. **Scope per role**: fixtures Admin, Audit, Billing, ADL (fixture user dept ADL, role STAFF), dept MANAGER, section MANAGER, STAFF, Retail OMOA.
   - Assert the row ids visible through `acm_scope_where`.
   - Assert that `acm_get_record` on an out-of-scope id = null.
   - ADL sees only the 6 branches.
   - Retail sees Audit-made APPROVED/legacy on OMOA, but not SUBMITTED.
   - Assert the badge counts.
3. **Legacy + totals**:
   - NULL rows are never in the Billing queue and are shown as "Approved (legacy)".
   - Dashboard total query (T10 clause) on legacy-only fixture = the same as before.
   - SUBMITTED/RETURNED are excluded. APPROVED is included.
   - Delete-imported never touches non-NULL rows.

## Impact / Heads-up (rules/impact-heads-up.md)
1. `audit_dashboard.php:685` + Download Report/export :717 -> the totals and ADL scope change there -> check Audit/Billing/HR/MIS totals unchanged on legacy data and ADL = 6 branches (check.php group 3).
2. `ordesk_require_module_manage_on_post("CHARGES_MONITORING")` (:21) moving into dispatch -> a missed action would open to non-Audit users -> the whitelist table + a default 403 for non-Audit, checked in group 1.
3. `sidebar.php:1009` badge + `:2554-2571` / `:2803` -> double badge or dead links per role -> check collapsed/mobile/admin banner + role-hidden items in tabs.
4. `helpers/charges_details.php` / `charges_items.php` / `adjustment_dimensions.php` read child rows by parent id -> they inherit the scope only through `acm_get_record` -> Grep for direct `FROM audit_charge_monitoring WHERE id=` reads in those files.
5. `admin_data_cleanup.php` + `acm_delete_imported_audit_data` (:2336) -> must never delete flow rows -> T9 WHERE.
Also: `abc_load_historical_audit_branches` (helpers/audit_branch_catalog.php:227) is safe because T6 forces Directory branches for non-Audit.

## Later (not now)
- Admin-editable ADL branch table: one ADL area today, so a constant is enough; it would need a new table.
- Bulk/Import for other departments: Q4 parked by John.
- Multiple AR files / AR numbering: one file does the job.
- Telegram/email alerts: bell + badge are enough.
- Backfill submitter_department on legacy rows: free-text branch_section cannot be mapped.
- Billing SLA dashboard: wait for real volume.

## Open questions (John)
1. ADL scope: is it OK that EVERY ADL-department account gets the 6 Ocampos branches (a constant in code, no new table)? Or are there other ADL accounts with different branches? (Reco: constant now.)
2. Section source: if the `users` table has no section column, is department-only scope OK for H.O MANAGERs until sections exist? (Homer could not confirm the column within budget. Veronica checks this in T2 and reports.)
