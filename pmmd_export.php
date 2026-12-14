<?php
/* V2.1023: PMMD Tracking Excel download (PMMD TC only, GET). ?dtab=project_cost|materials_used|low_stock|showcases (Dashboard sub-tab)
   or ?module=materials|projects|showcases|low_stock|defects &mode=monthly|quarterly|yearly &periods[]=2026-11 | 2026-Q4 | 2026 (none = all). */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/adjustment_report.php'; // arm_export_xlsx (shared Excel writer)
require_once __DIR__ . '/helpers/pmmd_tracking.php';

ordesk_require_login();
if (!ordesk_is_pmmd_tc()) ordesk_forbidden('PMMD Team Coordinator access required.');
if (!pmmd_schema_ready($conn)) ordesk_not_found('Nothing to export yet.');
$dtabs = ['project_cost' => 'projects', 'materials_used' => 'materials', 'low_stock' => 'low_stock', 'showcases' => 'defects'];
$module = is_string($_GET['dtab'] ?? null) ? ($dtabs[$_GET['dtab']] ?? '') : (is_string($_GET['module'] ?? null) ? $_GET['module'] : '');
if (!in_array($module, ['materials', 'projects', 'showcases', 'low_stock', 'defects'], true)) { http_response_code(400); exit('Choose a dashboard to download.'); }
[$mode, $periods] = pmmd_period_filter($_GET);
[$filename, $headers, $rows] = pmmd_export_data($conn, $module, $mode, $periods);
$sheets = ['projects' => 'Project Cost', 'materials' => 'Materials Used', 'low_stock' => 'Low Stock', 'defects' => 'Showcase Defects', 'showcases' => 'Showcases']; // Excel tab name
if (!arm_export_xlsx($filename, $headers, $rows, $sheets[$module])) { http_response_code(500); exit('The Excel file could not be created.'); }
exit;
