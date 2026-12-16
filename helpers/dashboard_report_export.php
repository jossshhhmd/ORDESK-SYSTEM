<?php
/** V2.518: Authorize a small, signed dashboard manifest; never read analytical rows. */
function odr_escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function odr_workspaces(string $module): array {
    if ($module === 'audit_directory' || $module === 'admin_office_directory' || $module === 'mis_directory') return ['overview'];
    if ($module === 'dorm') return ['overview','occupancy','collections','report'];
    if ($module === 'audit_calendar' || $module === 'mis_calendar' || $module === 'admin_calendar') return ['report'];
    return $module === 'adjustment' ? ['overview','trends','location_company','analysis','management'] : ($module === 'charges' ? ['overview','trends','branch_company','matrix','management'] : []);
}
/** V2.674: the same per-session random key odr_sign() always used; a page that closes its session early (Adjustment) calls this BEFORE closing so the key is saved. */
function odr_ensure_signing_key(): void {
    if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['ordesk_report_signing_key'])) $_SESSION['ordesk_report_signing_key'] = bin2hex(random_bytes(32));
}
function odr_sign(array $context): string {
    if (empty($_SESSION['ordesk_report_signing_key'])) $_SESSION['ordesk_report_signing_key'] = bin2hex(random_bytes(32));
    $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    $payload = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    return $payload . '.' . hash_hmac('sha256', $payload, $_SESSION['ordesk_report_signing_key']);
}
function odr_validate_request(array $post, array $session, int $now = 0): array {
    if (!is_string($post['manifest'] ?? null)) throw new RuntimeException('Invalid report access.');
    $parts = explode('.', $post['manifest']);
    if (count($parts) !== 2 || strlen($parts[0]) > 100000 || empty($session['ordesk_report_signing_key']) || !hash_equals(hash_hmac('sha256',$parts[0],$session['ordesk_report_signing_key']),$parts[1])) throw new RuntimeException('Reload the dashboard to refresh report access.');
    $context = json_decode((string)base64_decode(strtr($parts[0],'-_','+/'),true),true);
    $now = $now ?: time();
    if (!is_array($context) || ($context['accountId'] ?? 0) !== (int)($session['user_id'] ?? 0) || empty($session['user_id']) || ($context['expires'] ?? 0) < $now || ($context['issued'] ?? 0) > $now + 30) throw new RuntimeException('Report access expired. Reload the dashboard.');
    if (!in_array($context['workspace'] ?? '', odr_workspaces($context['module'] ?? ''),true) || ($post['module'] ?? '') !== $context['module'] || ($post['workspace'] ?? '') !== $context['workspace']) throw new RuntimeException('Invalid report workspace.');
    if (!in_array($post['format'] ?? '', ['png','jpg','pdf','xlsx','pptx'],true)) throw new RuntimeException('Choose PowerPoint, PDF, JPEG, PNG or Excel.');
    // V2.655: slide formats (one panel per 16:9 slide) are for the Charges and Adjustment reports; Dorm and Audit Calendar keep PDF / PNG / Excel.
    $slideModules = ['charges', 'adjustment'];
    if (($post['format'] ?? '') === 'pptx' && !in_array($context['module'], $slideModules, true)) throw new RuntimeException('PowerPoint is available for the Charges and Adjustment reports.');
    if (($post['format'] ?? '') === 'jpg' && !in_array($context['module'], $slideModules, true)) throw new RuntimeException('JPEG is available for the Charges and Adjustment reports.');
    $selected = $post['sections'] ?? [];
    $allowed = array_column($context['sections'] ?? [],'id');
    if (!is_array($selected) || !$selected || count($selected) > count($allowed) || count(array_unique($selected, SORT_REGULAR)) !== count($selected)) throw new RuntimeException('Select at least one valid report section.');
    foreach ($selected as $id) if (!is_string($id) || !in_array($id,$allowed,true)) throw new RuntimeException('Invalid report section.');
    if (!isset($context['filters']) || !is_array($context['filters'])) throw new RuntimeException('Invalid report filters.');
    return $context;
}
/** V2.660: JSON of the signed-in user's saved dashboard preferences ('' when there are none or the store is unavailable). */
function odr_dashboard_prefs_json(): string {
    $conn = $GLOBALS['conn'] ?? null;
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if (!($conn instanceof mysqli) || $userId <= 0) return '';
    require_once __DIR__ . '/dashboard_prefs.php';
    $prefs = dpref_load($conn, $userId);
    if (!$prefs) return '';
    $json = json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    return is_string($json) && strlen($json) <= 600000 ? $json : '';
}
function odr_register_html(string $html, array $context): string {
    $sections = [];
    $html = preg_replace_callback('~<section\b([^>]*)>(.*?)</section>~is', static function($m) use (&$sections) {
        if (!preg_match('~\bclass="([^"]*)"~i',$m[1],$classes) || !in_array('panel',preg_split('/\s+/', $classes[1]),true) || preg_match('/customizer|dash-widget-hidden/',$classes[1])) return $m[0];
        preg_match('~<h2\b[^>]*>(.*?)</h2>~is',$m[2],$heading);
        // A panel without an <h2> may name itself with data-report-name (Audit Calendar "Branch coverage"); otherwise KPI Summary as before.
        $name = trim(html_entity_decode(strip_tags($heading[1] ?? (preg_match('~\bdata-report-name="([^"]*)"~',$m[1],$nm) ? $nm[1] : 'KPI Summary')),ENT_QUOTES,'UTF-8'));
        $id = 'section-' . substr(hash('sha256', $classes[1].'|'.preg_replace('/\b\d{4}\b/', 'YEAR', $name)),0,12);
        if (in_array($id,array_column($sections,'id'),true)) $id .= '-' . count($sections);
        $sections[] = ['id'=>$id,'name'=>$name];
        return '<section' . $m[1] . ' data-report-section-id="'.$id.'">'.$m[2].'</section>';
    }, $html);
    $context['accountId'] = (int)($_SESSION['user_id'] ?? 0);
    $context['issued'] = time(); $context['expires'] = time() + 3600;
    $context['sections'] = $sections;
    $manifest = odr_sign($context);
    $html = preg_replace('~\sdata-report-context="[^"]*"~', '',$html,1);
    $attributes = ' data-ordesk-report-root data-report-context="'.odr_escape(json_encode($context,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)).'" data-report-manifest="'.odr_escape($manifest).'" data-report-csrf="'.odr_escape(csrf_token()).'"'.(in_array($context['module']??'',['admin_office_directory','mis_directory'],true)?' data-pref-key="'.odr_escape(adir_profile()['prefs_key']).'" data-route="'.odr_escape(adir_profile()['route']).'"':'');
    // V2.660: the user's saved chart colours / Graph Options come with the page, so the charts draw with them on the first render (assets/dashboard_prefs.js).
    $prefs = odr_dashboard_prefs_json();
    if ($prefs !== '') $attributes .= ' data-dash-prefs="'.odr_escape($prefs).'"';
    return preg_replace('~<div\b([^>]*\bclass="[^"]*\b(?:adjustment-dashboard|dashboard-content)\b[^"]*"[^>]*)>~', '<div$1'.$attributes.'>', $html,1);
}
function odr_charges_context(array $query, string $workspace, array $session): array {
    $names=['overview'=>'Overview','trends'=>'Trends','branch_company'=>'Branch / Section & Company','matrix'=>'Audit Matrix','management'=>'Management'];
    $labels=['year'=>'Year','months'=>'Month','quarters'=>'Quarter','business_group'=>'Business Group','area_ho'=>'Area / H.O','branch'=>'Branch / Section','company'=>'Company','category'=>'Main Category','detail_category'=>'Detail Category','employee_status'=>'Employee Status','focus_branch'=>'Focused Branch','trend_period'=>'Trend Period','trend_data'=>'Trend Series'];
    $filters=[];
    foreach ($labels as $key=>$label) {
        $values=$query[$key]??[]; $values=is_array($values)?$values:[$values];
        $values=array_values(array_filter(array_map('strval',$values),static function($v){return $v!=='';}));
        if ($key==='quarters') $values=array_map(static function($v){return 'Q'.$v;},$values);
        if ($key==='months') $values=array_map(static function($v){return [1=>'JAN','FEB','MAR','APR','MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC'][(int)$v]??$v;},$values);
        $filters[]=['label'=>$label,'value'=>$values?implode(' + ',$values):'All'];
    }
    return ['version'=>1,'module'=>'charges','reportTitle'=>'Charges Report','workspace'=>$workspace,'workspaceName'=>$names[$workspace]??'Overview','generatedBy'=>trim((string)($session['full_name']??$session['name']??'Audit User'))?:'Audit User','filters'=>$filters,'chartView'=>ucfirst($query['chart']??'bar'),'style'=>$query['style']??'executive','dataScope'=>'Current applied Charges dashboard filters and visible widgets; existing canonical financial totals.'];
}
