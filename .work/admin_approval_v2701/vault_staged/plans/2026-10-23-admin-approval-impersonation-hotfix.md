---
tags: [patch, stock-control, barcode, feedback, impersonation, checkpoint]
date: 2026-10-23
version: V2.701
status: localhost-validated-live-deployment-pending
---
# Installation Feedback - System Admin impersonation approval hotfix

## Patch information
- Owner approved GO PATCH and confirmed V2.700 is installed on live hosting on 23 October 2026.
- Module: Stock Requests > Barcode Requests > Installation Feedback.
- Root cause: helpers/barcode_feedback.php bfi_review compared both effective reviewer/original actor IDs with submission actors; a matching real Admin was rejected by the general self-review guard.
- Modified runtime: helpers/barcode_feedback.php (bfi_review_context, bfi_can_review, bfi_review); helpers/barcode_feedback_view.php (review history attribution and patch-v2.701-admin-approval-impersonation sentinel). Local-only RULES.md rule update is excluded from the hosting patch.
- Verify current ACTIVE database user/actor identities and consistent ACCESS mode/target. Acting context must have the existing server-created OPEN_WORKSPACE audit transition within the original workspace-start window. Missing/mismatched identity/audit data denies reviewer authority; no client actor/role flags confer privilege.
- Verified System Admin direct/acting-as-Stock may override only Installation Feedback self-review; direct Stock permission and non-admin self-review restrictions remain. Unauthorized departments/branch/view-only/inactive/malformed contexts stay denied. Existing effective module access still governs the workspace; no global admin actor bypass.
- Both Approve and Request Update use the same checks. Canonical database identities are stored in existing effective actor and original actor columns, alongside decision, remarks, request/submission and timestamp. History displays actual actor email/ID acting as effective Stock user.
- CSRF, photos, receipts, quantities, workflow status computation, locking/version checks, idempotency and unrelated approvals are retained. No database structure/migration, asset or cache version change.

## Testing
- PASS: two changed PHP files linted.
- PASS: 3 isolated synthetic localhost HTTP/database groups covering requested Tests 1-7; 50 assertions. Actual stock_requests.php review controller and existing ordesk_admin_open_workspace helper used.
- Direct Stock/Direct Admin/Admin acting as Stock approve; Admin-origin/effective-user overlaps are accepted only for verified Admin. Test 6 yields Verified Installed 2, Pending Verification 0, COMPLETED; barcode delivery remains RECEIVED.
- Request Update for all three authorized contexts rejects empty reason and preserves reason/NEEDS_UPDATE/verified quantity. Unauthorized endpoint callers, forged direct Admin role, forged MIS actor role, fabricated acting context, mismatched target, inactive Admin, effective branch and view-only Stock denied. Non-admin direct/acting self-review remains blocked; legitimate non-admin Stock workspace can review others.
- Invalid CSRF, stale version, foreign submission denied; idempotent replay stays one review. Visible HTML history contains actual Admin plus effective Stock identity. Existing Prepare/Mark Ready synthetic regression passed.
- First test harness launch failed before assertions because its explicit personnel_access include was missing; harness corrected, final run passed. No product defect or subsequent runtime edits were needed.
- Source data preservation: 13 relevant live-local source table checksums unchanged before/after. Only synthetic scratch data changed; scratch database removed and temporary loopback server stopped.
- NOT RUN: real-user credential login, browser/mobile visual review, actual photo upload, concurrency race rehearsal, live hosting file fetch/execution/application.
- Evidence: .work/admin_approval_v2701/RESULTS.json; PRESERVATION.json; PACKAGE_CHECK.json. Synthetic tests do not establish live UAT.

## Deployment
- Files: Desktop/Codex/ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch and ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023_README.md.
- Latest affected code hunks only, two helpers; no complete PHP files, old patch, secret, fixture, SQL or ZIP. Local RULES.md update is not in the hosting diff.
- Baseline: owner-confirmed V2.700; packaged ZIP SHA-256 b8d127322b5fd2eb5ab524943dd87a4f53446fea0052d5163cb1d91bea55a234. Both before-files matched exactly; diff apply, final content, reverse-check and rollback verified on those extracted files.
- Localhost: applied, targeted validation passed. Live V2.701: NOT DEPLOYED. Current hosting files not independently fetched; final hosting hash and clean git apply --check remain mandatory.
- Steps: pause review briefly; backup two exact helpers outside public root; compare SHA-256 from README; check/apply unified diff from actual website root; PHP lint; source sentinel/Last Modified verification; authorized direct/acting review and visible identities. Keep ?v=2.700 because no asset changed. Never force conflicts or overwrite unrelated hosting changes.
- Rollback: git apply --reverse --check then --reverse from website root, or reviewed exact before-files when no conflicting later edits; lint. Preserve all DB evidence, quantities and committed approvals; no destructive down SQL.

## Next session checkpoint
- Last completed: local minimal fix, isolated endpoint/security/regression tests, V2.700-baseline incremental patch and Obsidian update.
- Remaining: owner applies/verifies hosting, actual-user/browser visual checks and deployment confirmation. Do not mark V2.701 live until separately confirmed.
- Next action: inspect this note and NEXT.md, then only helpers/barcode_feedback.php bfi_review_context/bfi_can_review/bfi_review and helpers/barcode_feedback_view.php review mapping/history if troubleshooting continues. Check .work/admin_approval_v2701/RESULTS.json and PACKAGE_CHECK.json before repeating tests. No full repository rescan.
- Permanent workflow: every authorized ORDESK patch follows PATCH > TEST > UPDATE OBSIDIAN > REPORT; see [[rules/patch-workflow]].
