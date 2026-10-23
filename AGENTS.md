# ORDESK: patakaran para sa Codex (basahin muna, maikli lang)

Wika: Taglish, maikli. Planuhin muna bago mag-patch (lalo na UI/UX). Huwag mag-rush.

## Tipid sa token
- Simulan sa C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md. Kapag may rules/ na kaugnay, basahin iyon sa halip na hulaan.
- Huwag basahin ang buong repo. Buksan LANG ang kailangang file; gamitin ang rg para maghanap.
- Huwag basahin nang buo ang ARCHITECTURE.md, DESIGN.md, PRD.md, RULES.md, SCHEMA.md (100KB+). Hanapin ang kaugnay na seksyon lang.
- Huwag basahin ang _codex_backups/, deployment_exports/, assets/vendor/.
- Walang malaking test matrix: maximum 3 scenario, isang beses lang, maliban kung hiniling.
- Resulta at listahan ng nabago lang ang ibigay, hindi mahabang paliwanag.
- Obsidian vault: C:\Users\John Joshua\Desktop\ORDESK-Vault. Basahin ang kaugnay na note LANG kung kailangan; pagkatapos ng patch, idagdag ang maikling tala ng nabago kung abot ang vault.

## Bawat patch (live-ready, laging)
1. Backup ng bawat file na babaguhin sa _codex_backups/<patch>_<petsa>/.
2. php -l sa PHP at node --check sa JS na nabago.
3. Package: PATCH_V2_xxx sa Desktop, folder at .zip na may FORWARD-SLASH paths (Python zipfile o tar/7z, HINDI Compress-Archive).
4. Latest fix lang, PERO kumpleto para sa live: isama ang lahat ng file na kailangan kahit wala pa sa live ang naunang patch; ilista kung alin.
5. README sa Filipino: bawat file at saan ilalagay (assets/ o root), "Kailangan muna: V2.xxx", kung may SQL (kung wala, sabihin), at ?v= bump sa file na tumatawag ng nabagong asset.
6. Maglagay ng sentinel na HTML comment (hal. <!-- patch-v2.xxx -->) para ma-verify sa View Page Source.
7. "Paano i-verify sa live": View Page Source (?v= at sentinel), Last Modified ng file, hard refresh.
8. Sa dulo, 10 linya lang: ano ang naayos, ano ang HINDI na-test, at ang eksaktong laman ng zip.

## Disenyo at Download Report (pinal, 19 Okt 2026)
- Bawat table chart type ay may Total (sum ng lahat ng period) tulad ng Charges Report; sa Download Report ay pareho.
- Bawat dashboard/report ay kinokopya ang Charges Report dashboard: header + Download Report, collapsible filters, KPI cards, malaking trend card, compact cards, chart types, Graph Options. Walang bagong chart type.
- Download Report: eksaktong kamukha ng nakikita ng Audit user sa dashboard (chart type, kulay, order, label, highlight).
- Fixed 16:9 frame; parehong margin/title/footer sa lahat ng slide at format; puno ang page, walang malaking blangko; may minimum na font.
- Isang card = isang slide (Category Breakdown 1 page 2x2; 12 buwan; Charges Trend Amount+Records magkatabi). Hatiin lang kung hindi kasya, pantay ang hati.
- Walang putol o nag-o-overlap na label; iisang layout code para sa preview at lahat ng format.
- Bawat patch: planuhin muna, live-ready package (tingnan ang "Bawat patch"), hanggang 3 scenario lang sa test.
- Itinatagong menu: server guard sa EFFECTIVE role (tingnan ang "Seguridad").
- Ang pangalang nakikita ng user ay "Charges Report" (hindi "Charges Monitoring"). Huwag galawin ang internal na pangalan (URL, permission key, database).
- Kapag may salungat, ang master note ang nananaig.
Detalye: C:\Users\John Joshua\Desktop\ORDESK-Vault\rules\design-and-report-standard.md

## Seguridad
- Kapag itinatago ang menu para sa isang role, i-block din sa server (direktang URL, GET at POST/AJAX). Sundan ang EFFECTIVE role (kasama ang "System Admin acting as ...").
Huling patch: V2.707 (2026-10-23; local, live pending; kailangan muna V2.706)
