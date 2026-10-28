# ORDESK (monitoring_system)
Bago kahit ano: basahin LANG `C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md`, tapos ang isang note na tugma sa task. Huwag basahin nang buo ang RULES/ARCHITECTURE/DESIGN/PRD/SCHEMA.md o i-scan ang repo; gamitin ang grep + partial read. Huwag buksan: .git, _codex_backups, uploads, private_storage, storage, deployment_exports, assets/vendor.
Pagkatapos ng patch AT kapag may napagkasunduang topic/desisyon sa chat: kusang i-update ang vault (module changelog, NEXT.md, patch-history) nang hindi hinihintay ang paalala; tingnan ang rules/standing-rules.md #16.
Skills: kusang gamitin ang tama ayon sa rules/skills-routing.md; buod at playbook (UI/UX, debugging, security, verify) sa rules/skills-catalog.md (isa lang bawat task; ORDESK rules ang nananaig sa skill).
Kapag sinabi ni John na kapareho ng isang module (hal. Charges), sundin ito AS IS at mag-decide nang mag-isa; huwag magtanong ng mga detalye. Magtanong lang kung may panganib sa permission, data o schema.

Kapag sinabi ni John na "dashboard" o may report slide/chart, kusang ilapat ang rules/report-design-checklist.md, rules/dashboard-standard-universal.md, rules/report-slide-autofit-universal.md at rules/dashboard-color-persistence-universal.md (hindi na kailangang sabihin). Basahin ang NEXT.md sa simula ng bawat session.

Ang bawat SQL file ng patch ay dapat may malinaw na paalala na piliin muna ang database, additive lang, at may hakbang ng pag-verify sa README.

Visual verification is optional for delivery (John, 28 October 2026); disclose unverified visuals and fix known defects. See rules/no-overflow-and-double-check.md.

Delivery ng patch: HUWAG nang cumulative. Bawat patch ay bagong folder at zip sa Desktop na ang laman ay ang mga file lang na binago sa patch na iyon (buo ang file kung binago ulit ang galing sa naunang patch; huwag isama ang ibang file ng naunang patch). Sa README: "Kailangan muna ang: V2.xxx" kung may dependency. Huwag magtanong kung na-deploy na ang nauna; sundin ang "Huling na-deploy" sa NEXT.md. Huwag burahin ang lumang delivery folders.

## Disenyo at Download Report (pinal, 19 Okt 2026)
- Bawat table chart type ay may Total (sum ng lahat ng period) tulad ng Charges Report; sa Download Report ay pareho.
- Bawat dashboard/report = kopya ng Charges Report dashboard: header + Download Report, collapsible filters, KPI cards, malaking trend card, compact cards, Graph Options. WALANG bagong chart type.
- Download Report = eksaktong kamukha ng dashboard ng Audit user (chart type, kulay, order, label, highlight).
- Fixed 16:9 frame; parehong margin/title/footer sa lahat ng slide at format; puno ang page, walang malaking blangko; may minimum na font.
- Isang dashboard card = isang slide (Category Breakdown 1 page 2x2; 12 buwan; Charges Trend Amount+Records magkatabi). Hatiin lang kung hindi kasya, pantay ang hati.
- Walang putol na axis label o nag-o-overlap na value label; iisang layout code para sa preview at lahat ng format.
- Bawat patch: planuhin muna (lalo na UI/UX); live-ready package (forward-slash zip, "Kailangan muna", README sa Filipino, ?v= bump, sentinel); hanggang 3 scenario lang sa test.
- Itinatagong menu = server guard din (URL/POST/AJAX) sa EFFECTIVE role, kasama ang "System Admin acting as ...".
- Ang pangalan sa user ay "Charges Report"; huwag galawin ang internal na URL/keys/DB values.
- Kapag may salungat sa ibang rule o note, ang master note ang nananaig.
Detalye: C:\Users\John Joshua\Desktop\ORDESK-Vault\rules\design-and-report-standard.md

Huling patch: V2.724 (2026-10-27; Audit Directory kulay bawat series + Status 3D; local, live pending; kailangan muna V2.723, na-deploy na ni John). Delivery: files lang, walang installer.

## Fix sweep (mandatory)
When John points at one issue (UI, UX or backend), do not fix only that. Fix it, then grep the same pattern across the project:
- UI: same kind of button/component/layout, inconsistent spacing/size/colour/radius, overflow and responsive breakage, missing states (hover, focus, disabled, loading, empty, error), buttons with no handler, inconsistent labels or wording.
- Backend: the same bug in other pages/handlers, missing validation, missing CSRF or permission/role check, unescaped output, non-prepared queries, missing error handling, UI vs POST/AJAX/API mismatches.

Fix small, clearly same-class items in the same patch. List, do not touch: schema changes, auth/permission rules, payments, deletes, anything large. No redesign, no unrelated features. Final report: Fixed (file:line) / Found and also fixed / Found but left alone (why) / Not verified. "Sweep" alone means apply this checklist to the whole project (plan first if large).

## Agent pipeline (automatic, mandatory)
Every prompt that asks to build, fix, change or patch something goes through this pipeline. John does not have to ask for it. The main session is the orchestrator (subagents cannot call other subagents).

1. **Plan**: call `planner` first. It returns the goal, the frontend/backend split, exact files, order, the sweep list, risks and up to 3 test scenarios.
   Follow rules/two-powershell-workflow.md: in PowerShell A (/plan) stop after the plan and do not edit. In PowerShell B (patch) continue automatically unless the plan touches permission, data or schema.
2. **Build**: call `backend-engineer` and `ux-designer` (both 10 years experience) with their part of the plan. Backend first when the UI depends on a new endpoint/contract; in parallel only when their file sets do not overlap (both edit the repo).
3. **Test + critique**: call `patch-tester`. It runs the checks, tries the scenarios, critiques against the plan, the project rules, security and the sweep, and returns PASS / FAIL / PASS WITH NOTES.
4. **Fix loop**: on FAIL or MISSED SWEEP, send it back to the right engineer, then test again. Maximum 2 rounds; after that report honestly what still fails.
5. **Finish**: build the patch package per rules/patch-delivery.md (changed files only, README, sentinel) and update the ORDESK-Vault per standing rule #16. John uploads to live; never deploy. The final report follows the Fix sweep format.

Skip the pipeline for pure questions, docs-only work, and one-line fixes. Existing project rules above take priority over this section.


## Dashboard period picker - John, 27 October 2026 (V2.718-period-picker-20261027)
Kapag sinabi ni John na "dashboard", default requirement ang Monthly / Quarterly / Yearly at Charges-style checkbox period picker (All/Clear), default Monthly/All. I-mirror ang piniling periods at settings sa Download Report. Ilapat sa authorized dashboard work; hindi ito utos para baguhin lahat ng lumang modules sa isang patch. ORDESK source: rules/dashboard-standard-universal.md.

## Bar design - John, 27 Oct 2026 (V2.721, pinalitan ang V2.720 flat-only)
Iisang bar design = Charges bar: 3D extruded default + Bar style option (Extruded/Deep/Floor/Flat), value label sa itaas (series color + white halo) mula sa shared label engine; walang inside-label. Axis label ayon sa period (Quarterly Q1-Q4, Monthly January...). Dashboard = "2026 Charges Summary" AS IS. Kusang i-apply at i-sweep. Palaging i-update ang vault kapag may napag-usapan. Vault: rules/dashboard-standard-universal.md.

English-only UI (John, 2026-10-28): lahat ng UI text sa patch/module ay English; tingnan rules/english-only-ui.md sa vault.
