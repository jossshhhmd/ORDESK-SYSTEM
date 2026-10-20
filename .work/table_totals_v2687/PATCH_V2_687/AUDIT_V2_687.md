# V2.687 — TABLE TOTAL audit

Source audit ito ng lahat ng table chart paths; 3 scenario lang ang browser checks. Ang "Hindi" ay walang tahasang Total column, kahit ang Qty/SKU/Records cell ay aggregated na.

| Adjustment card | 1 taon, combined (monthly/quarterly) bago | 2 taon, combined bago | Monthly/quarterly side-by-side, 1 taon bago | Side-by-side, 2 taon bago | Footer bago | Pagkatapos |
|---|---|---|---|---|---|---|
| Adjustment Summary | Hindi | Hindi | N/A: period ang rows | N/A: period ang rows | Hindi | Total bawat metric + footer |
| SW/Ocampos | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| Company Performance | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| All Transacting Locations | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| SW/Ocampos Breakdown | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| Type of Adjustment | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| Reason of Adjustment | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| Inventory Category Breakdown | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| Warehouse Summary | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| Source Summary | Hindi | Hindi | Hindi | Per-year lang | Hindi | Total bawat metric + footer |
| Monthly / Quarterly Calculation (fixed table) | Net sa bawat period | Net sa bawat period | N/A | N/A | Hindi | Total row sa lahat ng period |

Mga view sa bawat isa sa 10 chart card: single year; maraming taon Compare; maraming taon Separate; monthly/quarterly Combined; monthly/quarterly Side by side; Qty, SKU, Records at Both; Display Total, %, Total + %. Lahat ay dumadaan sa iisang `drawTable()` at `ORDESKTableTotals.complete()`. Sa Separate, bawat year block ay may sariling Total at footer. Walang paghalo ng magkaibang metric sa isang sum.

Ang 12-buwang Table side-by-side ay pinapayagan na; dati, higit sa 6 period ay tahimik na bumabalik sa combined. Pareho pa rin ang limit para sa mga chart na hindi Table. Selected periods lang ang isinasama; kasama ang Q4 kapag naka-display. Existing yearly subtotal/change columns ay hindi dinodoble sa final sum.

Walang Amount selector ang Adjustment chart cards: Qty/SKU/Records/Both ang aktuwal na supported metrics. Ang fixed Calculation table ay Qty movement o existing legacy Amount movement, depende sa dataset; hiwalay ang Records at Positive/Negative/Net. Hindi pinagsasama ang Positive + Negative + Net dahil madodoble ang parehong movement. Footer lang ang idinagdag dito.

Company Summary ay existing div/grid na Records/Movement/Qty/SKU; Management Summary ay summary boxes. Hindi sila Table chart type. Hindi binago ang kanilang layout o computations. Entry/Records/import tables ay hindi dashboard chart cards.

| Charges path | Bago | Ginawa |
|---|---|---|
| Monthly/Quarterly pivot (kasama ang All Branch / Section at Area / H.O) | May Total bawat taon at footer | Walang pagbabago sa renderer/formula |
| Annual `valueTable()` — lahat ng card na gumagamit nito (Trend, Category, SW/Ocampos, Summary, Company, Branch/Section, Area/H.O) | Walang cross-year Total at footer | Shared helper; final Total + footer; 3+ taon nasa columns sa Table mode |

% Total = signed sum ng nakikitang period/year cells, hinati sa sum ng absolute row totals ng parehong metric, × 100. Ito ang formula ng Charges pivot. Hindi sum o average ng period percentages. Footer = signed sum ng lahat ng displayed rows; change % footer ay kinukuwenta mula sa aggregate year totals.

Download Report: snapshot ng mismong table columns, values, % at footer para sa XLSX; existing shared capture para sa Preview/PPTX/PDF/JPG/PNG. Footer style nananatili kahit nasa ibang continuation ang Total column. Sort ng Adjustment ay kasama na sa existing saved graph preference, kaya pareho ang visible at hidden report copy. Walang bagong chart type, SQL, permissions o query change.

## Limitasyon
Source coverage ang matrix sa itaas, hindi hiwalay na runtime test bawat cell. Browser verification ay synthetic at authorization response ay stubbed. Hindi na-test ang tunay na Audit login/data, live hosting, 3+ taon, lahat ng hidden/empty/null-data combinations, Dorm runtime at Charges annual runtime. Hindi binago ang deployment status ng V2.683.
