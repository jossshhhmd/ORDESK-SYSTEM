<?php /* Manpower Planning Manager menu regroup: every link kept, Accounting gone, active group open. */
function sb_icon($n) { return '<span class="nav-icon"><svg viewBox="0 0 24 24"><path d="M0 0"/></svg></span>'; }
require __DIR__ . "/../../helpers/mp_sidebar.php";
$a = function ($href, $label, $class = "") { return '<a href="' . $href . '" class="' . $class . '"><span class="nav-left">' . sb_icon("x") . '<span class="nav-text">' . $label . '</span></span></a>'; };
$d = function ($label, array $links) { $h = '<details class="side-dropdown"><summary><span class="nav-left"><span class="nav-text">' . $label . '</span></span><span class="chev">v</span></summary><div class="side-submenu">'; foreach ($links as $href => $l) $h .= '<a href="' . $href . '" class="' . (strpos($l, "*") ? "active" : "") . '"' . (strpos($href, "calendar") ? ' data-live-badge="AUDIT_CALENDAR_ALL"' : '') . '>' . rtrim($l, "*") . '</a>'; return $h . '</div></details>'; };
$menu = $a("dashboard.php", "Home") . $a("my_calendar.php", "My Calendar") . $a("log_approvals.php?mode=new", "LOG Approval") . $a("ceo_approvals.php?mode=new", "LGT Approval")
  . $a("monthly_supplies.php", "Monthly Supplies") . $d("Admin Tickets", ["admin_tickets.php?type=BOOKING" => "Courier Booking", "admin_tickets.php?type=APPROVAL" => "Approval"])
  . $d("MP Directory", ["org_chart.php" => "Org Chart"]) . $d("Charges Report", ["audit_dashboard.php" => "Dashboard", "charges_monitoring.php?view=records&type=EMPLOYEE" => "Records"])
  . $d("Adjustment Report", ["adjustment_report.php?view=dashboard" => "Dashboard"]) . $d("Audit Calendar", ["audit_calendar.php?workspace=report" => "Dashboard"])
  . $d("MIS Calendar", ["mis_calendar.php?workspace=calendar" => "Summary Schedule"]) . $d("Admin Calendar", ["admin_calendar.php?workspace=calendar" => "Summary Schedule*"])
  . $a("audit_calendar.php?view=dashboard&amp;workspace=transpo", "Transpo Liquidation") . $a("audit.php?mode=reports", "Reports") . $a("audit.php?mode=masterlist", "Masterlist") . $a("audit.php?mode=history", "History Logs")
  . $d("Accounting", ["accounting_payments.php?mode=new" => "New Payment Request"]) . $d("System Support", ["support_calendar.php" => "Support Calendar"]);
$out = mp_sidebar_regroup($menu);
$hrefs = function ($html) { preg_match_all('~<a href="([^"]+)"~', $html, $m); $m[1] = array_map("html_entity_decode", $m[1]); sort($m[1]); return $m[1]; };
$fails = 0; $ok = function ($cond, $name) use (&$fails) { echo ($cond ? "PASS " : "FAIL ") . $name . "\n"; if (!$cond) $fails++; };
$want = array_values(array_filter($hrefs($menu), function ($h) { return strpos($h, "accounting_") !== 0; }));
$ok($hrefs($out) === $want, "every link kept once, only Accounting removed");
$ok(strpos($out, "Accounting") === false, "no Accounting label");
foreach (["Approvals &amp; Tickets", "Calendars &amp; Reports", "Supplies", "Admin Tickets", "Charges Report", "History Logs"] as $t) $ok(strpos($out, $t) !== false, "has $t");
$ok(substr_count($out, 'data-live-badge="AUDIT_CALENDAR_ALL"') === substr_count($menu, 'data-live-badge="AUDIT_CALENDAR_ALL"'), "live badge attributes kept");
$ok((bool)preg_match('~data-mp-tab="Admin" aria-selected="true"~', $out), "tab of the active page selected");
$ok(substr_count($out, 'name="mpsb" open') === 1, "only the active group is open");
$ok(mp_sidebar_regroup("<a href=\"x.php\">x</a>") === "<a href=\"x.php\">x</a>", "other menus left alone");
echo $fails ? "$fails FAILED\n" : "ALL PASS\n"; exit($fails ? 1 : 0);
