# ORDESK (monitoring_system)
Bago kahit ano: basahin LANG `C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md`, tapos ang isang note na tugma sa task. Huwag basahin nang buo ang RULES/ARCHITECTURE/DESIGN/PRD/SCHEMA.md o i-scan ang repo; gamitin ang grep + partial read. Huwag buksan: .git, _codex_backups, uploads, private_storage, storage, deployment_exports, assets/vendor.
Pagkatapos ng patch: i-update ang changelog ng module note sa vault.
Kapag sinabi ni John na kapareho ng isang module (hal. Charges), sundin ito AS IS at mag-decide nang mag-isa; huwag magtanong ng mga detalye. Magtanong lang kung may panganib sa permission, data o schema.

Kapag sinabi ni John na "dashboard" o may report slide/chart, kusang ilapat ang rules/report-design-checklist.md, rules/dashboard-standard-universal.md, rules/report-slide-autofit-universal.md at rules/dashboard-color-persistence-universal.md (hindi na kailangang sabihin). Basahin ang NEXT.md sa simula ng bawat session.

Ang bawat SQL file ng patch ay dapat may malinaw na paalala na piliin muna ang database, additive lang, at may hakbang ng pag-verify sa README.

Bago mag-deliver ng patch, sundin ang rules/no-overflow-and-double-check.md: walang lumalagpas sa slide, i-check ang lahat ng slide at huwag mag-deliver ng may natitirang mali.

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

Huling patch: V2.708 (2026-10-24; Pouch Branch Receive fix; local, live pending; kailangan muna V2.700, kasama na ang V2.701 helpers)
