# Plan: global mobile sidebar and Audit Calendar

Status: Proposed for John’s review, 5 November 2026. Spec: `SPEC-audit-calendar-mobile-followup.md` (approved). No runtime edits yet.

## Findings and goal

`sidebar.php` currently makes `.sidebar` full width and relative at 760px or less, so navigation appears before page content. Its desktop collapse control is separate and persistent. Audit Field Operations has its own mobile menu in `audit_calendar.php` and `assets/audit_field_operations.css` / `.js`; these controls must not compete with a shared implementation. Local V2.779 already has the requested Calendar count/detail implementation; actual phone asset version and baseline are unknown.

## Proposed implementation

Design standard: polished, cohesive ORDESK UI on mobile and desktop, with clear hierarchy, comfortable touch targets, readable typography, consistent spacing, smooth but restrained interaction, visible focus and sensible overlay/scroll behavior. Preserve the established visual identity and role-specific navigation; avoid an unrelated redesign. Evaluate narrow screens, long menus, notifications and acting-as controls as part of the same scoped work.

1. Inspect shared sidebar callers and their responsive CSS, notification bell, acting-as bar and existing field-menu handlers. Identify pages that do not include the shared sidebar and report exceptions; preserve effective-user menus and server guards. Verify hosting prerequisite and before-file hashes before delivery.
2. Back up affected files. In `sidebar.php`, add one shared mobile Menu control and a closeable navigation panel at the existing mobile breakpoint. Keep it closed on initial page load; support touch, Escape, accessible state and focus return, without altering desktop collapse preference. Preserve notification and acting-as controls. Scope any other file changes to proven conflicts; expected candidates include `audit_calendar.php` and `assets/audit_field_operations.css` / `.js` to avoid duplicate menus. Exact edits follow inspection.
3. Compare actual Calendar code with V2.779 and the reported screenshot before changing it. Keep the full-month/count/day-details behavior and repair only a verified gap. Do not claim a new Calendar code fix if the phone is simply loading an older version.
4. Inspect diff and same-pattern conflicts, run PHP/JS syntax checks on changed files and focused checks. Prepare the required latest-change-only package, README, sentinel, versioning and prerequisites after authorized implementation. No database, permission, data, deploy or commit changes.

## Verification and limits

At most three focused scenarios: (1) shared menu opens/closes and focus/state for representative roles including acting-as, (2) mobile Calendar empty/busy dates and complete day details with no duplicate menu, (3) desktop navigation and role/privacy regression. Use targeted static or synthetic checks where feasible. Current project rules prohibit browser testing; real mobile appearance, accessibility, role sessions and hosting remain unverified until separately tested. Shared sidebar changes carry cross-module CSS and stacking risks; inventory exceptions instead of claiming coverage without evidence.
