# Spec: support-tickets-ux
Status: DRAFT (9 Nov 2026, Claude). Inherits Shared sections from CAPABILITY-MAP-support-ui-upgrade.md. Fixes F10.

## Objective
System Support request pages (New, My Requests, All Requests, Feedback, ticket detail) feel modern and are easy to scan and act on.

## Scope
1. **Navigation**: one "New Request" entry (header button stays; duplicate tab removed for both roles with no dead ends). Active tab state correct on every mode, including Support Calendar.
2. **Lists (My/All/Feedback)**: status chips (ui-kit map), instant search box + status filter chips (client-side on current page; server filters/pagination unchanged), row click opens ticket, sticky header, mobile = card list instead of table.
3. **Ticket detail**: progress stepper (Submitted -> Under Review -> In Progress -> Resolved, with Waiting/Reopened shown as branches), key facts card (type, impact, assigned, dates), chat-style conversation (requester right, support left, attachments as chips), reply box sticky at bottom.
4. **New request form**: grouped steps (What / Details / Attachments / Preferred dates) with inline validation messages; existing server validation, retry token and file handling unchanged.
5. Inline `style=` attributes moved to CSS.
6. Empty states via ui-kit.

## Files (expected)
`system_support.php`, `helpers/system_support.php` (read-only helpers only), `assets/support_ui.css`, `assets/support_calendar.js` (or existing support JS).

## Success criteria
- Fixture: each mode renders once with correct active tab; no "New Request" tab duplicate; requester vs operator views keep current permissions.
- Every status in DB maps to a chip (unknown -> neutral).
- Conversation order unchanged (existing activity-order assertions) and escaped.
- Submit/reply/upload flows pass existing durable-retry assertions unchanged.
- No inline `style=` left in changed markup (grep assertion).

## Out of scope
Workflow/status rules, notifications, new fields.
