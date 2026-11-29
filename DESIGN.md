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

- expanded sidebar/content offset: `293px` (260px + 2x18px padding, content-box)
- collapsed sidebar/content offset: `105px`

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


## 18. Sales Payment Approval UI Contract (Patch V2 405 / V2 406)

- New payment-component status badges MUST use `Pending Approval`, `Approved`, or `Declined`; do not label V2 405+ payment components as legacy.
- When the current user has server-authorized approval authority for a pending component, the details page MUST render the decision form directly beneath that payment component.

- Branch submission shows **Branch** and **Date Submitted** as read-only system values. They are not editable request inputs.
- Request inputs are SI Number, Item Code, Original Amount, Discount Percentage, Payment Type, payment component details, and component attachments.
- The UI must display the computed **Discount Amount** and **Final Amount** live, while the server independently recalculates both values on submit.
- Payment Type is **Single Payment** or **Split Payment**. Split Payment exposes `+ Add Payment Method` and supports multiple component rows rather than hard-coded Cash+Card combinations.
- Each component row contains Payment Method, Amount, required attachment, and conditional fields. CARD reveals required Card Term; OTHER reveals required custom payment method text.
- Show a live breakdown total and clear match/mismatch state. Submission is allowed only when payment rows total the Final Amount after discount.
- Routing help text may identify the configured business route: CASH -> Cash Approval Team; CARD/BANK TRANSFER/OTHER -> ADL Approval. Do not let Branch manually choose the approver.
- ADL, Cash Approver, and Billing monitoring pages use **one list frame only**. Do not place a persistent details pane beside the list.
- The entire ticket row/card is a navigation target. Selecting it opens `card_ticket_view.php` as a dedicated detail page.
- The details page keeps Overall Status visible above the fold and separates Request Information, Amount & Discount, Payment Breakdown, per-payment attachments/decisions, Billing Comments, and Activity History.
- Approve/Decline controls appear only on a pending component assigned to the signed-in approver's group. Decline requires remarks. Billing receives a comment composer instead of approval controls.
- Status colors remain semantic and consistent: pending blue, partial amber, approved green, declined/cancelled red.
- Legacy V2 403/V2 404 and old Billing-flow records must be visibly identified so old controls are not confused with the V2 405 component workflow.

### Patch V2 407 - Removable Split-Payment Rows

- In the Branch Sales Payment Approval form, `Payment 1` is the required base component and MUST NOT expose a remove action.
- When `Payment Type = Split Payment`, every additional component (`Payment 2` onward) MUST show a clear **Remove Payment** control in the payment-card header.
- Removing an unused component must immediately renumber the remaining payment cards and recalculate the Payment Breakdown Total and match/mismatch state.
- If an additional payment component already contains entered values or a selected file, the UI must ask for confirmation before discarding it.
- Switching from Split Payment back to Single Payment must remove all extra payment components and retain only Payment 1.

### Sales Payment Approval notification UI - V2 408

- Show a numeric badge beside **Sales Payment Approvals** whenever the current ADL/Billing workspace has unresolved Sales Payment Approval attention items.
- Billing includes a direct **Notifications** navigation item using the same numeric notification badge as the live bell.
- Notification copy must distinguish review/awareness from approval authority. Use **needs ADL attention** for the ADL monitoring workspace and **needs Billing review** for Billing.


### Sales Payment Approval terminology - V2 409

All current UI surfaces MUST display **Sales Payment Approval** as the module/workflow name. Use role-specific page titles such as **Sales Payment Approval Monitoring** for Billing and **Sales Payment Approval Queue** for approvers. Do not display **Card Approval** or **Card Ticketing** as the current module name; those terms may appear only when explicitly describing historical legacy implementation context.

### Sidebar long-label rule (V2 410)

Primary sidebar module names that are official product labels must never be shortened with an ellipsis. If the available sidebar width is insufficient, the label must wrap cleanly to the next line while keeping the icon, badge, and dropdown chevron aligned. `Sales Payment Approval` is the reference implementation. Collapsed-sidebar mode may continue to hide text labels and show icons only.

## Audit Charges Trend UI (V2 411 / V2 412)
- The Charges Monitoring monthly trend is a full-width analytics panel so all 12 months remain readable.
- Each month displays the amount, month label, and record count; responsive layouts must remain usable on tablet/mobile.
- The Charges Trend widget exposes a clear **Quarterly Trend / Monthly Charges Trend** switch; Quarterly remains available and is the default view.
- The visible title follows the selected reporting year(s), e.g. `2025 Quarterly Charges Trend` or `2027 Monthly Charges Trend`. When all years are selected, use `All Years` rather than a hard-coded year.


## Approved Audit Charges Monitoring Dashboard UI (V2 413)
The approved desktop structure is: page header + compact information panel, horizontal workspace tabs, collapsible existing filters, six KPI cards, one large Charges Trend card, then compact Branch Performance and Category Breakdown cards on **Overview**. Additional analytics are moved into dedicated tabs instead of being stacked vertically on one dashboard.

Workspace tabs are **Overview**, **Trends**, **Branch & Company**, **Audit Matrix**, and **Management**. They must be real navigation states backed by the existing widgets, not decorative tabs. The right-side Customize Dashboard rail is removed from Overview and presented inside the Management workspace so Audit users are not overloaded.

The Charges Trend card exposes two compact controls: **Trend Data: Total Charges / Employee Charges** and **Trend Period: Monthly / Quarterly**. Total Charges and Employee Charges remain visually and financially separate. Use the active reporting year dynamically. Keep the ORDESK shell, compact typography, white cards, light blue-gray background, subtle borders, soft semantic tints, and restrained shadows.

### Audit KPI amount wrapping
- Charges Monitoring KPI monetary values must remain on one line on desktop/laptop cards.
- Use responsive font sizing rather than wrapping or ellipsis; the complete amount must remain visible.

## Patch V2 415 — Employee Charges Branch / Section Visibility
- The Audit `Management > Employee Charges Monitoring` table must show a dedicated `Branch / Section` column beside the employee identity.
- If one employee has filtered Employee Charges records from more than one Branch / Section, show every distinct Branch / Section as compact chips; never collapse them into a guessed single branch.
- The Employee Charge row's own Branch / Section is authoritative. Verified linked-source metadata may be used only as a fallback when the Employee row is blank.
- If neither the Employee row nor verified fallback metadata provides a Branch / Section, display `Unassigned` rather than hiding the location field.

## Patch V2 416 — Executive Home Greeting
- The CEO / Executive Home hero uses the same compact time-aware greeting pattern as department workspaces.
- Greeting is derived from the ORDESK `Asia/Manila` application time: `Good morning`, `Good afternoon`, or `Good evening`, followed by the signed-in user's first/display name.
- The Executive workspace layout, metrics, approval queues, notifications, and actions remain unchanged.



## Patch V2 417 — Audit All Records UI
- Audit → Charges Monitoring → Records includes an `All` tab after the six category tabs.
- The All view must visibly show a Category column/badge for every row.
- Individual category tabs remain unchanged.
- The All view keeps the standard Year, Month, Quarter, Status, Branch, Search, pagination, View action, and Export Filtered Excel patterns.
- New Entry/Bulk Entry actions are intentionally omitted inside the aggregate All panel because record creation must remain category-specific.

## Audit Branch & Company Full Lists (V2 418)

In the dedicated `Branch & Company` workspace, `All Branch Performance` and `All Company Breakdown` must list the complete applicable catalog rather than a Top-N subset. Active entries remain sorted by amount descending. Zero-activity entries remain visible at the bottom as `0 records / ₱0.00`. The panels use compact rows and an internal scroll region so complete lists remain available without making the page excessively tall. No separate `All` or `View All` button is required in this dedicated workspace.

## Audit Charges Monitoring Records — Auto Filters (V2 419)
- Records filters apply immediately when Year, Month, Quarter, Status, or Branch changes; no Apply button is required.
- Search is live with a short debounce and restores focus/caret after the filtered page reloads.
- Active filter values must persist when another filter changes. Changing one control must never reset the other controls to All/default values.
- Use an explicit **Clear Filters** action as the only intentional one-click reset to the current category defaults.
- Preserve the current category (`type`), filtered pagination state, record detail links, and filtered Excel export behavior.

- Audit Records search remains live/debounced, but no redundant “Live search” helper label should be displayed under the search field.

## Patch V2 421 — Audit Records Multi-Select Filters

- Charges Monitoring → Records uses compact checkbox multi-select dropdowns for Year, Month, Quarter, Status, and Branch.
- Each filter includes an explicit `All ...` checkbox state plus individual selectable values.
- The closed control shows a concise summary: the selected value when one is selected, or `N ... selected` for multiple values.
- Filter dropdowns auto-apply without an Apply button and reopen after refresh so Audit users can continue building a comparison set.
- Search remains a separate live text search field.
- Clear Filters is the intentional reset back to the default All states.

## Patch V2 422 — Audit Records multi-select UI/UX
- Checkbox multi-select option rows in Charges Monitoring Records must keep a clear visual gap between the checkbox and its label.
- Checkbox and text alignment must remain vertically centered with consistent row height, padding, hover, focus, and divider spacing.
- The shared `.form-group label` styling must never override checkbox-option row layout; multi-select option selectors must be specific enough to preserve the intended grid/flex structure.
- This is a presentation rule only. Existing V2 421 multi-select filtering, auto-apply, persistence, live search, pagination, category tabs, and export behavior remain unchanged.


## Patch V2 423 — Audit Multi-Select Checkbox Row Rebuild
- Multi-select option rows use an explicit checkbox-control wrapper plus a separate label-text wrapper.
- Checkbox-to-text spacing must be structural (fixed control column + explicit right margin), not dependent only on CSS `gap`, so global form styles cannot collapse the spacing.
- Checkbox visuals use one consistent 16px control with clear checked, focus, hover, and row spacing states.
- Apply the same option-row structure to Year, Month, Quarter, Status, and Branch filters.
- This remains a presentation-only change; V2 421 multi-select behavior and V2 419 persistence/live-search behavior are unchanged.


## Audit Reconciliation Display (V2 424)

When Employee Charges differs from Total Charges by only 1-4 centavos, the dashboard may show the reconciled amount so the KPI/trend reads as matched. Keep a subtle `rounding matched` metadata cue and preserve the raw source amount in non-destructive hover/context where practical. Do not clutter the primary dashboard with accounting-debug detail. A difference of PHP 0.05 or more must not be visually normalized away.

## Patch V2 425 — Audit Branch / Section Terminology
- Any Audit UI that renders the `branch_section` source field must label it **Branch / Section**, never Branch-only.
- Combined record columns use **Branch / Section / Company** when Company is displayed in the same column.
- Area / H.O. remains a separate field and must not be relabeled as Branch / Section.
- Audit workspace names, performance cards, matrices, focus dashboards, filters, record tables, import previews, and responsive labels must use the same terminology consistently.



### V2 426 — Area / H.O canonical value
Audit treats `H.O` and `H.O.` as the same Area / H.O value. The canonical user-facing/system reporting value is `H.O`. Filters, dashboard aggregation, Branch / Section dependency metadata, records display, manual/bulk entry, import normalization, and Excel exports must not split these punctuation variants into separate Head Office groups. Historical raw rows that still contain either spelling remain filter-compatible; no destructive database rewrite is required.

## V2 427 — Charges Trend Title

Audit Charges Trend headings must reflect the active filter context. Examples: `2026 Charges Trend`, `2026 Charges Trend – Lost Product`, `2026 Charges Trend – Lost Product + SR`, and `2026 Charges Trend – 3 Categories`. The year portion must update with the selected Year filter. When all Main Categories are selected, keep the compact base title without an `All Categories` suffix. Do not alter chart data merely to change the heading.


## V2 428 — Company Breakdown Visibility
`All Company Breakdown` must list only companies present in the latest successfully imported Audit workbook. A company that exists in that workbook may remain visible with `0 records / ₱0.00` when current dashboard filters produce no activity. Historical/masterlist-only companies that are absent from the latest workbook must not be shown in this panel. Do not delete them from master data just to clean the dashboard.

## V2 429 — Company Breakdown Visibility
- Keep zero-activity companies visible in `All Company Breakdown` when they are part of the normal Company catalog.
- Hide only `Ocampo's Fine Jewellery` and `SilverWorks` from this panel as an explicit display rule.
- Do not generalize this into hiding every `0 records / ₱0.00` company.

## V2 430 — Charges Trend Donut Readability

The Audit Charges Trend donut/pie legend must render period labels and counts with explicit punctuation and spacing, e.g. `Q1: 338 records` or `JAN: 63 records`. Each period amount must show its percentage share of the currently filtered trend total on the same right-aligned line, e.g. `₱240,145.00 • 37.69%`. Percentages are presentation-only and must be derived from the same filtered trend totals already used by the chart.

## Audit Charges Trend — Donut value display (V2 431)
When the Charges Trend chart type is Donut, provide a compact `Display` segmented control with `Total`, `%`, and `Total + %`. Only the right-side period value changes; period labels and record counts remain visible. Default is `Total + %`. The control must be compact, aligned with the existing Trend Data/Trend Period controls, responsive, and persisted per Audit user.


## V2 432 — Adjustment Dashboard Quarter Filter

- Add a compact **Quarter** select beside Year with `All Quarters`, `Q1`, `Q2`, `Q3`, and `Q4`.
- Quarter is the parent period for the Month multi-select. When a quarter is active, only its three months remain selectable; out-of-quarter month choices are cleared instead of producing a confusing empty state.
- KPI cards, summaries, and `Export Current View` use the same Quarter + Month filter scope.
- The Monthly Adjustment Trend and Monthly Calculation display only active reporting months. Example: Q2 shows April, May, and June; Q2 + May shows May only.
- Preserve the existing responsive grid, filter styling, calculations, and posted-record dashboard logic.

## V2 433 — Adjustment Report Dashboard Pattern Alignment

- The Adjustment Report Dashboard must use the same Audit workspace visual grammar as Charges Monitoring: compact hero, dedicated workspace tabs, collapsible filter shell, six-card KPI strip, full-width trend panel, and focused lower summary cards.
- Adjustment Report keeps its own data model and labels. Dashboard workspaces are **Overview**, **Trends**, **Location & Company**, **Analysis**, and **Management**.
- Overview contains the Adjustment KPIs, Adjustment Trend, Transacting Location Performance, and Company Breakdown.
- Trends contains the same filtered trend plus a transparent Monthly/Quarterly calculation table.
- Location & Company contains complete transacting-location and company summaries. Analysis contains Reason and Adjustment Type breakdowns. Management contains operational KPI, Warehouse, and Source summaries.
- Trend Period supports **Monthly** and **Quarterly** presentation without changing the underlying Adjustment Report calculations or filters.
- Existing Year, Quarter, Month, Company, Location, Warehouse, Reason, Adjustment Type, Source, Search, export, and Month↔Quarter behavior remain authoritative.
- Other Adjustment Report screens (Monitoring, Records, New Entry, Bulk Entry, Import Excel, Detail) retain their existing workflows and business logic.

## V2.516 — Adjustment Download Report UX

Replace the dashboard's Export Current View action with one upper-right Download Report control. Its anchored, keyboard-accessible dropdown offers PNG Image, PDF Report and Excel Data, identifies the active tab and remains responsive. Only this trigger is disabled during generation; progress and friendly error/success feedback use a live status region. Reports have white/blue ORDESK headers, full group/company names, filter provenance, readable row values and independent series scales. Dedicated report tables use horizontal movement bars and complete values, retaining graph metric/display/color selections without copying application chrome. PDF uses landscape pages, repeated table headers and Page X of Y; PNG uses matching readable pages, zipped for long reports. XLSX keeps underlying totals and numeric percentages in separate columns regardless of display mode. Never include the customizer, navigation, color picker or admin banner in official output.

## V2.517 — Selected visual dashboard exports (supersedes V2.516 rendering)

PNG/PDF preserve selected live dashboard components: KPI cards, vertical charts, ranking bars, complete labels and Qty/SKU summary rows. Export-safe DOM clones remove interactive controls and application chrome; report metadata records current selections. Excel remains structured numeric data and uses the same section selection. One contextual Download Report dropdown offers Select all/Clear and per-section checkboxes. No selection produces a useful validation message.

The header uses two aligned columns; export status stays within the actions column and does not displace the title/buttons. Local html2canvas 1.4.1 is loaded only for visual downloads. PDF uses PNG images with aspect-ratio-preserving placement and intact chart cards; long ranking lists paginate by complete rows. No analytical recalculation, database query, schema migration, permission change or deployment. All export files use existing authorized dashboard state. V2.516 prerequisites remain installed.

## V2.518 — Preview & Download UI and typography (7 October 2026)

Use a centered native dialog (up to 1180 × 820 CSS pixels, bounded by the viewport), with approximately 36% options and 64% preview. Desktop columns scroll internally; at 700px and below, stack options above preview with a fixed dialog header/footer and internal body scroll. The footer contains Reset, selected-section count, Cancel and Download. Keep label text readable, align 16px checkbox/radio controls, preserve complete section/company names and avoid horizontal sliding. Keyboard focus stays within the dialog; Escape closes it and focus returns to the triggering button.

Use clear 21px/18px dialog titles, 15px group headings, 13px labels/actions and 12px supporting text. Active filters are compact expandable details. Section/format changes show 'Preview has changes'; explicit Update Preview avoids heavy rendering on every checkbox click. PNG/PDF display complete numbered page images; Excel displays selected workbook sheets and scope. Downloads use a temporary toast without moving the dashboard layout. Dashboard Tools holds secondary actions; Open Records and Download remain prominent.

Exports preserve continuous graph design, live series colors, current data/display settings, independent periods and calculation notes. Capture at a normalized 1280px card width with 2× raster scale, with ORDESK, module/workspace, generated-by/time and applied filters in the report header. Remove interactive buttons/forms/navigation from output. Continue long rankings/tables in groups of 12 complete rows with repeated headings. Keep SVG line styling and existing donut segments; do not substitute generic tables for visual PNG/PDF output. Excel provides editable data; PDF graph text remains rasterized.

## V2.519 — Charges design family and Sort controls (7 October 2026)

Use the Adjustment design family for Charges: aligned header actions, compact tabs/filters, clear six-KPI hierarchy and continuous grouped graphs. Format money in PHP currency with two decimals, counts as integers and shares to two decimals. Preserve full names and semantic positive/negative/record colors; zero bars are muted. Amount/Records/Both and Total/%/Total + % are separate compact segmented controls. Native Colors details contain labeled color inputs and Reset, clamped inside the viewport with Escape/focus restoration.

Keep main period graphs continuous with exact aligned values below. Monthly groups show twelve columns on wide screens, six on tablet and three on mobile; Quarterly retains four positions. Both shows labeled Amount and Records series with separate scales. Line uses signed amount geometry; Donut uses magnitude geometry with signed aligned values; Table shows exact values. Reordering moves complete period groups and their value labels together.

Branch/Company full lists occupy separate full-width panels, with sticky headings and a scroll region capped near 560px. Keep complete company names, aligned money values, striped rows and actual group counts. On small screens prioritize names and numeric values; keep record values identifiable in Both mode. Export staging normalizes wide chart/table layouts independently of the current device width. Preserve all Matrix quarter columns in its own bounded small-screen table region.

Place a labeled native Sort select in each comparable panel's toolbar, with Default order, Highest to Lowest and Lowest to Highest and a small metric-basis label. Wrap toolbar groups at narrow widths rather than clipping. Selected Amount/Qty sorts signed values; Records/SKU sorts counts; Both uses Amount/Qty. Keep panel controls independent and fixed KPI cards in their original positions. Preserve a visible keyboard focus ring and readable type sizes. Reports omit interactive controls and include the sort choice in section provenance.

## V2.520 — Exact shared KPI density (7 October 2026)

Reuse Adjustment's existing component dimensions, rather than reducing Charges sizes by eye. The shared card is at least 94px tall, padded 12px, with a 1px #e0e9f6 border, 14px radius, no shadow and an 11px icon/copy gap. Icons occupy 36×36px, with 10px radius and 8px padding, producing 20×20px SVGs. Preserve blue/green/red/purple/amber/neutral semantic tints.

Labels use 9px/900 uppercase text. Primary values use clamp(15px, 1.05vw, 18px), 7px top margin, 1.15 line-height and -.25px letter-spacing. Supporting text uses 10px/750 and 5px top margin. Match the CURRENT Adjustment styles, including its later 1.15 value line-height. Charges currency remains on one line; existing Adjustment value wrapping and its fit routine remain unchanged.

Grids share a 10px gap. Charges keeps three columns on desktop, two at 1024px and below, and one at 600px and below to give currency values enough room. Equal-height rows accommodate longer supporting notices without misaligning the six cards. Adjustment keeps its original responsive column rules. Charges KPI section matches Adjustment's 12px padding, 16px radius and no shadow; other Charges panels keep their existing design.

Isolated before/after comparison covered 1920, 1366, 1024, 768, 600, 481, 390 and 320px. Adjustment KPI computed styles and geometry were identical before/after at each width. Charges cards were 94px in the test fixtures, with matching padding/icon/type, readable amounts/counts and no page overflow. Representative screenshot amounts and large negative currency values remained readable at a 15px minimum.

## V2.521 — Charges KPI color correction and single desktop row (7 October 2026)

Charges uses the same shared 94px-minimum-height cards, 12px padding, 10px grid gap, 36px rounded icon blocks and compact typography as Adjustment. All six sit in a continuous single desktop row above 1024px; two columns at tablet widths and one at 600px and below prevent clipping and horizontal sliding. Restore these card/icon/accent combinations: Total #f3f8ff/#e1edff/#1764d2; Employee #f3fbf7/#e3f6eb/#16884c; Lost #fff5f5/#ffe6e7/#d43e49; SR #f8f5ff/#eee7ff/#7745c8; Accountability #fffaf0/#fff0cc/#d39200; Other #f5f8fc/#e9eff7/#5d7493. Retain existing primary amount colors and labels. Isolated checks at 1920/1536/1366/1024/768/390/320px verified all color presets, desktop single-row layout, representative screenshot amounts, no page overflow and unchanged Adjustment KPI rendering.

## V2.522 — Hide Adjustment dashboard diagnostic/help/type panels (7 October 2026)

Remove the first-open diagnostic disclosure above the Adjustment header, the About percentages disclosure below filters, and the entire Type Summary panel with its Sort. Avoid blank wrapper rows or retained margins where these blocks previously appeared. Overview proceeds from the existing header/tabs/filters to the current KPI cards and summaries. Other workspaces retain their existing charts, toolbars, notes and independent controls. Management keeps List Display and the dashboard customizer, without a Type Summary toggle.

## V2.523 — Adjustment Analysis Records (7 October 2026)

Analysis keeps continuous charts with Qty, SKU and Records aligned beneath each category. Records uses a teal default (#168a86), its own color input, clear count label, tabular values and selected-row cue. Add one 44px aligned row to graph and table layouts; existing responsive wrapping and complete-label tooltips remain. The four Graph Data choices wrap into two columns on small screens. Existing Both retains Qty/SKU legend and separate scales. Do not add cards or horizontal chart sliding.

## V2.524 — Adjustment Summary Records (7 October 2026)

Adjustment Summary adds a Records choice and aligned teal Records row beneath SKU, using the same typography, independent color input and selected-row cue as Analysis. Keep the 34px period heading and append a 44px count row; preserve the existing table layout and responsive period wrapping. Both remains Qty + SKU, with no new cards or horizontal chart sliding.

## V2.525 — Location Records and independent Analysis periods (7 October 2026)

Reuse Company Performance’s Monthly/Quarterly segmented Period controls and wrapping month/quarter buttons in each Analysis panel. Use readable selection captions stating This graph only; selected controls have aria-pressed. Keep continuous graphs and aligned rows with existing responsive wrapping. Horizontal Locations/SW record bars use teal by default and their own color input; retain complete names and exact count cells, with Total + % stacked for Records mode. Both remains Qty + SKU.

## V2.526 — Adjustment graph button handling (7 October 2026)

Keep existing toolbar typography, button grouping, selected-state feedback, wrapping period buttons and continuous graphs. Update only the clicked graph, preserving independent states and nearby charts. Show a compact graph-specific status only on an update failure; avoid application-wide blocking overlays or technical diagnostics.

## V2.527 — Analysis period identifiers (7 October 2026)

Selected period comparisons use compact PERIOD METRIC chips under series and readable period-labelled numeric rows below each continuous group. Category headings retain complete names; exact values and shares wrap safely. Graph Data hides disabled metrics in comparisons. Group columns wrap responsively, without page overflow or a horizontal slider. Saved per-panel metric colors also apply to all comparison bars. Isolated checks covered 81 period/metric/display combinations across all three Analysis panels and 1536/1366/1024/768/390/320px layouts, plus saved colors, table mode, 12 selected months, workspace replacement, sorting, labelled export columns and baseline aggregate restoration. Live database data was not exercised.

## V2.528 — Charges Report module name (8 October 2026)

Use Charges Report for the module navigation and Charges Report Dashboard for its dashboard heading. Reuse existing typography, icons, spacing and responsive rules. The shorter name fits the current UI without changing its layout. PHP syntax checks passed; no local application/browser testing or deployment was performed for this label-only patch.

## V2.529 — Employee Charges whole-peso display (8 October 2026)

Keep the existing Charges Report KPI and trend layout, typography, currency format and record counts. Rounded Employee totals still display two decimal places (.00), consistent with the financial KPI. The KPI tooltip identifies its raw source aggregate. No local application/browser testing or deployment was performed; modified PHP passed syntax lint.

## V2.530 — Hide rounding annotation (8 October 2026)

Keep the Employee Charges label, amount and record count hierarchy. Omit rounding matched supporting text to avoid unnecessary wrapping. Existing spacing, colors, typography and raw-total tooltip remain. PHP syntax lint passed; no application testing or deployment.

## V2.531 — Unified Charges Details (8 October 2026)

New Entry displays Charges Details with four grouped areas: Employee details, Charge information, selected-type details, and Amount/supporting details. Employee fields remain visible as the default; the dropdown contains only Lost Product, SR, Accountability and Other Charges. Selected type fields appear in one continuous, outlined group; inactive groups are hidden and disabled so their required fields do not block saving. Per-type unsaved values are retained while switching within the form. Labels are associated with controls; selection titles expose full option text. Grid columns adapt from desktop (4 employee / 3 shared) to tablet (2) and mobile (1), with min-width:0, wrapped action buttons and full-width remarks. Existing shared typography and buttons are reused. PHP syntax lint and JS syntax validation only; no database/browser/runtime tests or deployment, per user instruction. Responsive behavior reviewed statically, not visually verified.

## V2.532 — Directory mapping and type categories (8 October 2026)

Retain the V2.531 Charges Details layout, typography, responsive field grids and button styles. Directory branches filter immediately on group selection. Auto-mapped Area/H.O and Company show only the branch's mapped choice; full selected text is available in the title tooltip. Switching to an incompatible group clears the branch and stale mapped fields. Category dropdowns rebuild for each selected charge type, including independent SR negative/positive options. Saved legacy values can be shown with a saved label on initial editing; they are not added to the new-entry catalog. PHP/JS syntax validation passed; no database, browser, responsive runtime testing or deployment was performed per user instruction.

## V2.533 — Charges Details controls correction (8 October 2026)

The SW/Ocampos label now targets its single businessGroup ID. Existing layout, typography, responsive grids and mapped-value tooltips remain intact. Static markup/control review and PHP/JS syntax checks completed; no application, database, browser or responsive runtime tests or deployment were performed, per the user instruction.

## V2.534 — Restored and unified Charges Categories (8 October 2026)

Lost Product and both SR Category selectors show the same 22 product choices without duplicate singular/plural options. Accountability shows its restored ten choices. Existing saved legacy choices can still appear with the saved indicator while editing; they are excluded from new-entry choices. Preserve the current form hierarchy, responsive grids, labels and full-value tooltips. PHP lint and static catalog/consumer review completed; no application, database, browser or responsive runtime testing or deployment performed.

## V2.535 — Multiple Charges Details items (8 October 2026)

Selected-type items form one continuous responsive section with numbered rows, separators and Add Item/Remove Item controls. The last remaining row cannot be removed. Each row has unique input IDs and associated labels, tabular numeric values, full selection tooltips and clear computed Item Amount. Existing three/two/one-column form grids adapt for desktop/tablet/mobile. Total Charge Amount is visually read-only, with a concise computation hint and live item status; partial or invalid item amounts leave the total blank. Switching Charges Type retains that type’s unsaved rows. SR instructions explicitly state that Amount is entered manually. Saved items appear in the record drawer as escaped category/code/quantity/price/amount details. PHP lint and JS syntax checks passed; static responsive/data-flow review only, no application/database/browser runtime tests or deployment per user instruction.

## V2.536 — Charges Overview period comparison (8 October 2026)

Overview Branch/Section and Category previews become continuous responsive movement graphs in their existing positions, with independent Amount/Records/Both, Total/%/Total+%, Colors and Sort controls and unchanged View All links. Full period scope appears in wrapping legend chips; each movement row labels year and metric, and tooltips retain the full filter-period identity and exact value. Prior bars use the selected metric color at reduced opacity; text identifies each side independently of color. Difference values are neutral descriptive changes, not assumed good/bad outcomes. KPI comparisons wrap within the existing single-row desktop card grid. Paired rows adapt at tablet/mobile widths without horizontal sliders or clipped labels/values. PHP/JS syntax checks and static data-flow/responsive review only; no application, database, browser or visual runtime tests or deployment, per the user instruction.

## V2.537 — Charges Overview UI/UX polish (8 October 2026)

Approved Charges Overview composition: compact six-tile desktop KPI row, full-width Summary, paired lower Branch/Category panels. KPI icons and labels occupy the first row; full-width numeric values and record counts sit beneath, with comparison details on a separated final row. Semantic soft tints and ORDESK blue remain. Use 20px panel titles, 12–13px supporting/chart labels, readable tabular values and consistent panel/toolbar spacing. Lower charts remain continuous rows with dividers, rank badges and share annotations, not carousels or individual graph cards. Controls wrap naturally; panels allow popovers to extend without clipping. Exact KPI values and long branch/category labels expose tooltips, with wrapping for exceptionally long values. Responsive breakpoints use actual content width where supported, with viewport fallbacks and stacked graphs on narrow screens. PHP/JS syntax checks and static CSS/data-flow review only; no browser/runtime/visual tests or deployment per user instruction.

## V2.538 — Audit-approved Charges Overview (8 October 2026)

V2.538 supersedes the V2.537 Overview composition with the approved Audit Canvas. Use a white continuous KPI strip, two-column main trend/category panel row, full-width branch preview, then two-column employee trend/company previews and full-width Audit Matrix Summary. Every lower section remains in the same content column to the right of the existing sidebar, including More insights. Use actual content-width container queries with viewport fallbacks, stack graph panels on smaller screens, wrap full names/exact amounts, and retain a bounded responsive matrix table. Category semi-donuts indicate share, not goals or performance scores; exact signed values remain alongside the magnitude fill. Both uses independent metric plots/scales. Prior series use lighter/dashed styling plus explicit year labels. Graph Options provides compatible type choices, native keyboard controls, Escape/focus restoration, color reset and per-graph reset; only one options menu opens at a time. Chart settings are remembered locally per account. Existing logo/icons and ORDESK colors remain. PHP/JS syntax checks and static review only; browser/responsive visual QA is not claimed because the user prohibits local runtime testing.

## V2.539 — Overview chart proportions and Display controls (8 October 2026)

V2.539 corrects the main and Employee Charges Trend to the approved chart proportions: larger bar/line plot, numeric axes, readable quarter/month labels, explicit year legend and complete values. Use separate vertical lanes for current/prior quarterly value labels so nearby bars/points do not overlap. Keep aligned values below for exact amounts, Total+% and responsive readability. Category Breakdown returns to four current-period semi-donuts in Amount mode with category, amount, records and compact prior-year text; Both displays one current gauge per enabled metric, retaining independent scales. Remove duplicate prior-year arcs and hide verbose chart calculation paragraphs from the screen. Full filter identity is retained in legend tooltips and the existing context row. Grid panels align at the top rather than stretching to match the taller neighbor. All content stays inside the original main container. PHP/JS syntax validation and static review only; no browser, visual or runtime testing performed per user instruction.

## V2.540 — Compact trend period-value tables (8 October 2026)

V2.540 follows the approved compact period-table sample for both Charges Trend and Employee Charges Trend. Replace month-by-month paragraph/card blocks with a native Period values disclosure, collapsed initially. Display Current/Previous year scope once, sticky column headings, right-aligned tabular values, period row headings, subtle alternating rows and a bounded 280px vertical scroll area. Both has separate readable tables instead of squeezing four value columns together. At smaller widths, wrap long values/headers with readable 12px text, preserve three-column comparison layout and prevent page-level horizontal sliding. Visible focus states and a labeled keyboard-focusable scroll region are provided. The existing sidebar-aware containers, category gauges and independent Graph Options remain. PHP/JS syntax and static review only; no runtime/browser/responsive visual tests or deployment per user instruction.

## V2.541 — Overview spacing cleanup (8 October 2026)

V2.541 removes the redundant comparison context strip above KPIs. Paired Overview cards align their lower edges; flexible continuous plots occupy available height with recalculated SVG geometry instead of distorted text or gray exterior gaps. Company row spacing is compact while names, tooltips and numeric values remain complete. Stacked cards below 900px content width use natural heights; small charts retain a 220px minimum. Native Period values disclosure, independent Graph Options and established sidebar-aware containers remain. Verification is PHP/JS syntax and static review only; no rendered responsive or local application testing per user instruction.

## V2.542 — Respect selected years in Overview (8 October 2026)

For a multi-year selected scope, show the selected years with Selected Period, without a Previous Year legend. Period values shows Selected scope and one Amount or Records column per enabled metric; no hidden-period comparison caption. KPI prior amounts/change percentages and category prior captions are absent for this scope. Single-year comparison retains its Current/Previous wording. Approved layout, responsive styling, exact value disclosure and independent controls remain unchanged. Verification: PHP/JS syntax and static data-path review only; no local runtime/browser testing or deployment.

## V2.543 — Explicit selected-year comparisons (8 October 2026)

Maintain the approved Overview composition and continuous charts. Single year has one year legend/series. Two years use a strong blue and light blue default with labeled, customizable year colours; more years receive distinct series colours and line dash patterns. Category gauges identify the newest selected year and show each additional selected year as a compact labeled share bar with exact amount/count rather than duplicating large gauges. Year labels also appear in horizontal rankings and Audit Matrix rows. For one/two years, Period values uses explicit year Amount/Records columns; three or more years use readable Period/Year/value rows to prevent squeezed columns. Both has separate Amount and Records tables. Small tables stack values with year labels; no horizontal graph sliding. KPI combined totals are explicitly labeled, year values and two-year change are aligned, and amounts stay on one line. The continuous KPI strip uses six columns at 1100px content width and above, then three/two/one as width decreases; graphs retain V2.541 paired-card sizing. Exact long plot values stay in titles/tables if inline labels would overlap. Only PHP/JS syntax and static review were performed; no browser, responsive visual, application/database tests or deployment per user instruction.


## V2.544 — Compact Overview KPI breakdown (8 October 2026)

KPI scope appears once above the continuous strip. Per-year detail is grouped in a keyboard-accessible native Year breakdown, closed by default. Expanded values align in a table; narrow layouts stack labeled cells. Money stays on one line.


## V2.545 — Full-width Company Performance (8 October 2026)

Company Performance spans the content area formerly shared with Employee Charges Trend. Line plots show numbered company positions, tooltips and a responsive full-name key to prevent axis-label overlap. Bar remains the default; year legends, exact values and graph controls are preserved.


## V2.546 — Compact Company chart sizing (8 October 2026)

Company Performance fills content width without an oversized plot. Line chart height is 300px desktop and 250px on small screens; axis labels retain 12–14px sizes. Full-name key, tooltips and exact-value disclosure remain available.


## V2.547 — Audit Report download layout (8 October 2026)

Approved Download Report modal retains blue/white styling, layout radio cards, included-page lists, file formats and footer actions. Audit pages use continuous KPI summary, compact quarterly/monthly bars, category semi-gauges, full-name company bars and SW/Ocampos comparison. Tables align year amount/record columns; long names wrap, values stay on one line. Up to three years use columns; larger selections use labeled year rows. Page navigation and Fit page replace long preview scrolling. Additional pages are expected for long tables.


## V2.548 — Report activation fix (8 October 2026)

Audit Report and Custom Sections cannot disappear because an optional script or strict DOM-count gate failed. The visible V2.548 subtitle identifies the active exporter; incomplete source errors appear in the existing preview status.


## V2.549 — Report gauge preview repair (8 October 2026)

Report subtitle contains product/workspace only. All four category semi-gauges use fixed 115×63 display bounds with full track and visible percentage. Colors: Lost Product red, SR purple, Accountability amber, Other gray-blue. Preview page navigation starts at the top.


## V2.550 — Overview settings and report customization (8 October 2026)

Included sections and chart customization are collapsed by default. Graph selector edits only one graph; report status identifies overrides. Blue/white controls preserve existing modal hierarchy and keyboard focus. Line/Bar charts include exact-value tables, year legends and full-name company keys. Both uses independent metric scales; long chart tables continue with repeated context/headers.


## V2.551 — Audit report page grouping (8 October 2026)

The grouped Audit Page 1 uses compact charts and consistent spacing. Native line/bar plots include compact value labels. Table chart types remain inside their respective Page 1 card. Page 2 detailed tables retain complete values and repeated headers on continuation pages. This supersedes V2.550 standalone chart-value pages.


## V2.552 — Grouped detail page (8 October 2026)

Page 2 compact aligned tables present all three Audit-requested sections together. Company/branch/area names wrap. Remaining branch/area rows continue with repeated headings; a five-row preview is explicitly labeled. This refines V2.551, which could move an entire section to a later page.


## V2.553 — Presentation graph options (9 October 2026)

Graph controls are collapsed like Overview and each graph is independent. Presentation Page 2 stacks Summary and Area on the left, all Branch rows on the right in three columns or a continuous numbered Line with full-name key. Exact selected-year labels and values remain aligned; large selections fit proportionally. Page 1 composition is retained.


## V2.554 — Year indicators and compact Summary (9 October 2026)

Year legends use explicit color samples and solid/dashed/dotted line patterns matching rendered series in all Charges chart workspaces. Category semi-donut legend labels distinguish the first-year Gauge and later-year Comparison bars, with matching labels at the values. Charges Summary plots are 300px desktop/250px mobile and SVG coordinates match rendered width so labels retain normal font sizes.


## V2.555 — Overview composition (9 October 2026)

Overview is a responsive interactive composition, not a fixed two-page canvas. Panels align at the top with compact 300px plots (250px mobile), independent collapsed Graph Options, full names and matched year samples. Performance section uses 40/60 left/right proportions and stacks on smaller widths. Changes are scoped to Overview; Trends and report presentation sizing remain as approved.


## V2.556 — Overview spacing (9 October 2026)

Overview panels flow independently in two columns instead of waiting for the tallest panel in each row. Left: Trend, Company, Summary, Area. Right: Category, SW/Ocampos, Branch. Fixed row gaps are removed; 18px vertical spacing is retained. Smaller content widths use original DOM order in one column. Graph/Period-values changes remeasure panel heights, without clipping or hiding content.


## V2.557 — Simplified Audit Overview (9 October 2026)

Overview follows a single full-width vertical reading order: KPI, Trend, Category, Company, SW/Ocampos. Chart sections use 16px spacing and intrinsic content height; plots are compact (280px desktop, 250px small widths), with normal-size year samples and independent collapsed Graph Options. Category gauges use four columns at wide content widths, two at medium widths and one at narrow widths. Complete company names wrap in a compact key. No masonry positions, tallest-row gaps or extra performance previews remain. This supersedes V2.556's column flow.


## V2.558 — Report-style Overview grid (9 October 2026)

Overview follows the executive report grid: full-width KPI, then Trend/Category side by side, then Company/SW-Ocampos side by side. Equal-width grid cells stretch to their row height, with 16px spacing and intrinsic content height; chart plots retain V2.557 compact sizes and normal-size labels. Category uses a compact 2-by-2 gauge arrangement; full company names stay in one readable key column. Content widths below 900px stack sections in their existing reading order. No masonry positioning or fixed panel height is used. This supersedes V2.557 single-column desktop composition only.


## V2.559 — Canonical SOUTH Area filters (9 October 2026)

Area/H.O shows one readable SOUTH (M) option and one SOUTH (P) option. Keep SOUTH separate and preserve complete labels. Show the currently applied Area/H.O in the collapsed filter summary and Trends chart subtitle using existing wrapping typography. Selection changes remain explicit via Apply Filters; the subtitle does not claim unsaved selections are already applied. The approved Overview grid and independent chart controls are preserved.


## V2.560 — Branch Performance in Trends (9 October 2026)

Add Branch / Section Performance beneath Charges Summary in Trends, never in Overview. Keep a full-width compact panel, complete branch labels and matching year indicators. Horizontal bars use intrinsic content height for ten groups; Line uses a 300px plot (250px small screens) with numbered positions and a complete-name key that stacks on smaller screens. Header and controls wrap; per-graph settings remain in collapsed Graph Options. Applied Area/H.O appears in the subtitle.


## V2.561 — Rank label spacing (9 October 2026)

All horizontal Branch/Company rank labels in Charges workspaces use a shared layout: a non-shrinking numbered badge with period, 8px visual gap, and a separately wrapping complete label. Multi-digit ranks expand naturally without squeezing names. A literal separator retains readable text when copied or captured. Numbered Line-chart keys use outside markers and 6px label padding. Existing report-generated labels already use a period and space and are retained.


## V2.562 — Three-page presentation download (9 October 2026)

Audit report uses 1920x1080 landscape presentation pages. Page 1: KPI strip, full-width Trend, Company/SW-Ocampos pair. Page 2: four-column Category gauges then Summary; Both uses two metric columns. Page 3: Area left 30%, full Branch right 70% with adaptive 1-6 columns or continuous numbered Line plus full-name key. Charts are rasterized at their card dimensions with normal-size text, consistent 16-20px gaps and aligned exact values. Fit uses modest uniform scaling and an explicit density error instead of cropping groups or silently shrinking arbitrarily. Download modal shows three-page grouping, collapsed report chart options and compact file-format choices. PPTX images match preview; PDF adds no extra frame.


## V2.564 - Audit slide fit correction

V2.564 corrects Audit preview page fitting: compact Page 1 row spacing, image/font readiness before measurement, computed padding/header/footer budget, and a bounded compact reflow before existing minimum-scale validation. Scaled content is absolutely positioned in its measured-height holder so unscaled layout cannot inflate scroll bounds. All three page groups, graph choices, selected rows, values, formats and authorization remain unchanged. Unusually dense selections retain an explicit readability error rather than crop data.


## V2.565 - Company and line controls

Company Performance includes every company already present in the existing filtered aggregate, including applicable zero-activity rows; existing business exclusions remain. No new query or financial change. Independent Line Value Labels ON/OFF defaults ON, persists with graph options, and follows dashboard settings into report customization. Collision-free labels use bounded free lanes; values too crowded for a lane remain accessible through exact point tooltips and complete value tables. Axis ticks use abbreviated names with full-name tooltips rather than unexplained ordinal labels. Company horizontal list uses compact rows and sticky header/vertical scrolling. Reports remove Top 5 truncation, retain all company rows and share denominators, and chunk dense horizontal/table companies. Existing three-page readability limits still apply to exceptionally dense exports; Excel retains complete rows. Adjustment is unchanged.


## V2.566 - Company Values and Bar default

Company charts migrate once to Horizontal Bar, retaining sort, metric, display, value labels and colors; later explicit Bar/Line/Table choices persist. Company Values appears in Bar and Line as a sibling after the scroll viewport, with explicit summary click/Enter/Space state transitions, synchronous open-state retention, aria-expanded and rotating chevron. Values tables use complete filtered company rows and current exact totals/share formatting. Company X-axis ticks adapt to actual pixel width and avoid intersecting labels; full names remain in tooltips and values tables. Custom report clones uncap the company-row viewport before pagination. No database, calculation, permissions or Adjustment changes.


## V2.567 - Shared Charges Values activation

All disclosures generated by charges_overview drawPeriodValues now share the explicit full-summary click/Enter/Space transition, synchronous expanded state, aria-controls/aria-expanded, rotating chevron, and bounded hit-area styling previously limited to Company Values. This covers Charges Trend and other shared chart value disclosures in Charges workspaces. Per-chart open state and exact-value table formatting remain unchanged. No financial/filter/export data, query, permission or Adjustment changes.


## V2.568 - Charges expandable values and shared Graph Options

Shared Company/Period Values tables expand to their full natural height and use the page scrollbar. Plot/list viewport limits remain separate. Every cov_panel Graph Options uses the same Charges-scoped controls, select spacing, focus/hover states and inline Colors editor. Sort is a compact non-growing control. Desktop menus clamp horizontally and choose available space above/below the trigger with one bounded menu viewport; at 900px and below they expand inline without an internal height limit. Existing outside-click/Escape, supported options, renderer handlers, stored selections and export stripping are retained. No data, queries, financial/filter rules, permissions or Adjustment changes.


## V2.569 - Screenshot-approved shared Graph Options

Every Charges cov_panel (Overview, Trends and Branch & Company) marks its Graph Options with data-cov-options-ui=shared. The late-loaded charges_graph_options.css component fixes the screenshot's 340px popover, typography, aligned control rows, full-width Colors/Sort, compact Reset and consistent selected/hover/focus states regardless of inherited workspace toolbar rules. Link-based Period/Trend Data choices have an explicit choices wrapper and only appear where already supported. Existing supported options, links, sort injection, chart handlers, settings keys, viewport fitting and outside-click/Escape are unchanged. Smaller screens/cards expand the same menu inline; very narrow screens stack labels. Download Report still reads existing controls and strips the menu from capture. No calculation/data/query or Adjustment change.


## V2.570 - Functional graph Period and dataset controls

All Charges cov_panel menus now share eight working control groups, including independent Monthly/Quarterly and Total/Employee dataset switches. Trends plot the selected period bins from existing reconciled covReportPeriods. Group charts retain their category/company/location identity; their Period row adds a month/quarter scope selector. Initial All filtered periods preserves existing totals; choosing Monthly/Quarterly selects the first available filtered bin, and All filtered periods remains available. The period scope and data mode are shown above the chart and in tooltips; percentages and scales are recomputed over the selected full model. Group projections reuse canonical ada helpers over already-filtered rows; Employee selections use existing source/monitoring dimension matching, while grouped amounts keep their existing raw aggregate rules. Company catalog zeros and approved exclusions remain. Saved controls are independent; Reset restores the applied default dataset/period and full scope. Download Report shares prepared graph choices and scope, supports report-only overrides, and preserves signed export contracts. No SQL, records, permissions, imports or Adjustment changes. This supersedes earlier guidance limiting Period/Trend Data to temporal charts.


## V2.571 - Remove Trend Data controls

At the user's request, remove the Trend Data Total Charges/Employee Charges row from every shared Charges Graph Options menu and the report chart editor. Keep the existing current/applied or saved dataset state and report inheritance internally; this UI removal does not silently switch existing chart datasets. Period/scope, type, metric, display, colors, sort, reset and line value-label controls remain. Captions still identify the represented dataset. No aggregate/filter/SQL/permission/Adjustment changes. This supersedes the V2.570 requirement to show eight control groups.


## V2.572 - Category table labels on one line

Category Breakdown value tables use automatic column layout and non-wrapping category label cells. This replaces the shared fixed 19% first-column restriction for category tables only, allowing Accountability/Other Charges/Employee Charges to display completely on one line. Numeric formatting and other chart tables remain unchanged. Existing narrow-container stacked rows are retained. No data/calculation/filter change.


## V2.574 - Multi-period dashboard comparisons

Charges group graphs project every applied monthly/quarterly bin into year-period cells, using existing prepared group aggregates. Monthly/Quarterly no longer selects the first period; stale single-scope preferences migrate to all comparisons. Applied month/quarter filters still constrain bins. Horizontal bars retain group identities and show each period with exact values; line graphs transpose the same cells onto a period X-axis with group/year series. Full-name checkbox/color legends permit one/multiple/all groups; deselection affects only the visual plot, not underlying data or complete company value tables. Percentages use full filtered group denominators per year/period. Separate Amount/Records scales, signed values, catalog zeros and company exclusions persist. Trend Data returns under the latest explicit user requirement. Category gains compatible Line mode. Annual keys remain on rows for the existing three-page audit report summary, while dashboard/custom table exports retain actual period-series cells. No SQL or accounting/filter/permission/Adjustment changes. This supersedes V2.570 single-period scope behavior and V2.571 removal of Trend Data.


## V2.575 - Final Company comparison cleanup

Trend Data is exposed only in Charges Trend Graph Options and its report editor. Hidden chart dataset state remains intact; removing a control does not switch stored/applied datasets. Category projection, renderer, layout and interactions remain unchanged. Company Bar now means Charges Trend-style vertical bars (the user's latest clarification), with all filtered companies in continuous compact period plots on a common metric scale. Horizontal Bar remains an alternative. JAN-DEC/Q1-Q4 use the existing prepared filtered cells; Line uses real period axes and defaults to the first three companies in the current order. One searchable full-name selector supports any, multiple, all or no companies; selection affects only Bar/Line visual visibility, never complete Company Values, financial sums or percentage denominators. Bar defaults to all companies, Horizontal/Table always retain all companies. A one-time presentation migration chooses Bar and resets plot-only selection; other settings and datasets persist. Company legend no longer duplicates a year marker for every period. Company names, tooltips, Amount/Records/Both, Total/percent/both and the existing full-height accessible Company Values disclosure remain. Company horizontal comparisons grow with the page; no new nested scroll viewport. Report accepts the new Bar setting through its existing renderer; the approved annual three-page Audit layout is retained. No database, query, filter, permission, import or Adjustment changes. This supersedes the V2.574 universal Trend Data control and the previous Company Horizontal default only.


## V2.576 - Compact Category Breakdown

Category Breakdown removes the verbose repeated period/gauge legend, dataset caption and comparison-bar prose from the main display. The main gauge grid keeps its existing first filtered year-period cells and signed shares, with one explicit year-period legend. All prepared monthly/quarterly values remain accessible through a collapsed Monthly/Quarterly comparison disclosure with full-label rows, exact values and metric-specific bars on full-data scales. This disclosure preserves state and supports full-summary click, Enter and Space without a nested scroll area. Category selection moves into its existing Graph Options; Colors remains the single color editor. Category Line legends now identify the actual category/year series, while Bar/Table use compact year identification. Existing type, period, metric, display, color, sort, reset and value-label handlers and selected dataset remain intact. Percent shows the signed share once; Total uses a compact actual value in the gauge and exact value below; Both uses share inside and exact value below. Gauge fill remains the existing capped absolute signed share. Company Performance and Charges Trend are unchanged. Prepared financial projections, denominators, filters, authorization, database, imports and Adjustment are unchanged. The existing Audit Report remains unchanged; complete numeric period cells remain in the chart model even when the comparison disclosure is collapsed.


## V2.577 - Overall Category gauges, period comparison below

Category's compact main gauge grid now shows each selected year's overall category totals over all applied filters, using the existing prepared annual year cells. Its legend identifies year/Overall, never JAN/Q1. Main shares use that year's full filtered category base, independently of plot-only category selection; amount share remains signed amount / sum of absolute category amounts and records share uses all category records. Do not sum monthly or quarterly cells to reconstruct annual values. Temporary overall presentation series, bases and tooltip caption are restored before rendering the existing Monthly/Quarterly comparison disclosure, which retains its true period cells, metrics, formatting, scales and expanded state. Multiple selected years have separately labeled gauges and denominators. Total prints its value only inside the gauge; exact precision stays in tooltips and period data. Both keeps an amount/count below a percent center; percent-only remains non-duplicated. Company Line's long separate legend is replaced by selected-year identification and a company count, with complete names and actual colored/dashed per-year keys inside the existing searchable Compare companies selector. User-selected visible companies, including an explicit All selection, are not changed. Graph Options, financial values, chart transformations, Company plots, Charges Trend and report export models remain unchanged. No query, financial source, filter, permission, import, database or Adjustment change. This supersedes V2.576's first-period main gauge only.


## V2.578 - Category Breakdown content-height card

The Overview Category Breakdown card opts out of the two-column grid's equal-height stretching. Its height follows its own content: overall gauges and the collapsed comparison heading end with the normal card padding, even when the neighboring Charges Trend has separate Amount and Records plots. Opening Monthly/Quarterly comparison expands the Category card naturally; closing it restores its content height. Its chart container does not grow to fill the grid row. Keep the existing grid columns, reading order, spacing, responsive breakpoints and other cards' sizing. This is a Category-only exception to V2.558 equal-height panels. Graph Options, comparison disclosure handlers, overall gauges, period data, exports and financial calculations are unchanged.


## V2.579 - Independent Overview columns and selectable comparison periods

Overview uses two independent content-height desktop columns: Charges Trend/Company on the left and Category/SW-Ocampos on the right. Opening or closing a comparison never reserves a matching row height in the opposite column. Smaller screens stack the columns in DOM reading order (Trend, Company, Category, SW), keeping keyboard/screen-reader navigation consistent with the visual sequence without duplicated views or resize scripts. One remaining column fills the available width. Cards, typography, graph identities, settings keys and hidden audit sources remain intact. This supersedes V2.578's Category-only alignment exception, which could still leave exterior grid-row gaps.

Every shared Charges Graph Options menu except Category Breakdown includes a compact Compare periods disclosure inside its existing Period group. Monthly lists JAN-DEC; Quarterly lists Q1-Q4. Native checkbox selections permit any nonadjacent subset, with All/Clear, a concise selected summary, complete labels, visible focus and disabled periods outside the applied dashboard filters. Monthly and Quarterly selections persist independently per graph/account in existing localStorage; Reset restores all applied periods. An empty selection prompts for a period rather than inventing values. Existing prepared temporal rows/group year-period cells are selected in memory; no new SQL or aggregation. All groups/companies and annual cells remain in the model. Trend percentage bases keep the complete applied-period denominator; group shares retain full filtered group denominators per selected year/period. All existing metric, display, color, sort, dataset, type and value-label settings remain active. Category's overall gauges, full lower comparison and controls are unchanged and receive no new selector. Standard three-page Audit Report retains its approved annual layout and export implementation; dashboard numeric models contain selected period cells. No financial record, database, filter, permission, import or Adjustment changes.


## V2.580 - Category period selection and SW/Ocampos vertical Bar

Category Breakdown now includes the shared Compare periods checklist, independent Monthly/Quarterly saved subsets and All/Clear/Reset behavior. Main Semi-donut gauges continue using each year's complete applied-filter annual category cells and denominators. Only the lower comparison uses the selected real period cells. Its disclosure remains present for a single selected period, as well as zero selections (with a selection prompt); overall gauges remain visible on Clear. Alternative Category Line/Bar/Table modes use the selected periods normally. This supersedes V2.579's Category exception only.

SW/Ocampos Bar is now the same vertical plot component as Charges Trend: selected months/quarters on the X-axis, side-by-side group/year bars on one shared scale per metric, exact scope/value/share tooltips and complete expandable Period values. It reuses the existing groupPeriodLines transformation without changing values or share bases; temporary transformed rows/series are restored after rendering. Line, Horizontal Bar and Table remain available. A one-time migration moves the old horizontal Bar default to vertical Bar, preserving other preferences and existing Line/Table choices; later explicit Horizontal selections persist. A concise group/year legend matches the actual group colors and Line patterns. SW group colors live once in Colors; visualization-specific unused color inputs are hidden, while saved colors are retained. Report inheritance and report-only SW chart type choices accept Bar through the existing annual Audit renderer; the approved three-page annual report layout remains unchanged. Independent Overview columns, Company, Charges Trend, calculations, applied filters, aggregates, permissions, imports, database and Adjustment are unchanged. No new SQL or dependency.


## V2.581 - Visible values on every Charges vertical bar

The shared Charges vertical Bar renderer now shows compact peso values above every bar, or exact integer counts for Records. Percentage and Total + % display modes retain the existing share calculation; Both uses two compact lines. The year/group remains in the existing legend, while bar and value hover titles retain the exact scope, amount/count and share. Zero bars keep visible zero labels; negative labels sit beneath their bar endpoint. The previous four-period/two-series label limit and width-based omission are removed. This applies to Charges Trend, Company comparison, SW/Ocampos and other Charges workspaces using this shared renderer. Line Value Labels ON/OFF, horizontal exact-value rows, gauges and tables remain unchanged.

Responsive Bar fitting keeps text in CSS pixels. Deterministic label lanes avoid neighboring text and filled bars, adding a small leader only when displaced. The SVG grows vertically only for necessary label space; months remain accessible without horizontal sliding. Crowded period ticks rotate instead of overlapping. Cached canonical coordinates and a stable CSS base height prevent repeated resizes from compounding geometry or chart height. No financial aggregation, shares, sorting, period/group selection, colors, queries, records, permissions, imports or Adjustment code changes. Download Report code and its approved annual layout are unchanged; dashboard SVG labels remain serializable.


## V2.582 - Company KPI Scorecards (12 October 2026)

Company Performance "View All" (Overview and Branch & Company) opens an interactive Company KPI Scorecards dialog instead of navigating away; Ctrl/Cmd+click still opens the Branch & Company workspace, and `#company-scorecards` deep-links the dialog. Every company in the existing Company Performance universe gets a card: rank, amount, records, branch count, share (signed amount / sum of absolute company amounts), share bar, Monthly/Quarterly sparkline, peak period, category mix and, for multiple selected years, per-year amounts with change (first vs second selected year). Summary tiles show active companies, combined amount/records, top company and year change or average. Users can search, show All/With activity/No activity, sort (amount, records, A–Z, change), switch Cards/Table and Monthly/Quarterly; choices persist per browser. A card opens a detail panel with KPIs, a period chart plus exact period-values table, category breakdown, Branch / Section ranking, previous/next navigation (arrow keys) and, for Audit/System Admin, Open Records filtered by company, year, month, quarter and branch. Export CSV downloads the visible list; Print / PDF prints the cards in A4 landscape.

Data comes from `helpers/company_scorecards.php` (`ccs_payload`), a projection of the same filtered `$analyticsRows` and `$companyTotals` already used by Company Performance using `ada_is_active_charge()`; company, year, period and category sums reconcile to the panel totals. No new SQL, schema, permission, import, export or financial rule changes. Assets: `assets/company_scorecards.js`, `assets/company_scorecards.css` (loaded only when the dialog is rendered).


## V2.583 - Inline Company KPI Cards in Branch & Company (12 October 2026)

Supersedes V2.582's dialog. Company Performance "View All" (Overview) and All Company Breakdown "View All" now navigate to `workspace=branch_company#company-kpis` with the current filters. The Branch & Company workspace starts with a full-width Company KPI Cards panel above the existing Branch / Section, Company and Area panels, which are unchanged. Cards (4 per row desktop, 3 at 1400px, 2 at 1024px, 1 at 600px) show rank, share, company, amount, records, branches, share bar, Monthly/Quarterly sparkline, peak period and, for two or more selected years, a change chip. Search, sort, All/With activity/No activity and Monthly/Quarterly persist per browser. Clicking a card opens an in-page detail panel below the grid (KPIs, per-year values, period chart with exact period values, category breakdown, Branch / Section ranking, previous/next, Open Records for Audit/System Admin); Escape or the close button collapses it. Export CSV downloads the visible list. The print/dialog mode is removed.

Typography and density follow the V2.520 shared KPI rules: Segoe UI Variable stack, 9px/900 uppercase labels, clamp(15px, 1.05vw, 18px) values with 1.15 line-height, 10px/750 supporting text, 12px card padding, 1px #e0e9f6 border, 14px radius, 10px grid gap and no shadow. The panel is a `div.panel` so the shared dashboard sort and report-section scans ignore it. Data, reconciliation and the `ccs_payload` projection are unchanged from V2.582; no new SQL, schema, permission or export changes.


## V2.584 - Company KPI Cards Graph Options (12 October 2026)

The company detail panel gains an interactive graph. Quick controls above the chart: Group by (Month/Quarter, Category, Branch, and Year when two or more years are selected), Chart (Bar, Line, Area, Table) and Metric (Amount, Records). Graph Options holds Display (Total, %, Total + %), a Months/Quarters checklist with All/Clear/Reset, Compare with (selected years, or up to four other companies with selected years combined), Stack by category (single bar chart, selected years combined), Value labels, Sort and Top 5/10/All for Category and Branch grouping, series colors and Reset graph. Choices persist per browser and apply to every company. Line and Area apply to period grouping; Category, Branch and Year grouping render as bars, or ranked bars when there are more than eight rows. The popover stays open while options change, closes with Escape or Done, and opens inline under its button on small screens. Export graph downloads the plotted data as CSV; labels hide when crowded and exact values stay in tooltips. The category and branch lists beside the graph follow the chosen Metric and periods; the KPI tiles keep the full filtered scope.

`ccs_payload` now carries amount and record arrays per period and selected year for each company, category and branch, built from the same filtered rows with no new SQL. Company, category and branch sums reconcile to the card totals. No schema, permission, import, export or financial rule changes. Typography stays on the V2.520 KPI scale (9px labels, 10px supporting text, 1px borders, no card shadow).


## V2.585 - Overview without Company Performance, Download Report page 4 (12 October 2026)

The Charges Overview shows three panels: Charges Trend, Category Breakdown and SW / Ocampos Breakdown. Charges Trend fills the left column beside Category and SW / Ocampos stacked on the right; a small Company KPI Cards link under the KPI row opens Branch & Company. Company Performance is removed from the Overview, from the Audit report and from Customize report charts. All Company Breakdown (Branch & Company) and Company KPI Cards are unchanged.

Audit Download Report page 1 shows KPI Summary, Charges Trend and a full-width SW / Ocampos Breakdown. Pages 2 and 3 are unchanged. Page 4 (and following pages, 15 companies per page, 5 cards per row) shows Company KPI Cards: a summary strip (combined amount, active companies, top company, year change or average per active company) and a card per company with rank, share, name, amount, records, branches, share bar, mini trend with peak, category mix stripe and, for two or more selected years, per-year amounts with change. One category legend sits under the grid. Footers show Page X of N for the actual page count. PNG, PDF, PowerPoint and Excel include the added pages; Excel replaces the Company Performance sheet with a Company KPI Cards sheet using the same amount, records and per-year columns.

Report options (Customize report charts > Company KPI Cards): Show (all or with activity), Sort (including biggest increase or decrease for 2+ years) and Mini trend (Monthly, Quarterly, Off). By default the page follows the choices last made on the Company KPI Cards page in the same browser. The existing fit check still stops an unreadable layout. The data comes from `ccs_payload` through `ccs_report_model`; no new SQL, schema, permission or financial rule changes.


## V2.586 - Page-first report options (12 October 2026)

The Audit Download Report options panel is organized by report page instead of one long list of chart settings. Four page cards (1 Executive Overview, 2 Category & Summary, 3 Area & Branch, 4 Company KPI Cards) each state what the page contains. Only one card is open at a time; opening it shows just that page's controls and moves the preview to that page when a current preview exists. Pages with two charts use a Chart selector inside the card.

Everyday controls are always visible: Chart style, Show (Amount, Records, Both) and Values (Total, %, Total + %). Compare by (Monthly or Quarterly), Data (Charges Trend only), Value labels, Order and Colors sit under More options. Page 4 offers Show, Sort and Mini trend. Pages that differ from the dashboard settings show an Edited badge, the panel says how many pages are customized, each page has Reset this page, and the footer Reset restores everything. The old Included sections list is removed because the page cards replace it. Update Preview is pinned to the bottom of the options and shows changes pending when the preview is out of date.

Presentation and interaction only: the same settings objects, report data, rendering, formats, permissions and downloads. No new SQL.


## V2.587 - Adjustment Overview KPI cleanup (12 October 2026)

At Audit's request the Adjustment Report Overview replaces the Records KPI card with Total Quantity as the first card of the Quantity row, mirroring Total SKUs at the start of the SKU row. Quantity row: Total Quantity, Item Qty, Positive Qty, Negative Qty, Total Sum. SKU row is unchanged. Total Quantity equals positive Qty plus absolute negative Qty and supports the existing Total, % and Total + % display switch; its supporting text reads All quantity in current filters. The card keeps the same size, color tint and one-line value fit as its neighbours. Records is no longer listed in the Overview KPI block or in the KPI Summary of Download Report; record counts remain in the other dashboard and report sections. No query, filter, calculation, permission, import or schema change.

V2.587 follow-up: in the SKU row the second card is renamed from Item Qty to Item SKU (Positive + negative SKUs, excludes zero/blank) because it counts SKUs, not quantity; its value is Total SKUs minus zero/blank Quantity SKUs. The note under the KPI rows explains the difference. The SKU row names use SKU wording only because quantity is already shown in the row above. Values and calculations are unchanged.

V2.587 follow-up 2: on the Adjustment Overview the Total SKUs KPI now equals Item SKU (positive SKUs plus absolute negative SKUs) so both cards match, mirroring Total Quantity and Item Qty. Both exclude SKUs whose Quantity is zero or blank; the note under the cards shows how many are not counted. Verified against the 2026 workbook: 178,896 positive plus 174,424 negative SKUs gives 353,320. Only the Overview KPI card and its note changed. SKU columns elsewhere (Adjustment Summary periods, Location, Company, Analysis and percentage bases) still count every encoded SKU row and are unchanged pending a decision on one SKU basis for the whole dashboard.


## V2.588 - Total Records bar on the Adjustment Overview (12 October 2026)

The Adjustment Overview KPI block starts with a slim full-width Total Records bar (icon, label, count and the text Posted records in current filters) above the Quantity and SKU rows. A bar was chosen instead of an extra card so both KPI rows keep five equal cards and the Total Quantity and Total SKUs pairing stays intact. The bar uses the existing KPI tint, border and typography, sits on one line on desktop and wraps on small screens. The count is the existing posted-record total for the current filters. Download Report KPI Summary lists Total Records first; Quantity and SKU row labels are now chosen by grid class instead of grid position. No query, filter, calculation, permission or schema change.


## V2.589 - Ready for Release counts as Completed in Stock Control Jobs Reports (12 October 2026)

In the Stock Control Jobs Reports, a job in Ready for Release (FOR_BRANCH_RELEASE or FOR_BRANCH_RECEIVE) has finished Goldsmith work and is counted as Completed. The Completed KPI, the Completed stage of Workflow Overview, the Completed Job Status filter group and the exported summary rows include these jobs; the Completed KPI note shows how many of them are waiting for release. Ready for Release remains its own KPI and stage, and the operational total in Workflow Overview does not double count it. Goldsmith Workspace and Actual Goldsmith rows show a completed count beside the job count, using the same rule. This is report counting only: Job status, the Branch release step, Billing and Audit gates, the Goldsmith Accomplishments queue and every workflow transition are unchanged, so a Ready for Release job still shows Ready for Release in its own record and list.


## V2.590 - Cleaner Goldsmith Workspace and Actual Goldsmith panels (12 October 2026)

In Stock Control Jobs Reports the Goldsmith Workspace and Actual Goldsmith panels are laid out as compact tables with a header row (Workspace or Goldsmith, Jobs, Share, Completed): name, share bar, bold job count, muted share percentage and a green check chip with the completed count. Numbers are right-aligned with tabular figures and no longer wrap; long names clamp to two lines with the full name in a tooltip. Share hides below 900px and the bar hides below 560px. The Workflow Overview and Job Aging count pills stay on one line. Counts and the Ready for Release completed rule from V2.589 are unchanged; presentation only.


## V2.591 - Adjustment Summary rows and Graph Options (12 October 2026)

The Adjustment Summary graph (Overview and Trends) now shows only the data rows of the selected Graph Data under the graph: Qty shows the Qty row, SKU the SKU row, Records the Records row, and Both shows Qty, SKU and Records together while the graph itself still plots Qty and SKU on separate scales. Hidden rows release their grid space so the label column and period columns stay aligned. All controls (Trend Period, Graph Data, Display, Sort and Colors) sit inside one Graph Options button; beside it a live summary such as Monthly · Qty · Total shows the current choice. The popover stays open while options change and closes on Escape, outside click or the button; on small screens it opens inline full width. The same toolbar element is reused, so Sort and Colors injection, saved choices and Download Report behave as before. Other Adjustment graphs (Analysis, Location, Company) are unchanged. No data, filter, calculation or permission change.


## V2.592 - Period picker for the Adjustment Summary (12 October 2026)

Inside Graph Options the Adjustment Summary adds a Periods checklist under Trend Period, like the Charges dashboard: All, Clear and one checkbox per period (JAN to DEC, or Q1 to Q4). Only the checked periods appear in the graph and in the rows below it, so a single month such as January can be shown on its own. Selections are kept per browser session separately for Monthly and Quarterly, the summary beside the button shows the state (for example Monthly (3 of 12) · Qty · Total) and an empty selection shows a hint. With four periods or fewer the graph keeps a readable width. Qty percentage keeps its documented basis (signed period Qty divided by absolute net Qty across the displayed periods) and is recalculated for the displayed periods; SKU and Records percentages keep their filtered bases. The period data, Dashboard filters, Trend Period links and the other Adjustment graphs are unchanged. Download Report previews and Excel include only the displayed periods of this graph.

V2.592 follow-up: the Adjustment Summary keeps the full panel width when only a few periods are shown (for example four quarters or one month); the earlier narrower width was removed. Bars keep their own maximum width.


V2.593: Inventory Worksheet (IW) rows are no longer imported. They are opening-balance loads (Begbal) with no Alliance Reference Code and made up almost all UNMAPPED rows in the Reason of Adjustment graph. The Inventory importer now skips rows whose Type is Inventory Worksheet; they are counted as skipped rows, not as records. Inventory Adjustment (IA) rows are unchanged. Records already stored stay until Adjustment data is cleared and the workbook is imported again. Define ORDESK_IMPORT_INVENTORY_WORKSHEET as true to import them again.


V2.594: Adjustment Report load management. Prepared period summaries are now built automatically. When the dashboard needs a year whose verified summary is missing or stale (for example after an import), it shows a short "being prepared" state and calls adjustment_prepare_worker.php, which prepares ONE year per call through the existing arm_dims_prepare path (single-flight lock, no overlap with an import that is committing, 60 second cooldown, at most 3 attempts per data revision, then the previous live report is used). Live reports (unprepared or search/status filters) are limited to two at a time database-wide and the filtered live summary has a 90 second statement limit; extra users see a "report is busy" state that retries by itself. Stale totals are never shown and no Adjustment record is changed. System Admin sees a small "Load: source, milliseconds" line on the dashboard and the Server-Timing header carries the source. The manual Prepare button in Dashboard Setup remains. Optional cron: php adjustment_prepare_worker.php.


V2.593 follow-up: while the Inventory workbook is being read, the import progress counts every scanned row (skipped Inventory Worksheet rows included). Before this, the counter only counted imported rows and appeared frozen while the skipped rows were read.


V2.594 follow-up: waiting for the prepared summary can never block Audit. Every waiting card carries "Open the report anyway" (prepare=skip), the page falls back to the previous report by itself after 90 seconds, waiting for a committing import is limited to 90 seconds per data change, and defining ORDESK_DISABLE_AUTO_PREPARE as true turns the whole automatic preparation off. The waiting card names the import batch it is waiting for, and System Admin can press "prepare now" to skip the wait.


V2.595: Import progress counts every scanned workbook row in BOTH phases (reading and saving), because the estimate is the workbook row count. Skipped Inventory Worksheet rows previously left the bar frozen at the number of imported rows (for example 7,832 of 942,258) even though the import was running normally. A commit that started before this patch continues from its saved record count instead of restarting the figure at zero. No import behaviour, record count or total is changed by this; only the progress figure.


V2.596: Dashboard filter options show the plain value (Q1, 2026, SW, RING) instead of appending a record percentage (Q1 - 36.58%). Audit reads shares from the dashboard panels, and the percentages made the long Company, Location, Warehouse and Reason lists hard to scan. The collapsed filter summary follows the same labels. The note under the filters no longer explains percentages. Record shares are still computed by the prepared summary; only the label text changed, and no filtering, total or report value is affected.


V2.597: Adjustment dashboard matches the Charges dashboard layout. Every chart panel header now holds only the title, the sub line, the live state chips and one Graph Options button, exactly like the Charges panels: Company Performance, All Transacting Locations, Type of Adjustment, Reason of Adjustment, Inventory Category Breakdown and SW/Ocampos Breakdown join the Adjustment Summary in using details.adjustment-graph-options, and each panel period checklist moved inside its own popover. The breakdown panels (Reason, Type, Inventory Category, Company) keep ONE row that fits the panel: the columns share the available width, the Prefix/Qty/SKU/Records label column stays pinned on the left while scrolling, and when there are too many groups to stay readable the panel scrolls sideways instead of wrapping into a second band under the value rows. The earlier auto-fit rules that produced the wrapped band were removed. The System Admin load line is no longer printed on the page; the same source and timing stay in the Server-Timing response header. No filter, total, record count or Download Report behaviour changes; every data-summary attribute the export and sort scripts read is unchanged.


V2.598: Adjustment Overview uses the same chart design as the Charges Report. Overview now shows only the KPI Cards, the Adjustment Summary and SW/Ocampos; Type of Adjustment, Inventory Category, Reason of Adjustment, Transacting Location Performance and Company Performance were removed from Overview only and are unchanged in Analysis and in Location & Company. The two Overview charts are drawn by a new Adjustment chart engine (helpers/adjustment_overview.php, assets/adjustment_overview.js, assets/adjustment_overview.css) that offers Bar (default), Horizontal Bar, Line, Semi-donut and Table inside one Graph Options popover together with Trend Period, the period checklist, Graph Data (Qty / SKU / Records / Both), Display (Total / % / Total + %), Colors, Sort and Reset graph. The engine takes its metrics from the payload instead of hard-coding them, draws only values the server authorised, and keeps a metric the server marked unavailable blank instead of showing zero. Each panel publishes what is on screen in data-adj-shown, and Download Report reads that, so the exported rows, metrics and order match the screen. Per-panel choices are remembered per browser. No Charges file, filter, total or record count changes.


V2.598 follow-up: the Adjustment chart plot is now drawn 1:1 in real pixels (view box = measured panel width, fixed 320px height) instead of a scaled box, so it no longer grows taller as the panel gets wider. The axis uses the real low and high of the data so a small negative value next to a large positive one stays visible, the left margin is sized from the widest tick label so a number such as 887,195.32 is never cut off, overlapping ticks are dropped, x labels thin out when there are many groups, and the plot redraws (width-only, debounced) when the panel width changes.


V2.601: Overview charts keep the aligned value rows under the plot, as in the Adjustment Summary and Company Performance panels: one row per metric (Qty, SKU, Records; Both shows all three) with one cell under every column, honouring Display (Total, %, Total + %). When two series share a slot the value labels above the bars are removed so they cannot run into the neighbouring bar; the rows carry the values. The label column is at least 64px so the row names always fit.


V2.602: Overview chart polish. The row-name column under the plot is at least 88px so RECORDS is never clipped, the checklist in Graph Options uses real equal-size 15px checkboxes (a global input rule was enlarging some of them) with wider chips so OCAMPOS is not cut off, and the checklist is titled Groups for group charts and Periods for period charts.


V2.603: Adjustment Summary shows the numbers and percentages above the bars. When two series share a column (Graph Data Both), every bar carries its own number and its own percentage in its series colour (blue Qty, purple SKU, red for negative Qty), so the reader always knows which bar is which. Each line is drawn only if it fits under its own bar (full number, then compact such as 85.1K, then none), so neighbouring labels never touch; exact values stay in the tooltip and in the aligned Qty / SKU / Records rows. The Adjustment Summary now opens with Display set to Total + % (other panels keep Total), and the per-panel browser setting key was renewed so the new default applies once. Extra room is reserved above and below the plot for the second text line.

## ORDESK Dashboard Panel Standard (V2.604) - applies to every dashboard patch from now on

Audit and Stock Control read several dashboards. They must look and behave the same, so a user never has to relearn a panel. Every new or changed dashboard chart panel follows this, with no per-patch variations.

1. Header: title, sub line, live state chips, one Graph Options button. Nothing else sits in the header except a count or a View All link.
2. Inside Graph Options, always in this order (omit a row only if it truly does not apply): Chart Type, Trend Period or Period (Monthly / Quarterly), Periods / Months / Quarters checklist (with All), Groups checklist, Graph Data, Display, Colors, Sort, Reset graph.
3. Chart Types: Bar (default), Horizontal Bar, Line, Semi-donut, Table.
4. Graph Data and Display: Qty / SKU / Records / Both and Total / % / Total + % on Adjustment (Amount / Records / Both on Charges). Labels in the chips always reflect the current choice.
5. Bar and Line charts end with aligned value rows (one row per metric, one cell per column, % under the value when Display includes it). With two series, every bar carries its own number and percent in its series colour, and a label is drawn only if it fits.
6. Drawn at real pixel size with a fixed height, a left margin sized to the longest axis label, room under zero for negative values, and a redraw on width change.
7. A blank value stays blank (a dash), never a zero. Exact values are always available in the rows, the tooltip, the Table view and Download Report.
8. Download Report reads exactly what is on screen.
9. Every patch that touches dashboard CSS or JS raises the asset version in the page (?v=), and the patch folder is a complete set.
10. Browser choices are remembered per panel and per account; changing a default renews the storage key once.
11. Period axes name the period and what it covers: a quarter shows its months (Q1 over JAN-MAR), a month shows its year(s). The second line is fitted to the column and never overlaps; the full wording is in the tooltip, the Table view and Download Report.
12. Comparing periods (for example Quarterly) is ONE chart with the periods side by side inside each group, one colour per period, a legend and one aligned value row per period. Many groups default to Horizontal Bar. Never a grid of cards.
13. Every bar shows its value. One or two bars per group: the number (and % for two bars) above the bar. Three or more bars per group: the number written flat on staggered levels above its own bar (below for negative bars) with a thin line to the bar. Never rotated text. Charts draw after a tab switch without a reload.
14. A chart never replaces the type the user chose. Too many groups scroll sideways inside the panel at a readable size, with the row names pinned on the left; Horizontal Bar stays one click away.
15. Bars of the Bar chart type are 3D (front, darker right, lighter top; flat fills only). Default Extruded 3D, with Bar style in Graph Options: Extruded, Deep block, Floor grid, Flat. Same faces on screen and in exports.


V2.604: SW/Ocampos gets Period and a Months / Quarters checklist in Graph Options; the Dashboard Panel Standard below is now the fixed layout for every dashboard.


V2.605: period axes show the covered months (quarters) or the year(s) (months) as a second line under the label.


V2.607: The Analysis and Location & Company chart panels use the Adjustment chart engine and the Dashboard Panel Standard: Company Performance, Type of Adjustment, Reason of Adjustment (Alliance prefixes) and Inventory Category Breakdown. Choosing Quarterly no longer turns every group into its own card: all groups stay in ONE chart and Q1-Q4 are drawn side by side inside each group (one colour per period, a legend, one aligned value row per period), horizontal by default when there are more than eight groups. A new Show periods switch (Side by side / Combined) in Graph Options lets Monthly be compared the same way (up to six periods; more stays combined). Company Summary follows the chart periods and Graph Data through the aov:rows event. Download Report writes one column per period (for example Q1 Qty). The month rows come from the existing prepared summaries (company_periods, analysis_periods), so no total changes.


V2.608: with three or more bars per group (Quarterly side by side) no numbers are drawn above the bars, because the bars are too narrow and the labels piled up; every value is in the aligned rows below (and the tooltip, Table view and Download Report).


V2.609: names on the x axis are no longer cut to ORVIETO TRA... . Long names wrap onto up to four lines inside their own column (9px text when any name needs it, a word wider than the column is broken with a hyphen), neighbouring names never touch, the room under the plot grows with the longest name, and the full name stays in the tooltip. Only text that still does not fit in four lines (very narrow screens) ends with an ellipsis; Horizontal Bar is the better view there.


V2.610: a partial or flattened upload can no longer turn the Adjustment page into HTTP 500. adjustment_report.php loads helpers/adjustment_auto_prepare.php and helpers/adjustment_overview.php only when they exist, the dashboard view loads its own chart helper and shows a short notice in place of a chart if that file is missing, and the automatic-preparation calls are skipped when their helper is missing. cPanel drag and drop of a folder can place files flat in the current directory instead of inside helpers/ and assets/, so patches are now also delivered as a ZIP to be extracted in the site root.


V2.611: (1) Charts are drawn after a tab switch without a reload: the chart engine watches for the dashboard root that adjustment_tabs.js swaps in and draws the new panels, then asks the shared sort script to add its Sort control. (2) Every bar shows its number. Three or more bars per group (Quarterly side by side) write the value vertically above their own bar (below for negative bars), in the series colour, with room reserved above and below the plot so nothing leaves the chart or touches an axis name; with Display = % the number is the percentage. (3) Bar width is now computed so the bars of one group plus their gaps always fit inside the group slot, so groups can no longer overlap.


V2.612: numbers for three or more bars per group (Quarterly side by side) are written flat, not rotated. The numbers of one group sit on staggered levels (one level per series) with a thin line joining each raised number to its own bar, a white halo keeps them readable where they cross a neighbouring bar, long numbers are shortened to fit the group (85.1K) or left to the rows below, and room is reserved above and below the plot. This replaces the vertical text of V2.611.


V2.613: numbers over three or more bars per group no longer collide. They are placed one by one from left to right; each starts beside its own bar and is pushed outward one line at a time until it touches no number already placed (in its group or in a neighbour), a thin line joins a pushed number to its bar, and the room above and below the plot is computed from the final positions. The previous fixed staggering broke when neighbouring bars had different lengths. Checked on the Type of Adjustment numbers from the dashboard: 34 numbers, 0 overlaps, all inside the chart, at 760 to 1180 px, for Qty, Qty + SKU and %.


V2.614: All Transacting Locations, SW/Ocampos Breakdown (Location & Company tab) and Warehouse Summary, Source Summary (Management tab) use the shared chart engine and Graph Options, so every chart panel in Overview, Analysis, Location & Company and Management follows the Dashboard Panel Standard (Chart Type, Period, Months/Quarters, Show periods, Groups, Graph Data, Display, Colors, Sort, Reset graph, aligned value rows). The collector now supplies those groups by month (breakdown_periods; the months add up exactly to each panel total), long lists such as every location scroll inside the panel, and Quarterly draws Q1-Q4 side by side. Only Trends (a table, not a chart) and the KPI cards keep their own layout.


V2.615: when there are too many groups for a Bar or Line chart to stay readable (under about 40px per group, for example every transacting location), the panel shows the same data as the scrolling Horizontal Bar list, says so in a short note and in the chips (Horizontal Bar (many groups)), and the user chooses fewer groups in the Groups checklist to get the bars back. Before, 60 locations produced an unreadable smear of one-letter-per-line numbers and crowded names.


V2.616: a Bar or Line chart keeps the type the user chose. With many groups (for example 79 transacting locations) every group keeps a minimum slot (52px, or 13px per bar plus 10px when several bars share a group), the chart is drawn at the width it needs and scrolls sideways inside its panel, the value rows under it are as wide and scroll with it, and the Qty / SKU / Records names stay pinned on the left. The automatic switch to the Horizontal Bar list of V2.615 is removed; a quiet hint says to scroll or pick Horizontal Bar. Charts that fit the panel are drawn exactly as before.


V2.617: bars of the Bar chart type are 3D in the Adjustment Report and the Charges Report. A new Bar style choice in Graph Options (Extruded 3D by default, Deep block 3D, Floor grid 3D, Flat) is shown while Chart Type is Bar. A bar is a front face, a darker right face and a lighter top face in flat fills (no gradients); the depth is never more than half the bar width, the room for it is added above and to the right of the plot so numbers, names and the value rows keep their positions, and the collision-free number placement counts the depth. Adjustment: assets/adjustment_overview.js (bar3d). Charges: assets/charges_overview.js draws the faces after every fit from the final rect geometry (decorateBars3d), so they match after resizes. Download Report pictures are built from the live panels, so they show the same 3D; the audit report plots use the same faces. Horizontal Bar lists and the mini bars of Company KPI Cards stay flat. Flat reproduces the previous geometry exactly (checked).


V2.618: Semi-donut charts are 3D in the Adjustment Report and the Charges Report. A separate Donut style choice in Graph Options (Tilted 3D by default, Face-on 3D, Deep block + floor 3D, Flat) appears only while Chart Type is Semi-donut; Bar style appears only for Bar. The ring is tilted, extruded with darker flat-colour copies, lit by a thin light edge and, for Deep, set on a floor shadow. Percentages, dash lengths, centre labels and legends are unchanged; Flat reproduces the previous drawing. The choice is remembered per panel, Reset graph restores Tilted 3D, and Download Report shows the same 3D from the live SVG.


V2.620: Dorm dashboard panels follow the Dashboard Panel Standard unchanged (Graph Options order, Bar/Horizontal/Line/Semi-donut/Table, 3D Bar and Donut styles). Metrics use the engine slots: occupancy panels Renters / Beds / Vacant, collection panels Collected / Expected, Move-ins one metric. Dorm KPI cards use the shared ordesk-kpi-card structure.


V2.619: every Charges Report chart panel has a Peso sign (₱) ON/OFF choice in Graph Options. OFF removes only the ₱ glyph from that panel (axis, bar/line labels, value rows, tooltips, table view, semi-donut centre label) and from its Download Report picture; digits, K/M/B, decimals, minus signs and % are unchanged. Default ON reproduces the previous output exactly (checked). The choice is remembered per panel and Reset graph restores ON. The top KPI cards and the Audit Matrix Summary are not panels and keep the sign.


V2.620: the Overview KPI strip and the Company KPI Cards page also have a Peso sign (₱) ON/OFF switch. One browser preference (ordesk.kpiPeso.v1) is shared by both, so the choice made in one place applies in the other and is remembered. OFF hides only the glyph (cards, compact figures, detail panel, comparisons); amounts, records and percentages are unchanged. Company KPI Card pictures in Download Report follow the same preference. Default ON is unchanged. The chart panels keep their own per-panel Peso sign switch (V2.619).


V2.621: Download Report for the Charges Report is a slide deck. Every panel is its own full 16:9 slide (1920x1080 stage rendered at 1.5x, JPEG q92 inside PowerPoint/PDF/JPEG so a deck stays a sensible size); the slide has no header, filter line, footer or page number - the panel title and chart fill it. Filters, generated-by and time go to the PowerPoint notes. PowerPoint is the preselected format for Charges, with PDF, JPEG and Excel still available; long Branch / Area / Summary lists continue on the next slide (up to three columns per slide). Other Charges tabs export their selected sections one per slide when PowerPoint or JPEG is chosen. The server accepts jpg and allows pptx for any Charges workspace.


V2.622: report slides are checked for layout before capture. The KPI slide is a 3 x 2 grid of large cards (amounts no longer run into the next column). Every slide is measured at natural size; if any text overlaps or is cut by its column, the layout is widened until clean, and sparse slides are enlarged to fill the stage. A slide that is still too dense is split in two instead of shrinking the text. Company KPI Cards show 8 per slide; slide tables, bars and gauges have their own large typography. Verified in a real browser layout engine with 12 data variants (1-2 years, long names, 79 groups, negatives, peso OFF, both metrics, horizontal and table types): 0 overlaps, 0 clipped values.


V2.623: bar value labels in Download Report charts are drawn after all bars (never hidden behind a bar), with a white halo; total and share stack above the bar (below a negative bar), and neighbouring labels that would touch are staggered. Checked in a real browser with 12 months, two metrics, Total + % and negative values.


V2.624: Adjustment Report colours work in Quarterly/Monthly side-by-side charts: Graph Options > Colors shows one picker per displayed period (Q1..Q4 or the ticked months) instead of the four metric pickers, which stay for combined charts. Colours apply live while dragging, are remembered per panel (Monthly and Quarterly keep their own sets), Reset colors clears both, and Download Report receives them. The Adjustment Trends tab now draws its summary with the same universal chart engine as Overview (Chart Type, 3D Bar/Donut style, Colors, Sort, Reset); the old period-card summary was removed from the page.


V2.625: Charges group panels have both a standing Bar and a lying Horizontal Bar (plus Line and Table). Branch / Section and Area panels open as standing Bar. In a Monthly/Quarterly comparison with more than six periods each branch is ONE bar (total of the ticked periods); with six or fewer periods the branch becomes a small group of bars. Many branches scroll sideways inside the panel (56px per slot) with the axis numbers kept at the axis, and names under every bar. New Graph Options: Show (Panel default / Top 10 / Top 20 / All) and, for Horizontal Bar, Total per branch / Every period. Value Labels ON/OFF now also controls the amounts above bars; zero bars carry no label in ranking plots. The option labels no longer ignore the hidden attribute (Bar style / Donut style showed on other chart types).


V2.626: Branch / Section Performance and Area / H.O show ALL branches in the panel by default: the ranking wraps into rows of 10 standing bars (fewer per row when each branch has several period bars) on one shared scale, with a row caption (#1-10, #11-20 ...), amounts on top, no sideways scrolling. With many branches the bars are always the total of the ticked periods; with 12 or fewer branches and 6 or fewer periods each branch is a group of period bars. Show: All / Top 10 / Top 20 / Top 50. The Trends panel no longer cuts at Top 10. The Period values table is drawn once and still lists every period.


V2.627: (1) Value Labels OFF hides only the AMOUNT written on top of bars and points; the numbers on the side axis stay, and the percent (Display % or Total + %) still shows on the bars. The export follows the same rule. (2) The Table chart type of group panels in a Monthly/Quarterly comparison is a pivot: Group | Q1 | Q2 | Q3 | Q4 (or JAN-DEC) | Total | Share, with rank, sticky header, sticky Group column and Total row; two years give a column group per year; the Show choice (All / Top N) also applies to the table; Amount and Records stay separate tables; the Period values table uses the same pivot.


V2.628: Charges bar and line charts have a Side axis choice (Amount | %) under Display. Display and Value Labels only change what is written on the bars, points and tables; the side axis and the bar heights follow Side axis. Default Amount: with Display % and Value Labels OFF the bars show the percent while the numbers on the side stay in amounts (or records). Side axis % draws the bars by share and shows % on the side. Saved per panel, Reset graph restores Amount, and Download Report follows the same choices.


V2.629: (1) Every dashboard panel (Charges and Adjustment) has a Year row in Graph Options: chips for every year with data, the current selection pre-selected, Apply reloads the dashboard with the chosen year(s) (two or more years compare) and keeps every other filter, the tab and the panel position. It is a page-wide filter, written by assets/dashboard_year_switch.js from data-year-switch on the dashboard root. (2) Tables highlight the highest value: in each row the highest of the comparable columns (period or year columns of one metric), or the highest of each column when every column is a different metric (Adjustment Qty | SKU | Records); zeros and rows where every value is equal are never highlighted. Highlight highest ON/OFF in Graph Options (default ON, saved per panel, Reset graph restores ON). Download Report tables follow the same rule.


V2.630: Branch / Section style tables (pivot) in a Monthly/Quarterly comparison: the Sort setting now works (the sort value is the first year total of the ticked periods, and Default order means Highest to Lowest in these group panels); click a column header to sort by it (descending, ascending, clear) with an arrow; a funnel in every column header filters by Only with activity, Above amount, or Top 10/20 of that column, with a counter (x of N shown) and Clear filters and sort; two years are separated by a spacer column with a blue (first year) and grey (second year) header tint; with Total + % the percent sits under the amount in a smaller line. Sort and filters are saved per panel and Reset graph clears them.


V2.631: (1) Category Breakdown draws one card per category: a single 3D gauge (first-year share, amount in the middle, records under it) and, below it, one row per year with its quarters or months as small bars and amounts in the year colour (the highest period highlighted); the separate gauge per year is gone. (2) Year colours are universal: 2026 blue, 2025 orange, then teal, purple, brown, pink (editable in Colors; saved choices are kept), also in Download Report. (3) SW / Ocampos Breakdown (Bar, comparison) puts the groups side by side with a divider and the group name under each cluster, the periods inside each group and the older year first inside each period, coloured by year; many bars hide the amount labels (axis and tooltips stay); Colors shows year pickers for Bar and group pickers for Line.


V2.632: SW / Ocampos Breakdown (Bar) with ONE year selected colours the bars by group (SW and OCAMPOS each have their own colour, changeable in Graph Options > Colors); with two or more years the bars are coloured by year and the groups are named under their cluster.


V2.633: Category Breakdown has one colour picker per year in Graph Options > Colors (next to its category pickers); the gauge rows, the legend chips and the mini bars follow it, it is saved per panel and Reset colors restores the defaults.


V2.634: with the peso sign OFF, Charges amounts on bars, points, category cards, gauge centres and the side axis are written in full (239,035) instead of compact (239K); with it ON they stay compact. Download Report follows the same rule.


V2.621: the Dorm Overview opens with a "per Floor" table under the KPI cards: Floor, Occupied, Vacant, Total Beds and a Grand Total row. A Show Lower / Upper switch (off by default, remembered per browser) adds Lower and Upper Occupied / Vacant columns. The table is a normal dashboard panel, so Download Report includes it (all columns).


V2.622: Dorm page polish to match the Audit dashboards. dorm.css now carries the Graph Options popover rules that the Audit pages keep inline (so Dorm panels show the same "chips + Graph Options" button and popover), the hero uses hero-copy, workspace tabs have icons like Audit, and the Overview order is: KPI cards, per Floor table, Room | Floor, Collections by Month (full width), Gender | Upper and Lower Beds. Table panels (per Floor, Renter Head Count) carry kpi-panel so the shared Sort control is not added to them.


V2.623: Dorm import replaces the year instead of merging: beds, per-bed payments and collection months that are not in the new file are removed on Commit (the preview shows how many), and Undo restores the previous state. A "Delete imported data" box on the Import page deletes one year after the user types the year; it is saved as an undoable "DELETE <year> data" entry in the import history.


V2.624: the Dorm dashboard has a Report tab that mirrors the Excel BRINDISI REPORT sheet: Renter Head Count by Room (room x floor), Renter Head Count by Floor (floor x room) and the Collection Report by quarter (collected amount and share, quarters without a collection left blank). The tables use the report-table look (accent header, tabular numbers, highlighted Grand Total row), are included in Download Report, and print without the sidebar and tabs.


V2.625: the Dorm Report tab opens with two universal chart panels above its tables: Head Count by Room (one bar per floor) and Collection by Quarter. They are normal dorm_panel charts, so they carry the standard Graph Options (Chart Type, Bar / Donut style, Groups, Graph Data, Display, Colors, Sort, Reset graph) and are part of Download Report like every other dashboard panel.


V2.635: Year row shows an order number on each chosen year, a Swap button and a Shown as 2025 -> 2026 note.


V2.626: "dashboard design overall" is one universal standard for every dashboard and report tab. The Dorm Report tab no longer hand-builds the Collection Report as a static table: it is a universal chart panel (Bar default, Table type available, Display % gives the share of each quarter). Head Count by Room is a universal panel too; the room-by-floor and floor-by-room pivot tables stay below as detail tables.


V2.637: .aov-year-block (year title, tint, thick divider between years), Year layout control, Year colors pickers.


V2.638: Year view control (Compare / Separate); compare series colour = year colour.


V2.640: .opt-sec fold-away sections in Graph Options.


V2.643: Audit Calendar uses the Dorm / Charges page grammar (hero, workspace tabs, filter shell, KPI strip, shared chart panels with Graph Options, schedule table with status pills).


V2.644: Audit Calendar Calendar tab. Month cells are rounded cards on a 7-column grid with up to 3 event chips and +N more; a chip has a 4px status bar, the branch, up to 3 auditor avatars and ! for Late; type is shown by shape (plain Regular, striped T.O / Special, outlined Closed branch). Status colours: Planned #4c80df, Today #1767d5, Reporting #8054cc, Late #c65054, Closed #2f8f6b, Not yet scheduled #9aa8bf. Drawers are 420px (details) and 500px (add / edit), closed with Esc or the scrim. Phones open in Agenda. New rules use the shared Segoe UI Variable stack with letter-spacing 0.

## V2.702 - Audit Calendar staff labels (23 October 2026)
Month, Week, Agenda and opened-day event lists lead with the saved assigned staff names (physical then reporting, deduplicated), or Unassigned when absent. Month names wrap rather than ellipsize; status/type styles, multi-day indicators and +N more remain. Hover retains names and branch context; clicking opens explicit Branch name, Branch code, Assigned staff, Physical count and Reporting fields. Missing full branch names read Not available rather than an invented expansion. Year keeps the existing density grid and opens the same staff-first day list.

## V2.668 - Measured report inner budgets (16 October 2026)
Download Report cards retain the shared 1920x1080 stage, 40px margins and 1840x1000 border-box frame. Gauge grids allocate height from the actual remaining inner space after headings, legends, trailing captions, margins, borders and padding; do not use a fixed minimum or guessed subtraction. Fit each gauge drawing to its row budget with its aspect ratio intact. Minimum text floors and overflow/overlap validation stay active.
Category year/period bands are continued across slides at a readable column count, including full amounts when Peso is OFF. Dense dashboard CSS must not hide report values. Multiple-year gauge cards use fewer groups per slide; stacked Adjustment year blocks continue separately, while side-by-side year blocks retain their side-by-side shape. Company KPI cards use two per page when multiple years, mini trends or long names need more height; compact single-year cards without trends can use four. Preserve complete names.
Table sort buttons become static heading labels before controls are removed. Table row stretching adds only measured spare space to natural row heights. Download remains disabled if any slide fails layout review; after a failure, inspect the remaining slides and report all failures together instead of stopping at the first.
This is a presentation correction. Source/syntax review is complete; actual visual output is not certified by those checks.


## V2.697 - Installation Feedback UI (22 October 2026)
Reuse Barcode Request detail card, existing blue typography, badge palette, controls/buttons and spacing. Place Installation Feedback after receipt/pouch context and before Request History; leave Branch Attachment separate. A four-value responsive summary separates sent/reported/verified/pending quantities; delivery and installation badges remain distinct in the list. Branch form: cumulative Installed Quantity, multiple Installation Photos, Remarks, Submit/Update Feedback. Review form: Approve Feedback or Request Update with required reason; photo thumbnails open full images and revision history retains previous evidence/reasons.
Explicit image policy: JPG/JPEG/PNG/WEBP, up to 5 files, at most 2 MiB each and 8 MiB combined, automatically reduced by PHP upload_max_filesize, post_max_size (64 KiB multipart reserve) and max_file_uploads. Display effective limits. AJAX validation keeps fields/selected files; no-JS fallback retains scalar fields and asks for photo reselection. Prevent automatic refresh while a feedback form is dirty/saving. Independent Delivery Status and Installation Feedback filters preserve context; automatic ~300 ms literal server search supports one-character queries, IME, clear, stale-response cancellation, full authorized search before pagination and accessible results.
Use two-column/stacked mobile controls, wrapping actions, readable values/full descriptions and expandable history; do not add a new theme or hide data to fit. Runtime desktop/mobile/keyboard/photo-preview appearance remains unverified because local application/browser testing is prohibited for this patch.

V2.698: keep the normal Pouch Delivery receiver name/ID interaction and accurate delivery result. Setup/retry UI belongs in Barcode Request Installation Feedback only. Eligible missing tasks retain Awaiting Feedback and a standard Retry Feedback button; unavailable setup and receipt-review states are concise, separate from delivery and genuine legacy exemptions. Reuse existing delegated forms/dirty-state handling, wrapping actions and responsive feedback CSS. Original attachments, quantity/review forms, V2.696 search, tabs/filters and automatic page state are preserved. No changed assets or cache version bump is needed; existing V2.697 assets are reused. Runtime/visual checks are not run.

## V2.699 - Concise unavailable states (22 October 2026)
Preserve established cards/badges/forms, responsive feedback CSS, original Branch Attachment, V2.696 reference search, tabs/branch/filter context and dirty-form refresh protection. Use Feedback Unavailable / Receipt Review Required for uncertain states, unavailable result totals instead of fabricated zero, and a concise permanent-deletion retention notice. Partial setup preserves readable quantities, submissions, photos and reviews separately; disable feedback actions with a concise visible reason. Notification totals/badges use Unavailable/! while feedback reads are unknown and retain this state through automatic updates. Only changed JS asset is assets/ordesk-live-notifications.js, loaded by sidebar.php with ?v=2.699; Barcode assets stay ?v=2.697 and reference search stays ?v=2.696. Runtime/responsive/photo appearance is unrun; no visual acceptance is claimed.


## V2.700 - Installation photo selection and setup message (22 October 2026)
Keep the existing Barcode Request Installation Feedback panel and separate Branch Attachment. Label the quantity Cumulative Installed Quantity; retain the sent/reported/verified/pending summary. Reuse existing photo gallery styling for selected-image previews, full-image links, filenames and sizes, with wrapping captions and stacked mobile fields. Explain that images show the barcodes attached to relevant items and that Remarks identifies the item/batch. Display JPG/JPEG/PNG/WEBP and actual count/per-file/combined limits in MiB. Show a single actionable administrator setup notice when setup is incomplete; expose Open Feedback only for a valid recoverable received request after schema/activation readiness. Existing history stays visible when partially readable, without duplicated unavailable paragraphs. No surrounding redesign; runtime browser/responsive/upload verification remains owner-run.


## V2.704 - My Audit Schedule mobile flow (23 October 2026)
My Audit Schedule uses Today/Upcoming/Previous assignment cards and a separate detail screen with Back to assignments. At smartphone widths the existing navigation is opened through a Menu button, scoped to this view. Full staff names wrap, controls have 46px touch targets, details show individual timelines and explicit report progress. Scheduled -> On the Way -> Arrived at Branch -> Counting in Progress -> Count Completed; only the next step is offered to assigned staff. Corrections use an authorized coordinator form and a required reason. Saving disables controls, success requires backend acknowledgment, and an interrupted response preserves the exact request key for retry. No offline synchronization. Missing identity links show an empty state and coordinator account-mapping attention. The existing notification bell is unchanged; schedule bell notifications remain ON HOLD.
