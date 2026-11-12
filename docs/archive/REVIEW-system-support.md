# System Support review - 8 November 2026

Author: Codex. Status: read-only source review; remediation and revised capability map await approval. No runtime patch, database writes, deployment, or application version change.

## What this review covers

Review the existing request -> assignment -> conversation -> resolution -> rating flow, feedback conversion, attachments, navigation, queue counts, and support notifications before adding the shared Support & Patch Calendar. Expected use: multiple authenticated ORDESK users and System Admin/MIS operators, including simultaneous edits by different accounts. Live traffic/data volume was not measured.

Sources: `system_support.php`, `helpers/system_support.php`, `system_support_file.php`, the System Support block in `sidebar.php`, support/operator predicates in `helpers/access.php`, upload validation in `helpers/upload.php`, and support event generation/key/read integration in `helpers/live_notifications.php`. Existing vault note: `modules/system-support.md`. No unrelated module review.

## Must fix

### F01 - Closed/rejected requests still accept POST replies

- Evidence: `system_support.php:401` hides the reply form for CLOSED/REJECTED, but the POST path at lines 103-116 and `helpers/system_support.php:881` do not enforce that restriction. Ownership and CSRF do exist; this is a lifecycle guard mismatch.
- Concrete case: an owner submits a still-valid reply form from an older tab after the operator closes/rejects the ticket. The helper inserts the reply and sends notifications while the ticket stays terminal.
- Smallest fix: enforce allowed reply states server-side against current stored state; keep the UI consistent. Reject stale submissions with a useful message and preserve typed text.
- If skipped: closed work continues receiving hidden conversation changes and misleading alerts.
- Verification: isolated real helper with mock SQL accepted CLOSED and REJECTED replies. No database connection.

### F02 - Attachment failure can leave a saved request/reply behind and lose attachments on retry

- Evidence: `system_support.php:97-99`, `111-113`, `166-168` save the parent before storing files; `helpers/system_support.php:727` moves/inserts each attachment separately. No encompassing transaction/compensation. Same-token retries skip attachment storage on the duplicate branch.
- Concrete case: the second file cannot be moved or recorded after the ticket/reply and first attachment are saved. The user gets an error, but the ticket/reply already exists and notifications may have been sent. Retrying the same token can report success while skipping the missing attachments; the redirect also renders a fresh token, so normal resubmission can create another parent.
- Smallest complete fix: treat parent + attachment records as one logical submission; stage files and compensate on failure, preserve the retry identity, and emit success/notifications only for committed work. Do not delete existing user files or records as cleanup.
- If skipped: duplicate tickets/replies, partial uploads, and an error message that does not describe what actually saved.
- Verification: source trace only; disk/DB failure injection not run.

### F03 - Stale tabs can overwrite a newer status/assignment

- Evidence: `helpers/system_support.php:928-952`, `972-992`, `1038-1074` read a supplied request snapshot, then update by `id` without checking current state or revision. History also uses the old snapshot.
- Concrete case: requester loads RESOLVED, another operator reopens it, then requester submits the old Confirm Resolved form. Its unconditional update closes the newer active work. Two operators can similarly overwrite status or assignment.
- Smallest fix: re-read/lock and validate the transition within the write transaction, or compare a reliable stored revision; reject conflicting writes rather than silently replacing them. Define the allowed transition rules in the spec first.
- If skipped: calendar progress can disagree with the work actually accepted by the team; history can describe the wrong transition.
- Verification: source-confirmed concurrency path; not reproduced with parallel DB sessions.

### F04 - Completed work leaves historical notifications actionable; read state can reset

- Evidence: `helpers/live_notifications.php:866-891` loads up to 30 days of support events and copies their original `actionable` value without checking whether the action is still needed. It passes current request status into `ordesk_live_add`; `ordesk_live_event_key` at line 115 includes that status in the read identity.
- Concrete case: NEEDS_REVIEW, WAITING_FOR_USER, and RESOLVED alerts can remain Needs Action after the request is CLOSED. A status change also changes keys for already-read historical events, so they can appear unread again.
- Smallest fix: preserve stable event identity and calculate current actionability from the event, viewer, and current ticket state. Keep historical updates readable without treating completed actions as pending. Specify compatibility with existing read records; do not mass-reset read state.
- If skipped: notification counts overstate pending work and users repeatedly revisit finished tickets.
- Verification: source trace through event creation, event key, and snapshot assembly; no live bell test.

## Should fix

### F05 - Ordinary replies do not update the parent ticket's Updated time

- Evidence: `helpers/system_support.php:881-925` inserts the message/history/notifications but only updates the parent when resuming WAITING_FOR_USER. Lists at `system_support.php:59` order by `r.updated_at`.
- Concrete case: a new reply on PLANNED or IN_PROGRESS leaves an old ticket below recently changed tickets; it can stay outside the 20-row dashboard despite fresh activity.
- Fix: update the parent activity timestamp atomically with every committed reply. Keep that distinct from progress completion.
- If skipped: fresh requests for attention are easy to miss.
- Verification: isolated helper's captured SQL confirms no parent update for ordinary replies.

### F06 - Two resolution answers produce different outcomes

- Evidence: resolution confirmation at `system_support.php:398`, a second resolved Yes/No question inside rating at line 404, and `helpers/system_support.php:996-1013`.
- Concrete cases: rating Yes on RESOLVED leaves it RESOLVED rather than confirming closure; rating No on CLOSED saves `resolved_yes=0` without reopening or notifying support. The latter was reproduced with the real helper and mock SQL.
- Fix: one canonical confirmation/reopen action; rating measures satisfaction and must not be a competing workflow. Exact handling of CLOSED-ticket follow-up requires owner approval in the spec. Preserve historical ratings/statuses without silent backfill.
- If skipped: users answer the same question twice and an unresolved complaint can stay closed unnoticed.

### F07 - Validation/save errors discard the user's typed form

- Evidence: `system_support.php:181-185` redirects after errors; new/reply/feedback forms render defaults rather than failed input. The JS disables Submit once a form submits but has no back-navigation restore handler.
- Concrete case: too-short description or a storage failure sends the user back to a blank form after they have written the report.
- Fix: preserve safe non-file fields and context for retry; clearly tell users when files need reselecting. Restore submit-button state on browser history return if that browser behavior is confirmed during owner acceptance.
- If skipped: repeated typing and duplicate submissions. Browser button behavior remains an unverified risk, not a confirmed browser defect.
- Verification: redirect/render source trace only.

### F08 - All Requests/My Requests/Feedback silently hide older records

- Evidence: `system_support.php:227-243`: hard limits of 300 all requests, 200 own requests, 300 operator feedback, and 50 own feedback; no pagination controls.
- Concrete case: the 301st matching operator ticket has no next page. Counts may include records that cannot be reached through the list.
- Fix: paginate with total/visible counts, stable sorting, retained filters, and explicit empty/error states; paginate feedback too.
- If skipped: older work becomes inaccessible through normal navigation as data grows.
- Verification: source only; production record counts not inspected.

### F09 - Valid short feedback cannot convert to a request

- Evidence: `helpers/system_support.php:1091` accepts any nonempty feedback; `1141-1169` passes it unchanged to the request validator, which requires at least five description characters at line 805.
- Concrete case: valid feedback `Bug` is stored, then Convert fails with 'Please briefly describe what you need.'
- Fix: show an editable conversion review when required request information is missing, with the original feedback linked/preserved. Never fabricate a description or require users to recreate the feedback.
- If skipped: operators cannot turn all accepted feedback into actionable work.
- Verification: real conversion/validation helpers reproduced rejection before any SQL call.

### F10 - Dashboard Support Queue mixes active and completed work

- Evidence: `system_support.php:230-231` loads the latest 20 requests with no active-state filter, rendered as Support Queue at line 352.
- Concrete case: 20 recently closed tickets push an older waiting/unassigned request out of the queue. The Needs Review count can remain positive while that request is absent.
- Fix: clearly distinguish Active Queue and Recent Activity; prioritize actionable work and make summary counts link to the corresponding filtered list. Retain closed tickets in history/all requests.
- If skipped: the dashboard does not reliably show work that needs attention.
- Verification: source-derived query behavior; no live data sample.

## Redundancy and scoped UI improvements for the spec

- Request types New Feature/UI Improvement overlap with Feedback categories Feature Idea/UI UX. Use one prominent Submit Request entry for work needing action; keep optional product feedback clearly separate and link conversion to the same ticket. Do not delete feedback history or auto-convert existing records.
- The initial description is repeated in both the ticket summary (`system_support.php:390`) and the first conversation entry (line 400). Display the full text once with a clear starting point in the timeline.
- Assignment, status, and internal details currently require three separate forms/saves (line 408). Propose one coherent operator panel with explicit public status update versus private note; preserve current operator authority.
- Calendar tasks must link to these same tickets. Do not create a second requester form, independent ticket status, rating workflow, or notification queue for the calendar.
- Apply scoped responsive layout, semantic labels/fieldsets, keyboard-visible focus, loading/error/empty states, readable tables, and collapsed secondary filters. This is a source-level UI review; no screenshot/browser UX validation was done.
- Operator feedback renders one attachment query per feedback card (`system_support.php:381`), up to 300 cards. Batch attachments for the current page alongside pagination; load/latency not measured.

## Found but left alone / boundaries

- `ss_ensure_schema()` runs CREATE/conditional ALTER through ordinary page/file GETs. This is an existing setup/design risk for restricted DB accounts, not a confirmed current hosting outage. Propose explicit manual additive setup and read-only readiness checks in the spec; no schema/grant changes now.
- Internal-message attachments: the file endpoint checks request ownership but not the parent message's internal flag. No current public route creating internal message attachments was found in the reviewed callers. Treat as a latent boundary to close before enabling that feature; no demonstrated current attachment disclosure.
- First-ticket-of-day sequence contention, notification insert failure, and feedback conversion partial writes need transactional design/fixture checks in implementation. No broad performance/security audit claim.
- Do not change ADMIN/MIS authority, effective-session semantics, accounts, historical data, other calendars, payments, or deletion behavior. Access-policy changes require an explicit spec decision.
- Existing protections found: login, POST CSRF, request ownership, operator guards, prepared writes, escaped output, upload type/size/content validation, private file routing, and storage path containment. Their production configuration was not tested.

## Verification and verdict

Three isolated scenario groups ran once under `C:\xampp\php\php.exe -n -d extension_dir=C:\xampp\php\ext -d extension=mbstring`, with mysqli deliberately unloaded and SQL/history/notification writes mocked: (1) terminal replies and missing parent touch; (2) negative rating on CLOSED; (3) short-feedback conversion. All reproduced the stated defects. This is helper-level evidence, not database/HTTP integration proof.

Verdict: address F01-F04 before connecting a shared calendar to this workflow; include F05-F10 and the scoped simplifications in the proposed support cleanup. Nothing is fixed yet. No application syntax/lint run was needed because runtime files were unchanged. Graphify query in the preceding scope pass did not complete; source evidence is authoritative for this review.

Next gate: approve the revised capability map in `CAPABILITY-MAP-system-support.md`, then Specify -> human approval -> Plan -> human approval -> Tasks -> human approval -> implementation. This review is input to the spec, not an approved implementation plan.
