from pathlib import Path

root = Path(__file__).resolve().parents[2]
def edit(relative, changes):
    path = root / relative
    raw = path.read_bytes()
    newline = b'\r\n' if b'\r\n' in raw else b'\n'
    for old, new in changes:
        before = old.encode().replace(b'\n', newline)
        after = new.encode().replace(b'\n', newline)
        assert raw.count(before) == 1, (relative, old[:90], raw.count(before))
        raw = raw.replace(before, after, 1)
    path.write_bytes(raw)

actions = '''        if (str_starts_with($action, 'daily_')) {
            $actorId = (int) (ordesk_admin_actor_id() ?: $userId);
            $actorNames = array_column(aper_query($conn, "SELECT id,full_name FROM users WHERE id IN (?,?) AND status='ACTIVE'", [$actorId, $userId]), 'full_name', 'id');
            if (!isset($actorNames[$actorId], $actorNames[$userId])) throw new RuntimeException('Account access has ended. Sign in again.');
            $dailyActor = ['id' => $actorId, 'name' => $actorNames[$actorId], 'effective_id' => $userId, 'effective_name' => $actorNames[$userId]];
            if ($action === 'daily_upload') {
                acd_require_ready($conn);
                [$original, $stored, $local] = acal_save_import_upload('daily_file');
                $dailyId = acd_create_batch($conn, $original, $stored, $local, $dailyActor);
                acal_flash('success', 'Daily activities read. Review dates, staff mappings and conflicts before committing. Inventory rows were not changed.');
            } else {
                $dailyId = filter_var($_POST['daily_batch_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$dailyId) throw new RuntimeException('Select a valid daily import.');
                if ($action === 'daily_commit') {
                    if (!is_array($_POST['mappings'] ?? [])) throw new RuntimeException('Invalid staff mappings.');
                    $result = acd_commit_batch($conn, $dailyId, $_POST['mappings'] ?? [], ($_POST['ack_unresolved'] ?? '') === '1', $dailyActor);
                    acal_flash('success', number_format($result['inserted']) . ' daily activities added; ' . number_format($result['skipped']) . ' identical activities skipped. Inventory rows were not changed.');
                } elseif ($action === 'daily_discard') {
                    acd_discard_batch($conn, $dailyId, $dailyActor);
                    acal_flash('success', 'Daily preview discarded.');
                } elseif ($action === 'daily_undo') {
                    $confirmation = $_POST['undo_confirmation'] ?? '';
                    if (!is_string($confirmation)) throw new RuntimeException('Invalid undo confirmation.');
                    acd_undo_batch($conn, $dailyId, $dailyActor, $confirmation);
                    acal_flash('success', 'Only this daily import\'s unchanged inserted activities were removed. Inventories and earlier skipped activities were kept.');
                } else throw new RuntimeException('Unknown daily import action.');
            }
            acal_redirect(['view' => 'import', 'daily_batch' => $dailyId]);
        } elseif ($action === 'upload_import') {'''
actions = actions.replace("import's unchanged", "import\\'s unchanged")
year_filter = '''    $filters = acal_filter_state($conn, $_GET);
    // Inventory workspaces keep their own year scope; Calendar also supports daily-only years.
    if ($view === 'dashboard' && (string) ($_GET['workspace'] ?? 'calendar') === 'calendar') {
        try {
            $dailyYears = acd_years($conn);
            $filters['years'] = array_values(array_unique(array_merge($filters['years'], $dailyYears)));
            rsort($filters['years']);
            $requestedYear = filter_var($_GET['year'] ?? date('Y'), FILTER_VALIDATE_INT);
            if (in_array($requestedYear, $filters['years'], true)) $filters['year'] = $requestedYear;
        } catch (Throwable $e) { error_log('ORDESK daily Calendar years unavailable.'); }
    }'''
calendar_data = '''    $calPayload = acal_calendar_payload($conn, $rows, $allRows, $f['year'], $canManage, $dueDays, date('Y-m-d'));
    $calPayload['activities'] = [];
    $calPayload['dailyNotice'] = '';
    try {
        if (acd_ready($conn)) $calPayload['activities'] = acd_calendar_rows($conn, $f['year'], acal_effective_months($f), $f['auditors'], $f['q']);
        else $calPayload['dailyNotice'] = acd_notice();
    } catch (Throwable $e) {
        error_log('ORDESK daily Calendar load failed.');
        $calPayload['dailyNotice'] = 'Daily activities could not be loaded. Retry or contact your Audit Coordinator.';
    }'''
edit('audit_calendar.php', [
    ("        if ($action === 'upload_import') {", actions),
    ("        acal_redirect(['view' => $view === 'entry' ? 'dashboard' : $view]);", "        if (str_starts_with($action, 'daily_')) acal_redirect(['view' => 'import', 'daily_batch' => max(0, (int) ($_POST['daily_batch_id'] ?? 0))]);\n        acal_redirect(['view' => $view === 'entry' ? 'dashboard' : $view]);"),
    ('    $filters = acal_filter_state($conn, $_GET);', year_filter),
    ('</head><body<?php if ($view === \'mine\') echo \' class="af-field-page"\'; ?>>', '</head><body<?php if ($view === \'mine\') echo \' class="af-field-page"\'; ?>>\n<!-- patch-v2.777-daily-activities -->'),
    ('Reads the BRANCH INVENTORY SCHEDULE sheet of your calendar workbook (the older MONTHLY and QUARTERLY BRANCH SCHEDULE sheets still work).', 'Import branch inventories or daily staff activities separately. Daily activities keep existing inventory records and counts unchanged.'),
    ('    <?php if ($canManage && acal_can_reset_import()): $wipe = acal_imported_data_counts($conn); ?>', "    <?php if ($canManage) { require_once __DIR__ . '/helpers/audit_calendar_daily_view.php'; acd_render_import($conn); } ?>\n\n    <?php if ($canManage && acal_can_reset_import()): $wipe = acal_imported_data_counts($conn); ?>"),
    ('<h2>Import Excel</h2><div class="meta">Committing replaces', '<h2>Import branch inventories</h2><div class="meta">Committing replaces'),
    ('The Transpo, Daily Schedule and Liquidation sheets are not read yet.', 'This inventory import does not read DAILY SCHEDULE; use Import daily activities above. Transpo and Liquidation are not read.'),
    ("    $calPayload = acal_calendar_payload($conn, $rows, $allRows, $f['year'], $canManage, $dueDays, date('Y-m-d'));", calendar_data),
    ('assets/audit_calendar.css?v=2.776', 'assets/audit_calendar.css?v=2.777'),
    ('assets/audit_calendar.js?v=2.776', 'assets/audit_calendar.js?v=2.777'),
    ('assets/audit_field_operations.js?v=2.746', 'assets/audit_field_operations.js?v=2.777'),
])

daily_function = '''function af_with_daily($conn, array $out, $from, $to) {
    $out['activities'] = [];
    $out['dailyNotice'] = '';
    if (empty($out['person']['id'])) return $out;
    try {
        if (acd_ready($conn)) $out['activities'] = acd_own_rows($conn, (int) $out['person']['id'], $from, $to);
        else $out['dailyNotice'] = acd_notice();
    } catch (Throwable $e) {
        error_log('ORDESK own daily activities load failed.');
        $out['dailyNotice'] = 'Daily activities could not be loaded. Retry or contact your Audit Coordinator.';
    }
    return $out;
}

function af_list($conn, array $query) {'''
edit('helpers/audit_field_operations.php', [
    ("require_once __DIR__ . '/audit_calendar.php';", "require_once __DIR__ . '/audit_calendar.php';\nrequire_once __DIR__ . '/audit_calendar_daily.php';"),
    ('function af_list($conn, array $query) {', daily_function),
    ("$out = ['person'=>$person,'mapping_required'=>!$person,'groups'=>[],'coordinator'=>af_coordinator()];", "$out = ['person'=>$person,'mapping_required'=>!$person,'groups'=>[],'coordinator'=>af_coordinator(),'activities'=>[],'dailyNotice'=>''];"),
    ("    return $out;\n}\n\nfunction af_month($conn, $year, $month) {", "    $monthStart = date('Y-m-01');\n    return af_with_daily($conn, $out, $monthStart, (new DateTimeImmutable($monthStart))->modify('first day of next month')->format('Y-m-d'));\n}\n\nfunction af_month($conn, $year, $month) {"),
    ("$out = ['person'=>$person, 'mapping_required'=>!$person, 'rows'=>[], 'undated'=>[]];", "$out = ['person'=>$person, 'mapping_required'=>!$person, 'rows'=>[], 'undated'=>[], 'activities'=>[], 'dailyNotice'=>''];"),
    ("    return $out;\n}\n\nfunction af_picture_ready($conn) {", "    return af_with_daily($conn, $out, $start, $end);\n}\n\nfunction af_picture_ready($conn) {"),
])
fallback = '''    <?php endforeach; ?>
        <?php if (!empty($afInitial['dailyNotice'])): ?><p class="af-notice" role="status"><?=acal_h($afInitial['dailyNotice'])?></p><?php endif; ?>
        <section aria-label="My daily activities"><h2>Daily activities · <?=acal_h(date('F Y'))?></h2>
            <?php if (empty($afInitial['activities'])): ?><p class="af-empty">No daily activities this month.</p><?php endif; ?>
            <?php foreach ($afInitial['activities'] ?? [] as $activity): ?>
                <details class="af-card"><summary><?=acal_h($activity['date'].' · '.$activity['text'])?></summary>
                    <p class="af-muted">Daily activity · <?=acal_h($activity['staff_name'])?></p>
                    <p class="daily-text"><?=nl2br(acal_h($activity['text']))?></p>
                    <p class="af-muted"><?=acal_h($activity['source_sheet'].' · '.$activity['source_cell'])?></p>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>'''
edit('helpers/audit_field_view.php', [('    <?php endforeach;endif;?>', fallback)])
print('Integrated page actions, daily-only year/filter/payload and own-staff query/fallback; original line endings preserved.')
