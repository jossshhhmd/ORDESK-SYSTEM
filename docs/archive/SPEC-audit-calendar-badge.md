# Spec: Audit Calendar sidebar badge placement

Status: BUILT V2.854 (12 Nov 2026), local only. ZIP sa Desktop; hindi pa live.

## Objective
Ang badge sa sidebar ay dapat lumabas lang sa item na talagang bubuksan ng notification, at dapat nawawala kapag nakita na ng user ang laman. Sa screenshot (Glaiza Francisco, TC, acted-as by System Admin), "2" ang lumabas sa parent "Audit Calendar" AT sa "My Audit Schedule", pero ang My Audit Schedule ay walang laman ("No assignments or daily activities this month").

## Findings (verified sa code, hindi pa sa DB)
1. **Duplicate sa dalawang lugar by design.** `assets/ordesk-live-notifications.js:413` naglalagay ng badge sa parent summary, at `:416` sa lahat ng `[data-live-badge='AUDIT_CALENDAR']` (sidebar child + page tab, `sidebar.php:2549`, `audit_calendar.php:368`). Parent at child pareho ang bilang.
2. **Maling destination ng TC notification.** `helpers/live_notifications.php:906-909`: ang TC ay nakakakuha ng "Daily report submitted" para sa LAHAT ng employee (14 days), pero ang link ay `audit_calendar.php?view=mine`, na sariling schedule lang ang ipinapakita. Kaya "2" ang badge pero blangko ang My Audit Schedule. Ito ang pinaka-malamang na sanhi sa screenshot.
3. **Hindi nawawala sa pagbukas ng page.** `live_notifications.php:989-993`: ang badge ay bilang ng UNREAD na may URL na `audit_calendar.php`; ang `mark_read` ay tinatawag lang kapag kinlick ang item sa bell panel (`ordesk-live-notifications.js:651`). Ang pagbukas ng My Audit Schedule mismo ay hindi nagma-mark ng read.
4. **Kasama ang non-actionable.** Line 992 ay nagbibilang ng lahat ng unread (HO_SCHEDULE, DAILY_REPORT, DAILY_REPORT_REOPENED), hindi lang actionable, kaya ibang rule ito sa ibang module badge.
5. **Posibleng pangalawang sanhi.** Ang HO/On-site assignment notices ay `activity_date >= CURDATE()` (kahit anong buwan) kaya pwedeng schedule sa Dec+ habang Nov lang ang kita sa calendar. Kailangang i-check sa DB.

## Proposed behavior (kailangan ng desisyon mo, tingnan Open Questions)
- Isang badge lang sa tamang child item; ang parent "Audit Calendar" ay badge lang kapag collapsed (o wala).
- Own-schedule notices (HO schedule, On-site assignment, reopened report) -> child "My Audit Schedule", at nawawala kapag binuksan ang page.
- TC "report submitted" notices -> lumilipat sa child kung saan nire-review ng TC ang reports (Records o Schedule Monitoring), hindi sa My Audit Schedule.
- Ang count at ang laman ng destination page ay dapat laging tugma (walang badge na blangko ang bubuksan).

## Tech Stack
PHP (XAMPP, mysqli), vanilla JS. Walang bagong dependency.

## Commands
- `php -l sidebar.php helpers/live_notifications.php audit_calendar.php` (isang command, lahat ng binagong PHP)
- `php tasks/general-audit-calendar/instructions.test.php` kung ang task check ay umaabot dito (isang run lang)
- Walang browser/screenshot run maliban kung hihingin mo.

## Project Structure (apektado lang)
- `helpers/live_notifications.php` (~892-915 paggawa ng items, ~983-994 bilang)
- `assets/ordesk-live-notifications.js` (~410-416 paglalagay ng badge, ~651 markRead)
- `sidebar.php` (~2544-2556 TC menu, parent summary)
- `audit_calendar.php` (~368 page tab badge, at kung saan mamarkahang read)

## Code Style
Sundin ang kasalukuyan: PHP helper `ordesk_live_add(...)` para sa item, `data-live-badge` attribute para sa badge targets. Patch comment na `/* V2.xxx: ... */`. English lang ang UI text.

## Testing Strategy
Isang script check (task folder), 3 scenario lang: (a) TC na may submitted report ng iba -> badge sa tamang item at may laman ang destination, (b) auditor na may bagong HO schedule -> badge sa My Audit Schedule, nawawala pagkabukas, (c) walang unread -> walang badge kahit saan. Check script ay mag-drop ng sarili nitong fixture DB.

## Boundaries
- Always: php -l sa binago; English UI; isang badge per notification; fix ang buong class (lahat ng audit_calendar notice kinds), hindi isang record.
- Ask first: pagbabago ng schema/table ng notification read state; pagbabago ng notification text; pagtanggal ng badge sa parent sa lahat ng module (global behavior).
- Never: mag-commit/deploy; baguhin ang ibang module badge; i-weaken ang checks; mag-mark read ng notification na hindi pa nakikita ng user.

## Success Criteria
- Walang badge na ang destination ay blangko para sa parehong user.
- Sa screenshot case (TC Glaiza), ang "2" ay wala sa My Audit Schedule at nasa review item o nawala na.
- Pagbukas ng destination page ay nag-clear ng badge ng mga notice na ipinakita roon.
- Parent at child ay hindi nagpapakita ng parehong bilang sa parehong oras.

## Decisions (John, 2026-11-12)
1. Parent badge = pahiwatig lang na may notif sa loob. Kapag binuksan (expanded) ang parent, ang badge ay nasa child na pinanggalingan ng notif, at wala na sa parent. Kapag collapsed, nasa parent.
2. TC "report submitted" notice -> **Schedule Monitoring** (`audit_calendar.php?workspace=schedule`), kung saan makikita ng TC kung sino ang may report. Hindi na sa My Audit Schedule. Ang `workspace=schedule` ay nakumpirmang umiiral (`audit_calendar.php:546`).
3. Auto-clear kapag binuksan ang destination page (My Audit Schedule para sa own notices, Schedule Monitoring para sa TC report notices).
4. Delegated sa akin: gagawa ako ng read-only na DB check ng 2 notice ni Glaiza bago ang build, para makumpirma kung #2 o #5 ang sanhi.

## Open Questions
- Wala na. Hinihintay ang approve mo para sa plan.
