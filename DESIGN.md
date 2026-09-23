# ORDESK SYSTEM — DESIGN.md

> **Document role:** UI/UX source of truth for future ORDESK screens and redesigns.
> **Reviewed against:** shared CSS, login page, admin control UI, sidebar, and current module pages on 2026-09-22.

## 1. Design Goal

ORDESK is an internal operations system used by non-technical and technical staff. The design must prioritize **clarity, status visibility, fast task completion, and consistent actions** over decorative styling.

A future module must look like part of ORDESK, not like a separate website.

---

## 2. Core Visual Tokens

The shared UI file defines the default visual language.

```css
--ordesk-blue:       #244a95;
--ordesk-blue-2:     #2f62c7;
--ordesk-navy:       #0b2453;
--ordesk-text:       #172033;
--ordesk-muted:      #5f6f86;
--ordesk-line:       #dfe7f3;
--ordesk-line-strong:#cfdced;
--ordesk-soft:       #f7faff;
--ordesk-page:       #f4f7fb;
--ordesk-success-bg: #dcfce7;
--ordesk-success:    #027a48;
--ordesk-warning-bg: #fff4dd;
--ordesk-warning:    #9a4a00;
--ordesk-danger-bg:  #fee2e2;
--ordesk-danger:     #b42318;
--ordesk-radius:     8px;
--ordesk-shadow:     0 10px 24px rgba(15,35,80,.07);
```

### Typography

Default application stack:

```css
font-family: "Segoe UI Variable", "Segoe UI", Arial, sans-serif;
```

Use strong weight for navigation, actions, table headings, and KPIs. Avoid all-caps body copy. Table column headings may use uppercase.

---

## 3. Layout System

### 3.1 Desktop

The persistent sidebar is the main navigation model. System Admin control CSS currently assumes approximately:

- expanded sidebar/content offset: `260px`
- collapsed sidebar/content offset: `84px`

New pages must support the existing sidebar collapsed state and must never hide content underneath it.

For the Stock Control Jobs workspace, primary record types belong in the sidebar: **OFJI Jobs**, **Quotations**, and **BackJobs**. Do not duplicate those three record-type switches as competing top-level tabs inside the monitoring page. In-page tabs may be used for status slices of the current record type (for example All OFJI Jobs / Completed / Cancelled).

### 3.2 Mobile/tablet

At narrow widths:

- content margin must collapse to full-width/mobile behavior;
- forms should become one column;
- tables may horizontally scroll rather than squeezing unreadably;
- primary actions remain reachable without precision clicking;
- modals/detail panels must fit within the viewport;
- no fixed-width desktop-only card should cause page overflow.

### 3.3 Page anatomy

Preferred order:

```text
Sidebar
Main content
  Page Header / Topbar
    Title
    Short operational description
    Context actions (only when necessary)
  Alerts / validation feedback
  KPI or summary cards (if useful)
  Filter/search panel
  Primary workspace card/table
  Detail panel / modal / workflow actions
```

Do not place every function in the header. Keep the primary working area dominant.

---

## 4. Cards and Panels

Default content surfaces are white with:

- 1px `--ordesk-line` border;
- 8px shared radius unless the page already uses its established larger admin-card radius;
- low-contrast ORDESK shadow;
- clear section title;
- sufficient whitespace between groups.

Avoid nested card-inside-card layouts when a simple section divider is enough.

---

## 5. Buttons and Actions

Shared buttons currently use:

- minimum height about 40px;
- `10px 14px` padding;
- strong font weight;
- 8px radius;
- inline icon/text alignment;
- no heavy shadow;
- subtle hover lift only.

### Action hierarchy

| Type | Use |
|---|---|
| Primary blue | Main forward action: Submit, Save, Approve, Create, Receive when it is the expected next step. |
| Soft/light blue | Secondary navigation: View, Download, Back, Cancel without destructive meaning. |
| Warning amber | Return for correction, needs attention, reversible caution actions. |
| Danger red | Delete, irreversible cancellation, destructive administrative action. |
| Success/green | Completed/approved state or an explicit positive confirmation where already established. |

Do not use multiple visually identical “primary” buttons in the same action group when one action is clearly the intended next step.

### Destructive actions

Must require confirmation and, when business-sensitive, a reason. Destructive actions must not be triggered by GET links.

---

## 6. Forms

Inputs/selects/textareas should follow shared styles:

- white background;
- 1px strong line border;
- 8px radius;
- minimum input height around 42px;
- visible blue focus ring;
- labels above fields;
- helper text directly under the related control.

### Form rules

- Date-range controls in Jobs Monitoring are **Submitted From / Submitted To** filters. Their meaning is the ticket creation/submission date, not Job due date; accessibility labels/tooltips must make that meaning clear.
- In Stock Control Jobs Monitoring, the **Dates** cell must show `Submitted`, `Due`, and `Updated` as separately labeled values. Make `Submitted` the primary date because it matches the monitoring date-range filter; keep `Due` and `Updated` as secondary context.
- Mark required fields consistently.
- Do not rely on placeholder text as the only label.
- Validate server-side even if JavaScript validation exists.
- Preserve user-entered values after a validation error whenever possible.
- Disable submission only when the reason is visible and understandable.
- Show field-level validation near the field and a concise page-level message when the action fails.
- Do not expose internal database or PHP errors to users in production.

---

## 7. Tables

Shared table behavior:

- header background: light ORDESK blue;
- dark blue heading text;
- compact uppercase column headings;
- body text around 14px;
- row separators;
- hover highlight;
- responsive horizontal wrapper.

### Table design rules

1. Put identity/reference first (ticket no., pouch code, request no.).
2. Put operational status near the identity, not at the far end if avoidable.
3. Keep one Actions column, usually last.
4. Avoid showing every database column in list view.
5. Use detail view/modal for long notes, full item lists, histories, and attachments.
6. Numeric values align consistently; money always uses currency formatting.
7. Dates shown to users must be understandable in Philippine local time.

---

## 8. Status Presentation

Statuses are business state, not decorative labels. A status color must be consistent with its meaning.

Recommended semantic categories:

| Semantic state | Presentation |
|---|---|
| Draft / neutral | gray/soft |
| Pending / queued / needs review | blue or amber depending urgency |
| In progress / in transit | blue/cyan |
| Waiting for user / correction | amber |
| Approved / received / completed | green |
| Declined / rejected / cancelled | red |
| Archived | gray |

Never assign red to a normal in-progress state or green to an unresolved state just to make a page colorful.

Display labels may be human-friendly (`For PMMD Pickup`), while stored codes remain stable (`FOR_PMMD_PICKUP`).

---

## 9. Navigation and Information Architecture

### 9.1 Sidebar rules

- Use English labels.
- Group related workflows in dropdowns.
- Keep the parent title stable across roles when it is the same business domain.
- Show badges only for items that require the current user's attention.
- Badge counts must link to the corresponding filtered workspace.
- Do not add duplicate sidebar entries for the same destination unless the role genuinely needs different workflows.

### 9.2 Home/dashboard

Dashboards should answer:

- What needs my attention now?
- What is waiting for me?
- What changed recently?
- What are the key totals/trends I am responsible for?

A KPI card must be clickable only if it leads to a meaningful filtered list. Otherwise it should remain informational.

---

## 10. Workflow Detail Screens

Every operational detail screen should make these elements easy to find:

1. reference number;
2. current status;
3. origin/requester/branch;
4. important dates;
5. item/detail information;
6. attachments/proofs;
7. current next action;
8. remarks/reason required for exceptional action;
9. history/timeline.

The user should not have to infer the next action from raw status codes.

---

## 11. Notification UX

- Notifications must be relevant to the logged-in user scope.
- Avoid repeating the same notification after it is acknowledged/read unless a new business event occurs.
- Sidebar badges and notification center counts must reconcile.
- Toasts should be short-lived and non-blocking.
- Persistent unresolved tasks may remain represented by badges/reminders, but must use stable logic rather than creating endless duplicate records.

---

## 12. File/Attachment UX

Where attachments are accepted:

- show accepted formats;
- show the module-specific size limit;
- preview image/PDF where supported;
- show original filename;
- show clear upload/validation failure;
- never expose the physical server path;
- private files must open through the secure access route.

Platform upload validation supports JPG/JPEG/PNG/WEBP/PDF/DOC/DOCX/XLS/XLSX with a 10 MB hard default. Modules may set a stricter limit such as 5 MB.

---

## 13. Accessibility and Usability Rules

- Text contrast must remain readable on white/light blue backgrounds.
- Keyboard focus must be visible.
- Buttons/links must have meaningful text; do not rely only on an icon.
- Form controls must have labels.
- Color must not be the only status indicator; always show status text.
- Click/touch targets should be at least approximately 40px tall where practical.
- Do not block zoom or text scaling.
- Error/success notices must contain actionable wording.

---

## 14. ORDESK-Specific UI Rules

- English UI labels only.
- Use `Home`, not inconsistent alternatives for the main landing page.
- Use consistent names across sidebar, page heading, notification text, and reports.
- Preserve branch labels exactly; normalize `SWASIA` for storage but display `SW Asia` where human-readable.
- Do not expose internal role codes or patch numbers to ordinary users.
- Read-only users must not see enabled management buttons.
- If a button is intentionally disabled, explain why near the button.
- Audit/history information should be readable but visually secondary to the current task.

---

## 15. Responsive Breakpoints

Existing code uses several page-specific breakpoints, commonly around:

- 1366px
- 1120px
- 900px
- 760px
- 480px

Future pages may reuse these ranges. Avoid adding many arbitrary one-off breakpoints unless a real layout issue requires it.

---

## 16. UI Anti-Patterns — Do Not Introduce

- a new unrelated color palette for one module;
- giant rounded cards everywhere;
- excessive gradients or shadows;
- duplicate CSS for shared buttons/forms/tables when `ordesk-ui.css` already handles them;
- fixed desktop widths that break mobile;
- action buttons that change position unpredictably between similar screens;
- raw status codes shown without readable labels;
- long forms with no logical grouping;
- important workflow state hidden only in a hover/tooltip;
- destructive actions beside normal actions with identical styling;
- unreadable dense tables used instead of a detail view.

---

## 17. UI Definition of Done

A new/changed screen is complete only when:

- it visually matches ORDESK shared tokens;
- desktop, collapsed-sidebar, tablet, and mobile layouts are checked;
- no horizontal page overflow exists outside intentional table wrappers;
- forms have clear validation/error states;
- primary/secondary/destructive actions are distinguishable;
- read-only users cannot see actionable controls they cannot use;
- status labels/colors are semantically consistent;
- sidebar badges/navigation still align correctly;
- attachments are presented through secure routes;
- no technical/debug information is exposed in the normal UI.

### Monitoring list chronology (Patch V2 402)
Stock Control monitoring tables use **Latest Submitted First** ordering. The visible `Submitted` value in the Dates column is the chronology represented by row order; `Updated` remains informational and must not control row position.


## 18. Card Approval UI Contract (Patch V2 403, revised V2 404)

- Branch form displays **Branch** and **Date Submitted** as read-only information cards, not editable controls.
- User-entry fields are SI Number, Item Code, Original Price / Amount, Discount Percentage, Mode of Payment, and required Attachment. A live calculation panel must show Original Amount, Discount Amount, and Final Amount After Discount before submission.
- Mode of Payment shows only `BANK TRANSFER`, `CASH`, and `OTHER`. Selecting `OTHER` reveals a required `Specify Other Mode of Payment` field.
- Attachment is visually marked required and includes helper text that it is the supporting payment proof; for Bank Transfer it may show the bank used.
- ADL workspace uses a clear decision panel with distinct `Approve` and destructive `Decline` actions; decline reason is required.
- Billing workspace uses monitoring/detail layout and a comment composer, not approval buttons for new ADL-flow records.
- Card details must keep the current status visible above the fold and show Submitted date, ADL decision metadata, and Billing comment thread without requiring hidden tooltips.
- Legacy records must be visibly labeled as legacy when old Billing approval controls are shown.
- Billing comments show author/department and timestamp to avoid ambiguous conversation history.
- For Billing, a newly submitted Card Approval must surface both in the live notification bell and as a numeric badge beside `Card Approvals`. The badge represents the active pending review queue and must remain visible after a notification is merely read; it clears/decrements only when the request leaves the pending ADL state.

## Card Approval monitoring navigation — V2 405

- ADL and Billing Card Approval monitoring screens MUST use a single full-width monitoring frame. Do not use a permanent split list/details workspace for these roles.
- The monitoring frame contains summary cards/tabs above it, a search control, and a scalable clickable ticket list.
- Clicking a monitoring ticket opens `card_ticket_view.php` as the dedicated focused details UI.
- The dedicated details page owns the full request data, attachment, ADL decision controls, Billing comment thread, and activity history, with a clear **Back to Monitoring** action.
- Full ticket rows/cards should be clickable; users must not have to target a small View button.
- Status colors remain consistent: pending = blue, approved = green, declined/rejected/cancelled = red.
