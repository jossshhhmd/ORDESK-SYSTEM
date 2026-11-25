<?php
/* V2.863: Audit Transpo Liquidation. P2P rates, one weekly release per employee (Mon-Sun), liquidation, receipt/DTR files.
 * Money is integer centavos in PHP, DECIMAL(10,2) in the database. Status order DRAFT -> RELEASED -> LIQUIDATED -> SETTLED.
 * The page gates every write with $canManage && acal_can_reset_import(); helpers re-check status under a row lock. */
require_once __DIR__ . '/audit_personnel.php';
require_once __DIR__ . '/upload.php';

const ATR_UPLOAD_DIR = __DIR__ . '/../uploads/audit_transpo';

function atr_ready($conn) {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $rows = aper_query($conn, "SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN ('audit_transpo_rates','audit_transpo_releases','audit_transpo_lines','audit_transpo_files')");
        return $ready = (int) ($rows[0]['n'] ?? 0) === 4;
    } catch (Throwable $e) { return $ready = false; }
}
function atr_notice() { return 'Transpo is not set up yet. Ask the system administrator to import migrations/V2_863_audit_transpo_liquidation.sql.'; }
function atr_require_ready($conn) { if (!atr_ready($conn)) throw new RuntimeException(atr_notice(), 503); }

/* V2.962: route_back column (V2_962 migration). Guarded separately so the Transpo workspace still opens if the SQL is late. */
function atr_has_route_back($conn) {
    static $has = null;
    if ($has !== null) return $has;
    try { return $has = (int) (aper_query($conn, "SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_transpo_rates' AND COLUMN_NAME='route_back'")[0]['n'] ?? 0) > 0; }
    catch (Throwable $e) { return $has = false; }
}

function atr_line_statuses() { return ['VISITED' => 'Visited', 'ABSENT' => 'Absent', 'CANCELLED_BEFORE' => 'Cancelled before trip', 'CANCELLED_AT_BRANCH' => 'Cancelled at branch']; }
function atr_file_kinds() { return ['RECEIPT' => 'Receipt', 'DTR' => 'DTR', 'SIGNED_RELEASE' => 'Signed release sheet']; }
function atr_statuses() { return ['DRAFT' => 'Draft', 'RELEASED' => 'Released', 'LIQUIDATED' => 'Liquidated', 'SETTLED' => 'Settled']; }

/* Money: string math only, no floats. Accepts 0 to 99,999.99 with up to 2 decimals. */
function atr_cents($input) {
    $s = is_int($input) ? (string) $input : (is_string($input) ? trim($input) : '');
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $s)) throw new InvalidArgumentException('Enter an amount from 0 to 99,999.99 with up to 2 decimals.', 422);
    [$whole, $frac] = array_pad(explode('.', $s, 2), 2, '');
    return (int) $whole * 100 + (int) str_pad($frac, 2, '0');
}
function atr_dec($cents) { $c = (int) $cents; return ($c < 0 ? '-' : '') . intdiv(abs($c), 100) . '.' . sprintf('%02d', abs($c) % 100); }
function atr_money($cents) { $c = (int) $cents; return ($c < 0 ? '-' : '') . number_format(intdiv(abs($c), 100)) . '.' . sprintf('%02d', abs($c) % 100); }

/* Line actual is 0 for Absent / Cancelled before trip; null actuals count as 0 until entered. */
function atr_line_cents(array $l) {
    $adv = atr_cents((string) ($l['adv_fare'] ?? '0')) + atr_cents((string) ($l['adv_meal'] ?? '0'));
    $zero = in_array($l['line_status'] ?? 'VISITED', ['ABSENT', 'CANCELLED_BEFORE'], true);
    $act = $zero ? 0 : atr_cents((string) ($l['act_fare'] ?? '0')) + atr_cents((string) ($l['act_meal'] ?? '0'));
    return [$adv, $act];
}
function atr_totals(array $lines) {
    $adv = 0; $act = 0;
    foreach ($lines as $l) { [$a, $b] = atr_line_cents($l); $adv += $a; $act += $b; }
    $bal = $act - $adv;
    return ['advance' => $adv, 'actual' => $act, 'balance' => $bal, 'kind' => $bal < 0 ? 'RETURN' : ($bal > 0 ? 'ADDITIONAL' : 'EVEN')];
}

function atr_date($value, $label) {
    $s = is_string($value) ? trim($value) : '';
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    if (!$d || $d->format('Y-m-d') !== $s) throw new InvalidArgumentException('Enter a valid ' . $label . '.', 422);
    return $s;
}
function atr_week_start($date) {
    $d = new DateTimeImmutable(atr_date($date, 'week date'));
    return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->format('Y-m-d');
}
function atr_week_end($weekStart) { return (new DateTimeImmutable($weekStart))->modify('+6 days')->format('Y-m-d'); }
function atr_text($post, $key, $max) { $v = $post[$key] ?? ''; return is_string($v) ? mb_substr(trim($v), 0, $max) : ''; }
function atr_log($conn, $detail, $releaseId, array $actor) { acal_log($conn, 'TRANSPO', $detail, $releaseId, (int) ($actor['id'] ?? 0), (string) ($actor['name'] ?? '')); }

/* ---------------------------------------------------------------- P2P rates */
function atr_rates($conn, $activeOnly = false) {
    $rows = aper_query($conn, "SELECT * FROM audit_transpo_rates WHERE route_type='HO_BRANCH'" . ($activeOnly ? ' AND active=1' : '') . ' ORDER BY active DESC, sort, branch_code');
    foreach ($rows as &$r) $r['total'] = atr_dec(atr_cents($r['fare_amount']) + atr_cents($r['meal_amount']));
    return $rows;
}
function atr_save_rate($conn, array $post, array $actor) {
    $id = (int) ($post['rate_id'] ?? 0);
    $branch = strtoupper(atr_text($post, 'branch_code', 30));
    $info = acal_branch_suggestions($conn)['branches'][$branch] ?? null;
    // An imported closed branch is not in the list: allowed only when editing the rate that already has that code (re-checked under lock below).
    if ($branch === '' || ($info === null && $id <= 0)) throw new InvalidArgumentException('Choose an existing branch code from the branch list.', 422);
    $label = atr_text($post, 'route_label', 120);
    if ($label === '') throw new InvalidArgumentException('Enter the route label (for example "H.O - ' . $branch . '").', 422);
    $fare = atr_cents($post['fare_amount'] ?? ''); $meal = atr_cents($post['meal_amount'] ?? '');
    $active = ($post['active'] ?? '1') === '0' ? 0 : 1;
    $values = [$branch, $info['company'] ?? '', $info['area'] ?? '', $label, atr_text($post, 'vehicle_notes', 255), atr_dec($fare), atr_dec($meal), $active, max(0, min(99999, (int) ($post['sort'] ?? 0))), mb_substr((string) $actor['name'], 0, 160)];
    $rb = atr_has_route_back($conn);
    if ($rb) $values[] = atr_text($post, 'route_back', 4000); // last, so the UPDATE only appends the id
    return aper_tx($conn, function () use ($conn, $id, $branch, $values, $label, $fare, $meal, $active, $actor, $info, $rb) {
        if (aper_query($conn, "SELECT id FROM audit_transpo_rates WHERE route_type='HO_BRANCH' AND branch_code=? AND id<>? FOR UPDATE", [$branch, $id])) throw new RuntimeException('A P2P rate for ' . $branch . ' already exists. Edit that rate instead.', 409);
        if ($id > 0) {
            $old = aper_query($conn, 'SELECT branch_code,company,area FROM audit_transpo_rates WHERE id=? FOR UPDATE', [$id]);
            if (!$old) throw new RuntimeException('Rate not found.', 404);
            if ($info === null) {
                if ($old[0]['branch_code'] !== $branch) throw new InvalidArgumentException('Choose an existing branch code from the branch list.', 422);
                $values[1] = $old[0]['company']; $values[2] = $old[0]['area'];
            }
            aper_query($conn, 'UPDATE audit_transpo_rates SET branch_code=?,company=?,area=?,route_label=?,vehicle_notes=?,fare_amount=?,meal_amount=?,active=?,sort=?,updated_by=?' . ($rb ? ',route_back=?' : '') . ' WHERE id=?', array_merge($values, [$id]));
        } else {
            aper_query($conn, "INSERT INTO audit_transpo_rates (route_type,branch_code,company,area,route_label,vehicle_notes,fare_amount,meal_amount,active,sort,updated_by" . ($rb ? ',route_back' : '') . ") VALUES ('HO_BRANCH',?,?,?,?,?,?,?,?,?,?" . ($rb ? ',?' : '') . ')', $values);
        }
        atr_log($conn, 'P2P rate ' . $branch . ' "' . $label . '" fare ' . atr_dec($fare) . ' meal ' . atr_dec($meal) . ($active ? '' : ' (inactive)'), null, $actor);
        return $label;
    });
}

/* ---------------------------------------------------------------- P2P workbook import (V2.962) */
const ATR_IMPORT_SHEET = '092926 P2P (H.O - BRANCH)';

function atr_import_col($letters) { $n = 0; foreach (str_split(strtoupper((string) $letters)) as $ch) $n = $n * 26 + ord($ch) - 64; return $n; }
/* Every number in a cell, as cents (multi-line leg cells). Blank / "N/A" give []. Out of range throws 422. */
function atr_import_nums($v) {
    if ($v === null) return [];
    preg_match_all('/\d+(?:\.\d+)?/', str_replace(',', '', acal_text($v)), $m);
    return array_map(function ($x) { return atr_cents(number_format((float) $x, 2, '.', '')); }, $m[0]);
}

/* Pure: sheet rows ([row => [COL => value]]) -> import rows, status NEW (diff sets the final one) or SKIPPED. Branch not in $branches = closed, kept with the workbook company/area. */
function atr_import_parse(array $sheet, array $branches) {
    $hdr = null;
    foreach ($sheet as $n => $cells) {
        $u = array_map(function ($v) { return strtoupper(acal_text($v)); }, $cells);
        if (in_array('BRANCH', $u, true) && in_array('AREA', $u, true) && in_array('COMPANY', $u, true)) { $hdr = $n; break; }
    }
    if ($hdr === null) throw new RuntimeException('The header row (AREA, BRANCH, COMPANY) was not found in the sheet.', 422);
    $col = []; $veh = []; $amt = []; $first = $hdr + 1;
    foreach ([$hdr, $hdr + 1] as $r) foreach ($sheet[$r] ?? [] as $L => $v) {
        $t = strtoupper(acal_text($v));
        if ($r === $hdr && in_array($t, ['BRANCH', 'AREA', 'COMPANY'], true)) $col[$t] ??= $L;
        elseif (preg_match('/^H\.? ?O\.? ?TO BRANCH/', $t)) $col['OUT'] ??= $L;
        elseif (preg_match('/^BRANCH TO H\.? ?O/', $t)) $col['BACK'] ??= $L;
        elseif ($r === $hdr && strncmp($t, 'MEAL', 4) === 0) $col['MEAL'] ??= $L;
        elseif ($r === $hdr && strncmp($t, 'TOTAL', 5) === 0) $col['TOTAL'] ??= $L;
        elseif (strncmp($t, 'VEHICLE', 7) === 0) $veh[atr_import_col($L)] = $L;
        elseif (strncmp($t, 'AMOUNT', 6) === 0) $amt[atr_import_col($L)] = $L;
        else continue;
        if ($r > $hdr) $first = $hdr + 2; // two-row header
    }
    if (!isset($col['BRANCH'], $col['TOTAL'])) throw new RuntimeException('The BRANCH and TOTAL columns were not found in the sheet.', 422);
    $split = isset($col['BACK']) ? atr_import_col($col['BACK']) : PHP_INT_MAX; // left of "BRANCH TO H.O" = outbound, right = return
    ksort($veh); ksort($amt);
    $outV = null; $backV = null;
    foreach ($veh as $i => $L) { if ($i < $split) $outV ??= $L; elseif ($i > $split) $backV ??= $L; }
    $flat = function ($v) { return acal_text(preg_replace('/\s*[\r\n]+\s*/', ' / ', trim((string) ($v ?? '')))); };
    $rows = []; $seen = [];
    foreach ($sheet as $n => $cells) {
        if ($n < $first) continue;
        $g = function ($k) use ($cells, $col) { return isset($col[$k]) ? ($cells[$col[$k]] ?? null) : null; };
        $b = strtoupper(acal_text($g('BRANCH')));
        $info = $branches[$b] ?? null;
        $row = ['status' => 'NEW', 'warn' => '', 'reason' => '', 'closed' => $b !== '' && $info === null, 'excel_row' => (int) $n, 'branch' => $b,
            'company' => mb_substr((string) (($info['company'] ?? '') ?: $flat($g('COMPANY'))), 0, 190), 'area' => mb_substr((string) (($info['area'] ?? '') ?: $flat($g('AREA'))), 0, 120),
            'route_label' => '', 'vehicle_notes' => '', 'route_back' => '', 'fare' => '0.00', 'meal' => '0.00', 'total' => '0.00', 'old' => null];
        $skip = function ($why) use (&$row) { $row['status'] = 'SKIPPED'; $row['reason'] = $why; return $row; };
        if ($b === '') { $rows[] = $skip('No branch code'); continue; }
        if (isset($seen[$b])) { $rows[] = $skip('Duplicate branch in file'); continue; }
        $seen[$b] = true;
        try {
            $legs = 0; foreach ($amt as $L) $legs += array_sum(atr_import_nums($cells[$L] ?? null));
            $meal = array_sum(atr_import_nums($g('MEAL'))); $total = array_sum(atr_import_nums($g('TOTAL')));
        } catch (InvalidArgumentException $e) { $rows[] = $skip('Amount not readable'); continue; }
        if ($total === 0) {
            if ($meal === 0 && $legs === 0) { $rows[] = $skip('No amount (blank, N/A or 0)'); continue; }
            $fare = $legs; $total = $fare + $meal; // TOTAL blank: use the leg amounts
        } elseif ($total < $meal) { $rows[] = $skip('Total is lower than the meal allowance'); continue; }
        else {
            $fare = $total - $meal;
            if ($legs > 0 && $legs + $meal !== $total) $row['warn'] = 'Legs do not add up to TOTAL';
        }
        if ($total > 9999999) { $rows[] = $skip('Amount not readable'); continue; }
        $out = $flat($g('OUT')); $vo = $outV ? $flat($cells[$outV] ?? null) : ''; $vb = $backV ? $flat($cells[$backV] ?? null) : '';
        $row['route_label'] = mb_substr($out !== '' ? $out : 'H.O - ' . $b, 0, 120);
        $row['vehicle_notes'] = mb_substr($vb !== '' && $vb !== $vo ? ($vo !== '' ? $vo . ' | ' : '') . 'Return: ' . $vb : $vo, 0, 255);
        $row['route_back'] = mb_substr($flat($g('BACK')), 0, 4000);
        $row['fare'] = atr_dec($fare); $row['meal'] = atr_dec($meal); $row['total'] = atr_dec($total);
        $rows[] = $row;
    }
    return $rows;
}

/* Pure: sets each non-skipped row to NEW / UPDATED / UNCHANGED against $existing (branch => rate row). `active`, `sort`, company and area are not compared. */
function atr_import_diff(array $parsed, array $existing) {
    $counts = ['NEW' => 0, 'UPDATED' => 0, 'UNCHANGED' => 0, 'SKIPPED' => 0, 'WARN' => 0];
    foreach ($parsed as &$r) {
        $r['old'] = null;
        if ($r['status'] !== 'SKIPPED') {
            $e = $existing[$r['branch']] ?? null;
            if (!$e) $r['status'] = 'NEW';
            else {
                $o = ['fare' => atr_dec(atr_cents((string) $e['fare_amount'])), 'meal' => atr_dec(atr_cents((string) $e['meal_amount'])), 'route_label' => (string) $e['route_label'], 'vehicle_notes' => (string) $e['vehicle_notes'], 'route_back' => (string) ($e['route_back'] ?? '')];
                $same = $o['fare'] === $r['fare'] && $o['meal'] === $r['meal'] && $o['route_label'] === $r['route_label'] && $o['vehicle_notes'] === $r['vehicle_notes'] && $o['route_back'] === $r['route_back'];
                $r['status'] = $same ? 'UNCHANGED' : 'UPDATED';
                if (!$same) $r['old'] = $o;
            }
        }
        $counts[$r['status']]++;
        if ($r['warn'] !== '') $counts['WARN']++;
    }
    unset($r);
    return ['rows' => $parsed, 'counts' => $counts];
}

function atr_import_existing($conn, $lock = false) {
    $by = [];
    foreach (aper_query($conn, "SELECT * FROM audit_transpo_rates WHERE route_type='HO_BRANCH'" . ($lock ? ' FOR UPDATE' : '')) as $r) $by[strtoupper($r['branch_code'])] = $r;
    return $by;
}

/* Reads the official sheet straight from the upload temp file (no copy is kept). Every failure is a coded 422/503 so the message shows. */
function atr_import_read(array $f) {
    if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string')) throw new RuntimeException('Excel import needs PHP ZipArchive and SimpleXML.', 503);
    try { $info = ordesk_validate_uploaded_file($f['tmp_name'] ?? '', $f['name'] ?? '', $f['size'] ?? 0, $f['error'] ?? UPLOAD_ERR_NO_FILE, 'P2P workbook', 5 * 1048576); }
    catch (Throwable $e) { throw new InvalidArgumentException($e->getMessage(), 422); }
    if (!$info || strtolower($info['extension']) !== 'xlsx') throw new InvalidArgumentException('Choose the P2P workbook (.xlsx file, up to 5 MB).', 422);
    $zip = new ZipArchive();
    if ($zip->open($f['tmp_name']) !== true) throw new InvalidArgumentException('The file is not a valid .xlsx workbook.', 422);
    try {
        $raw = 0; // zip-bomb guard: total uncompressed size
        for ($i = 0; $i < $zip->numFiles; $i++) $raw += (int)($zip->statIndex($i)['size'] ?? 0);
        if ($raw > 60 * 1048576) throw new InvalidArgumentException('The workbook is too large to read.', 422);
        $map = acal_xlsx_sheet_map($zip);
        $key = strtoupper(ATR_IMPORT_SHEET);
        if (!isset($map[$key])) throw new InvalidArgumentException('Sheet "' . ATR_IMPORT_SHEET . '" was not found. Sheets in this file: ' . ($map ? implode(', ', array_keys($map)) : 'none') . '.', 422);
        $rows = acal_xlsx_read_sheet($zip, $map[$key], acal_xlsx_shared_strings($zip));
    } catch (InvalidArgumentException $e) { throw $e;
    } catch (Throwable $e) { error_log('ATR_IMPORT read: ' . $e->getMessage()); throw new InvalidArgumentException('Could not read the workbook.', 422);
    } finally { $zip->close(); }
    if (!$rows) throw new InvalidArgumentException('The sheet is empty.', 422);
    if (count($rows) > 2000) throw new InvalidArgumentException('The sheet has more than 2,000 rows.', 422);
    return $rows;
}

/* Re-diffs under lock, writes NEW + UPDATED only (never active/sort of existing rates, never DELETE), logs one summary + one line per change. Returns the counts. */
function atr_import_commit($conn, array $parsed, $filename, array $actor) {
    return aper_tx($conn, function () use ($conn, $parsed, $filename, $actor) {
        $d = atr_import_diff($parsed, atr_import_existing($conn, true));
        $c = $d['counts']; $by = mb_substr((string) $actor['name'], 0, 160);
        foreach ($d['rows'] as $i => $r) {
            if ($r['status'] === 'NEW') {
                aper_query($conn, "INSERT INTO audit_transpo_rates (route_type,branch_code,company,area,route_label,vehicle_notes,route_back,fare_amount,meal_amount,active,sort,updated_by) VALUES ('HO_BRANCH',?,?,?,?,?,?,?,?,1,?,?)",
                    [$r['branch'], $r['company'], $r['area'], $r['route_label'], $r['vehicle_notes'], $r['route_back'], $r['fare'], $r['meal'], min(99999, ($i + 1) * 10), $by]);
                atr_log($conn, 'P2P import NEW ' . $r['branch'] . ' fare ' . $r['fare'] . ' meal ' . $r['meal'], null, $actor);
            } elseif ($r['status'] === 'UPDATED') {
                aper_query($conn, "UPDATE audit_transpo_rates SET company=?,area=?,route_label=?,vehicle_notes=?,route_back=?,fare_amount=?,meal_amount=?,updated_by=? WHERE route_type='HO_BRANCH' AND branch_code=?",
                    [$r['company'], $r['area'], $r['route_label'], $r['vehicle_notes'], $r['route_back'], $r['fare'], $r['meal'], $by, $r['branch']]);
                atr_log($conn, 'P2P import UPDATED ' . $r['branch'] . ' fare ' . $r['old']['fare'] . ' -> ' . $r['fare'] . ', meal ' . $r['old']['meal'] . ' -> ' . $r['meal'], null, $actor);
            }
        }
        atr_log($conn, 'P2P rate import from ' . mb_substr((string) $filename, 0, 120) . ': ' . $c['NEW'] . ' new, ' . $c['UPDATED'] . ' updated, ' . $c['UNCHANGED'] . ' unchanged, ' . $c['SKIPPED'] . ' skipped', null, $actor);
        return $c;
    });
}

/* The stored preview, only for the user who made it and before it expires; otherwise null. */
function atr_import_session_valid() {
    $s = $_SESSION['atr_import'] ?? null;
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    return is_array($s) && $uid > 0 && (int) ($s['uid'] ?? 0) === $uid && (int) ($s['expires'] ?? 0) >= time() && is_string($s['token'] ?? null) && $s['token'] !== '' && is_array($s['rows'] ?? null) ? $s : null;
}

/* ---------------------------------------------------------------- Prefill (pure) */
/* Onsite = every audit_cal_inventories row (Head Office activities live in audit_cal_daily_activities and never reach here);
 * H.O branch codes are skipped anyway. One line per visit date inside the Mon-Sun week, for the physical counter only. */
function atr_prefill_lines(array $invRows, $employeeId, $weekStart, array $ratesByBranch) {
    $weekEnd = atr_week_end($weekStart); $out = [];
    foreach ($invRows as $r) {
        $branch = strtoupper(trim((string) ($r['branch_code'] ?? '')));
        if ($branch === '' || in_array($branch, ['H.O', 'H.O.', 'HO', 'HEAD OFFICE'], true)) continue;
        if (!in_array(strtoupper(trim((string) ($r['branch_status'] ?? ''))), ['ACTIVE', 'OPEN'], true)) continue;
        if (!in_array((string) $employeeId, array_map('strval', $r['personnel_links']['physical'] ?? []), true)) continue;
        $start = (string) ($r['inventory_date'] ?? ''); if ($start === '') continue;
        $end = (string) ($r['inventory_end_date'] ?? '') ?: $start;
        $from = max($start, $weekStart); $to = min($end, $weekEnd);
        $rate = $ratesByBranch[$branch] ?? null;
        for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $out[] = ['visit_date' => $d, 'inventory_id' => (int) $r['id'], 'branch_code' => $branch,
                'company' => (string) (($r['company'] ?? '') ?: ($rate['company'] ?? '')), 'route_label' => (string) ($rate['route_label'] ?? 'H.O - ' . $branch),
                'rate_id' => $rate ? (int) $rate['id'] : null, 'adv_fare' => $rate ? (string) $rate['fare_amount'] : '0.00', 'adv_meal' => $rate ? (string) $rate['meal_amount'] : '0.00',
                'act_fare' => null, 'act_meal' => null, 'line_status' => 'VISITED', 'missing_rate' => $rate ? 0 : 1];
        }
    }
    usort($out, function ($a, $b) { return [$a['visit_date'], $a['branch_code']] <=> [$b['visit_date'], $b['branch_code']]; });
    return $out;
}

/* ---------------------------------------------------------------- Reads */
function atr_lines_for($conn, array $releaseIds) {
    if (!$releaseIds) return [];
    $in = implode(',', array_map('intval', $releaseIds)); $by = [];
    // schedule_changed: the source inventory moved, was cancelled or deleted after the line was made (spec heads-up 4).
    foreach (aper_query($conn, "SELECT l.*, (l.inventory_id IS NOT NULL AND (i.id IS NULL OR UPPER(TRIM(i.branch_status)) NOT IN ('ACTIVE','OPEN') OR i.inventory_date IS NULL OR l.visit_date NOT BETWEEN i.inventory_date AND COALESCE(i.inventory_end_date,i.inventory_date))) schedule_changed FROM audit_transpo_lines l LEFT JOIN audit_cal_inventories i ON i.id=l.inventory_id WHERE l.release_id IN ($in) ORDER BY l.visit_date, l.branch_code, l.id") as $l) $by[(int) $l['release_id']][] = $l;
    return $by;
}
function atr_files_for($conn, array $releaseIds) {
    if (!$releaseIds) return [];
    $in = implode(',', array_map('intval', $releaseIds)); $by = [];
    foreach (aper_query($conn, "SELECT id,release_id,line_id,kind,original_name,mime,size_bytes,uploaded_by,created_at FROM audit_transpo_files WHERE release_id IN ($in) ORDER BY id") as $f) $by[(int) $f['release_id']][] = $f;
    return $by;
}
function atr_attach(array $rows, array $lines, array $files) {
    foreach ($rows as &$r) { $id = (int) $r['id']; $r['lines'] = $lines[$id] ?? []; $r['files'] = $files[$id] ?? []; $r['totals'] = atr_totals($r['lines']); }
    return $rows;
}
/* Releases of one week, each with lines, files and totals (centavos). */
function atr_week($conn, $weekStart) {
    $rows = aper_query($conn, 'SELECT * FROM audit_transpo_releases WHERE week_start=? ORDER BY employee_name, id', [atr_week_start($weekStart)]);
    $ids = array_column($rows, 'id');
    return atr_attach($rows, atr_lines_for($conn, $ids), atr_files_for($conn, $ids));
}
function atr_weeks($conn, $limit = 26) {
    return aper_query($conn, 'SELECT week_start, week_end, COUNT(*) releases, SUM(status<>\'SETTLED\') open_releases FROM audit_transpo_releases GROUP BY week_start, week_end ORDER BY week_start DESC LIMIT ' . max(1, min(200, (int) $limit)));
}
function atr_release($conn, $id) {
    $rows = aper_query($conn, 'SELECT * FROM audit_transpo_releases WHERE id=?', [(int) $id]);
    if (!$rows) return null;
    return atr_attach($rows, atr_lines_for($conn, [(int) $id]), atr_files_for($conn, [(int) $id]))[0];
}
/* Staff read-only: own releases only, never Draft. */
function atr_staff_weeks($conn, $employeeId) {
    $rows = aper_query($conn, "SELECT * FROM audit_transpo_releases WHERE employee_id=? AND status<>'DRAFT' ORDER BY week_start DESC LIMIT 52", [(int) $employeeId]);
    $ids = array_column($rows, 'id');
    return atr_attach($rows, atr_lines_for($conn, $ids), atr_files_for($conn, $ids));
}

/* ---------------------------------------------------------------- Writes */
function atr_lock($conn, $id, array $allowed) {
    $row = aper_query($conn, 'SELECT * FROM audit_transpo_releases WHERE id=? FOR UPDATE', [(int) $id])[0] ?? null;
    if (!$row) throw new RuntimeException('Release not found.', 404);
    if (!in_array($row['status'], $allowed, true)) throw new RuntimeException('This release is ' . (atr_statuses()[$row['status']] ?? $row['status']) . ' and cannot be changed this way.', 409);
    return $row;
}
function atr_insert_line($conn, $releaseId, array $l, $by) {
    aper_query($conn, 'INSERT INTO audit_transpo_lines (release_id,visit_date,inventory_id,branch_code,company,route_label,rate_id,adv_fare,adv_meal,remarks,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [(int) $releaseId, $l['visit_date'], $l['inventory_id'], $l['branch_code'], mb_substr((string) $l['company'], 0, 190), mb_substr((string) $l['route_label'], 0, 120), $l['rate_id'], $l['adv_fare'], $l['adv_meal'], (string) ($l['remarks'] ?? ''), $by]);
}

/* Creates the Draft release (or adds new prefill lines to an existing Draft). Returns the release id. */
function atr_prepare($conn, $weekStart, $employeeId, array $actor) {
    $weekStart = atr_week_start($weekStart); $weekEnd = atr_week_end($weekStart);
    $emp = aper_query($conn, "SELECT id,employee_code,full_name FROM audit_directory WHERE id=? AND status='ACTIVE'", [(int) $employeeId])[0] ?? null;
    if (!$emp) throw new InvalidArgumentException('Choose an active audit employee.', 422);
    $rates = [];
    foreach (atr_rates($conn, true) as $r) $rates[strtoupper($r['branch_code'])] = $r;
    $inv = [];
    foreach (array_unique([(int) substr($weekStart, 0, 4), (int) substr($weekEnd, 0, 4)]) as $y) $inv = array_merge($inv, acal_load_rows($conn, $y));
    $lines = atr_prefill_lines($inv, (int) $emp['id'], $weekStart, $rates);
    return aper_tx($conn, function () use ($conn, $weekStart, $weekEnd, $emp, $lines, $actor) {
        $by = mb_substr((string) $actor['name'], 0, 160);
        $existing = aper_query($conn, 'SELECT id,status FROM audit_transpo_releases WHERE week_start=? AND employee_id=? FOR UPDATE', [$weekStart, (int) $emp['id']])[0] ?? null;
        if ($existing && $existing['status'] !== 'DRAFT') throw new RuntimeException('This employee already has a ' . strtolower(atr_statuses()[$existing['status']] ?? $existing['status']) . ' release for this week.', 409);
        if ($existing) $id = (int) $existing['id'];
        else {
            aper_query($conn, 'INSERT INTO audit_transpo_releases (week_start,week_end,employee_id,employee_code,employee_name,created_by) VALUES (?,?,?,?,?,?)', [$weekStart, $weekEnd, (int) $emp['id'], (string) $emp['employee_code'], (string) $emp['full_name'], $by]);
            $id = (int) mysqli_insert_id($conn);
        }
        $have = [];
        foreach (aper_query($conn, 'SELECT inventory_id,visit_date FROM audit_transpo_lines WHERE release_id=? AND inventory_id IS NOT NULL', [$id]) as $h) $have[$h['inventory_id'] . '|' . $h['visit_date']] = true;
        $added = 0;
        foreach ($lines as $l) if (!isset($have[$l['inventory_id'] . '|' . $l['visit_date']])) { atr_insert_line($conn, $id, $l, $by); $added++; }
        atr_log($conn, 'Release ' . $emp['employee_code'] . ' week ' . $weekStart . ' prepared: ' . $added . ' line(s) added', $id, $actor);
        return $id;
    });
}

/* Draft only: line_id 0 adds a manual line (unscheduled visit), otherwise edits the advance of that line. */
function atr_save_line($conn, array $post, array $actor) {
    $releaseId = (int) ($post['release_id'] ?? 0); $lineId = (int) ($post['line_id'] ?? 0);
    $fare = atr_cents($post['adv_fare'] ?? ''); $meal = atr_cents($post['adv_meal'] ?? '');
    $route = atr_text($post, 'route_label', 120); $remarks = atr_text($post, 'remarks', 255);
    $date = atr_date($post['visit_date'] ?? '', 'visit date');
    return aper_tx($conn, function () use ($conn, $releaseId, $lineId, $fare, $meal, $route, $remarks, $date, $post, $actor) {
        $rel = atr_lock($conn, $releaseId, ['DRAFT']);
        if ($date < $rel['week_start'] || $date > $rel['week_end']) throw new InvalidArgumentException('The visit date must be inside the week ' . $rel['week_start'] . ' to ' . $rel['week_end'] . '.', 422);
        $by = mb_substr((string) $actor['name'], 0, 160);
        if ($lineId > 0) {
            if (!aper_query($conn, 'SELECT id FROM audit_transpo_lines WHERE id=? AND release_id=? FOR UPDATE', [$lineId, $releaseId])) throw new RuntimeException('Line not found.', 404);
            aper_query($conn, 'UPDATE audit_transpo_lines SET visit_date=?,route_label=?,adv_fare=?,adv_meal=?,remarks=?,updated_by=? WHERE id=?', [$date, $route, atr_dec($fare), atr_dec($meal), $remarks, $by, $lineId]);
        } else {
            $branch = strtoupper(atr_text($post, 'branch_code', 30));
            $info = acal_branch_suggestions($conn)['branches'][$branch] ?? null;
            if ($branch === '' || $info === null) throw new InvalidArgumentException('Choose an existing branch code from the branch list.', 422);
            $rate = aper_query($conn, "SELECT id,company,route_label FROM audit_transpo_rates WHERE route_type='HO_BRANCH' AND branch_code=? AND active=1", [$branch])[0] ?? null;
            atr_insert_line($conn, $releaseId, ['visit_date' => $date, 'inventory_id' => null, 'branch_code' => $branch, 'company' => $info['company'] ?: ($rate['company'] ?? ''),
                'route_label' => $route !== '' ? $route : ($rate['route_label'] ?? 'H.O - ' . $branch), 'rate_id' => $rate['id'] ?? null, 'adv_fare' => atr_dec($fare), 'adv_meal' => atr_dec($meal), 'remarks' => $remarks], $by);
            $lineId = (int) mysqli_insert_id($conn);
        }
        atr_log($conn, 'Line #' . $lineId . ' ' . $date . ' advance ' . atr_dec($fare + $meal), $releaseId, $actor);
        return $lineId;
    });
}
function atr_remove_line($conn, $releaseId, $lineId, array $actor) {
    aper_tx($conn, function () use ($conn, $releaseId, $lineId, $actor) {
        atr_lock($conn, $releaseId, ['DRAFT']);
        $line = aper_query($conn, 'SELECT visit_date,branch_code FROM audit_transpo_lines WHERE id=? AND release_id=? FOR UPDATE', [(int) $lineId, (int) $releaseId])[0] ?? null;
        if (!$line) throw new RuntimeException('Line not found.', 404);
        aper_query($conn, 'DELETE FROM audit_transpo_lines WHERE id=?', [(int) $lineId]);
        atr_log($conn, 'Draft line #' . (int) $lineId . ' ' . $line['visit_date'] . ' ' . $line['branch_code'] . ' removed', $releaseId, $actor);
    });
}
function atr_mark_released($conn, $releaseId, $releasedAt, $receivedBy, array $actor) {
    $date = atr_date($releasedAt, 'release date');
    $receiver = is_string($receivedBy) ? mb_substr(trim($receivedBy), 0, 160) : '';
    if ($receiver === '') throw new InvalidArgumentException('Enter the name of the person who received the cash.', 422);
    aper_tx($conn, function () use ($conn, $releaseId, $date, $receiver, $actor) {
        atr_lock($conn, $releaseId, ['DRAFT']);
        if (!aper_query($conn, 'SELECT id FROM audit_transpo_lines WHERE release_id=? LIMIT 1', [(int) $releaseId])) throw new RuntimeException('Add at least one line before releasing.', 422);
        aper_query($conn, "UPDATE audit_transpo_releases SET status='RELEASED',released_at=?,released_by=?,received_by_name=? WHERE id=?", [$date, mb_substr((string) $actor['name'], 0, 160), $receiver, (int) $releaseId]);
        atr_log($conn, 'Released ' . $date . ', received by ' . $receiver, $releaseId, $actor);
    });
}
/* Released only. $lines = [line_id => [act_fare, act_meal, actual_route, line_status, remarks]]; empty amount = not entered yet. */
function atr_save_actuals($conn, $releaseId, $lines, array $actor) {
    if (!is_array($lines) || !$lines) throw new InvalidArgumentException('Nothing to save.', 422);
    $statuses = atr_line_statuses(); $clean = [];
    foreach ($lines as $lineId => $in) {
        if (!is_array($in) || !ctype_digit((string) $lineId)) throw new InvalidArgumentException('Invalid liquidation line.', 422);
        $status = (string) ($in['line_status'] ?? 'VISITED');
        if (!isset($statuses[$status])) throw new InvalidArgumentException('Choose a valid line status.', 422);
        $zero = in_array($status, ['ABSENT', 'CANCELLED_BEFORE'], true);
        $amt = function ($k) use ($in, $zero) { $v = is_string($in[$k] ?? null) ? trim($in[$k]) : ''; return $zero ? '0.00' : ($v === '' ? null : atr_dec(atr_cents($v))); };
        $clean[(int) $lineId] = [$amt('act_fare'), $amt('act_meal'), atr_text($in, 'actual_route', 190), $status, atr_text($in, 'remarks', 255)];
    }
    aper_tx($conn, function () use ($conn, $releaseId, $clean, $actor) {
        atr_lock($conn, $releaseId, ['RELEASED']);
        $by = mb_substr((string) $actor['name'], 0, 160);
        foreach ($clean as $lineId => $v) {
            if (!aper_query($conn, 'SELECT id FROM audit_transpo_lines WHERE id=? AND release_id=? FOR UPDATE', [$lineId, (int) $releaseId])) throw new RuntimeException('Line not found.', 404);
            aper_query($conn, 'UPDATE audit_transpo_lines SET act_fare=?,act_meal=?,actual_route=?,line_status=?,remarks=?,updated_by=? WHERE id=?', array_merge($v, [$by, $lineId]));
        }
        $t = atr_totals(aper_query($conn, 'SELECT * FROM audit_transpo_lines WHERE release_id=?', [(int) $releaseId]));
        atr_log($conn, 'Liquidation saved: actual ' . atr_dec($t['actual']) . ' of advance ' . atr_dec($t['advance']), $releaseId, $actor);
    });
}
function atr_mark_liquidated($conn, $releaseId, array $actor) {
    aper_tx($conn, function () use ($conn, $releaseId, $actor) {
        atr_lock($conn, $releaseId, ['RELEASED']);
        $kinds = array_column(aper_query($conn, 'SELECT DISTINCT kind FROM audit_transpo_files WHERE release_id=?', [(int) $releaseId]), 'kind');
        if (!in_array('RECEIPT', $kinds, true) || !in_array('DTR', $kinds, true)) throw new RuntimeException('Upload at least one receipt and one DTR before marking this release liquidated.', 422);
        $lines = aper_query($conn, 'SELECT * FROM audit_transpo_lines WHERE release_id=?', [(int) $releaseId]);
        foreach ($lines as $l) if (!in_array($l['line_status'], ['ABSENT', 'CANCELLED_BEFORE'], true) && ($l['act_fare'] === null || $l['act_meal'] === null)) throw new RuntimeException('Enter the actual fare and meal of every visited line first (' . $l['visit_date'] . ' ' . $l['branch_code'] . ').', 422);
        aper_query($conn, "UPDATE audit_transpo_releases SET status='LIQUIDATED',liquidated_at=NOW() WHERE id=?", [(int) $releaseId]);
        $t = atr_totals($lines);
        atr_log($conn, 'Liquidated: advance ' . atr_dec($t['advance']) . ', actual ' . atr_dec($t['actual']) . ', ' . $t['kind'] . ' ' . atr_dec(abs($t['balance'])), $releaseId, $actor);
    });
}
function atr_mark_settled($conn, $releaseId, $settledAt, array $actor) {
    $date = atr_date($settledAt, 'settlement date');
    aper_tx($conn, function () use ($conn, $releaseId, $date, $actor) {
        atr_lock($conn, $releaseId, ['LIQUIDATED']);
        aper_query($conn, "UPDATE audit_transpo_releases SET status='SETTLED',settled_at=?,settled_by=? WHERE id=?", [$date, mb_substr((string) $actor['name'], 0, 160), (int) $releaseId]);
        atr_log($conn, 'Settled ' . $date, $releaseId, $actor);
    });
}
/* Admin only, reason required: LIQUIDATED or SETTLED goes back to RELEASED so actuals and files can be corrected. */
function atr_reopen($conn, $releaseId, $reason, array $actor) {
    if (!ordesk_is_admin()) throw new RuntimeException('Only a System Admin can reopen a release.', 403);
    $reason = is_string($reason) ? mb_substr(trim($reason), 0, 200) : '';
    if ($reason === '') throw new InvalidArgumentException('Enter the reason for reopening.', 422);
    aper_tx($conn, function () use ($conn, $releaseId, $reason, $actor) {
        $rel = atr_lock($conn, $releaseId, ['LIQUIDATED', 'SETTLED']);
        aper_query($conn, "UPDATE audit_transpo_releases SET status='RELEASED',liquidated_at=NULL,settled_at=NULL,settled_by=NULL WHERE id=?", [(int) $releaseId]);
        atr_log($conn, 'Reopened from ' . $rel['status'] . '. Reason: ' . $reason, $releaseId, $actor);
    });
}

/* ---------------------------------------------------------------- Files */
/* JPG/PNG/PDF at the shared upload limit, private folder, random stored name. Allowed while RELEASED or LIQUIDATED. */
function atr_save_file($conn, $releaseId, $lineId, $kind, $fileField, array $actor) {
    if (!isset(atr_file_kinds()[$kind])) throw new InvalidArgumentException('Choose receipt, DTR or signed release sheet.', 422);
    $f = $_FILES[$fileField] ?? null;
    if (!is_array($f) || !is_string($f['name'] ?? null)) throw new InvalidArgumentException('Select a JPG, PNG or PDF file.', 422);
    $info = ordesk_validate_uploaded_file($f['tmp_name'], $f['name'], $f['size'], $f['error'], 'Transpo file');
    if (!$info) throw new InvalidArgumentException('Select a JPG, PNG or PDF file.', 422);
    $ext = strtolower($info['extension']);
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) throw new InvalidArgumentException('Only JPG, PNG or PDF files are accepted.', 422);
    $mime = (string) ($info['mime'] ?? '') ?: ($ext === 'pdf' ? 'application/pdf' : ($ext === 'png' ? 'image/png' : 'image/jpeg'));
    ordesk_ensure_upload_dir(ATR_UPLOAD_DIR);
    $stored = 'ATR-' . date('YmdHis') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    $target = ATR_UPLOAD_DIR . '/' . $stored;
    return aper_tx($conn, function () use ($conn, $releaseId, $lineId, $kind, $f, $info, $mime, $stored, $target, $actor) {
        atr_lock($conn, $releaseId, ['RELEASED', 'LIQUIDATED']);
        $lineId = (int) $lineId ?: null;
        if ($lineId && !aper_query($conn, 'SELECT id FROM audit_transpo_lines WHERE id=? AND release_id=?', [$lineId, (int) $releaseId])) throw new RuntimeException('Line not found.', 404);
        if (!move_uploaded_file($f['tmp_name'], $target)) throw new RuntimeException('Unable to save the file.');
        try {
            aper_query($conn, 'INSERT INTO audit_transpo_files (release_id,line_id,kind,original_name,stored_name,mime,size_bytes,uploaded_by) VALUES (?,?,?,?,?,?,?,?)',
                [(int) $releaseId, $lineId, $kind, mb_substr((string) $info['original_name'], 0, 255), $stored, $mime, (int) $info['size'], mb_substr((string) $actor['name'], 0, 160)]);
        } catch (Throwable $e) { @unlink($target); throw $e; }
        $id = (int) mysqli_insert_id($conn);
        atr_log($conn, atr_file_kinds()[$kind] . ' uploaded: ' . mb_substr((string) $info['original_name'], 0, 120), $releaseId, $actor);
        return $id;
    });
}
/* $canManage = TC/admin (any file). Otherwise only files of $employeeId's own non-draft release. Returns false = send 404. */
function atr_send_file($conn, $fileId, $canManage, $employeeId) {
    $file = aper_query($conn, 'SELECT f.*, r.employee_id, r.status FROM audit_transpo_files f JOIN audit_transpo_releases r ON r.id=f.release_id WHERE f.id=?', [(int) $fileId])[0] ?? null;
    if (!$file) return false;
    if (!$canManage && (!(int) $employeeId || (int) $file['employee_id'] !== (int) $employeeId || $file['status'] === 'DRAFT')) return false;
    if (!preg_match('/^ATR-[0-9]{14}-[0-9a-f]{16}\.(jpg|jpeg|png|pdf)$/', (string) $file['stored_name'])) return false;
    $path = ATR_UPLOAD_DIR . '/' . $file['stored_name'];
    if (!is_file($path)) return false;
    $pdf = str_ends_with((string) $file['stored_name'], '.pdf');
    $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) $file['original_name']) ?: 'transpo-file';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . ($pdf ? 'application/pdf' : (str_ends_with($file['stored_name'], '.png') ? 'image/png' : 'image/jpeg')));
    header('Content-Disposition: ' . ($pdf ? 'attachment' : 'inline') . '; filename="' . $name . '"');
    header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    return true;
}

/* ---------------------------------------------------------------- Export */
/* Releases whose week starts inside [from, to]. Summary: one row per release, one actual column per company, TOTAL = actual.
 * Detail: one row per line. Same centavo math as the tab (atr_totals). */
function atr_export_rows($conn, $from, $to) {
    $from = atr_week_start($from); $to = atr_date($to, 'end date');
    if ($to < $from) throw new InvalidArgumentException('The end date is before the start date.', 422);
    $rels = aper_query($conn, 'SELECT * FROM audit_transpo_releases WHERE week_start BETWEEN ? AND ? ORDER BY week_start, employee_name, id', [$from, $to]);
    $lines = atr_lines_for($conn, array_column($rels, 'id'));
    $companies = [];
    foreach ($lines as $set) foreach ($set as $l) $companies[($l['company'] !== '' ? $l['company'] : $l['branch_code'])] = true;
    ksort($companies); $companies = array_keys($companies);
    $summary = []; $detail = []; $labels = ['RETURN' => 'Return', 'ADDITIONAL' => 'Additional', 'EVEN' => 'Even'];
    foreach ($rels as $r) {
        $set = $lines[(int) $r['id']] ?? []; $byCo = array_fill_keys($companies, 0);
        foreach ($set as $l) {
            [$adv, $act] = atr_line_cents($l);
            $byCo[$l['company'] !== '' ? $l['company'] : $l['branch_code']] += $act;
            $bal = $act - $adv;
            $detail[] = [$l['visit_date'], $r['employee_code'] . ' ' . $r['employee_name'], $l['branch_code'], $l['route_label'], atr_dec($adv), atr_dec($act), ($bal < 0 ? 'Return ' : ($bal > 0 ? 'Additional ' : '')) . atr_dec(abs($bal))];
        }
        $t = atr_totals($set);
        $summary[] = array_merge([date('M j', strtotime($r['week_start'])) . ' - ' . date('M j, Y', strtotime($r['week_end'])), $r['employee_code'], $r['employee_name'], atr_statuses()[$r['status']] ?? $r['status']],
            array_map('atr_dec', array_values($byCo)), [atr_dec($t['actual']), atr_dec($t['advance']), $labels[$t['kind']] . ' ' . atr_dec(abs($t['balance']))]);
    }
    return ['summary_headers' => array_merge(['DATE COVERED', 'Employee code', 'Employee name', 'Status'], $companies, ['TOTAL', 'Advance', 'Return / Additional']), 'summary' => $summary,
        'detail_headers' => ['Date', 'Employee', 'Branch', 'Route', 'Advance', 'Actual', 'Return / Additional'], 'detail' => $detail, 'from' => $from, 'to' => $to];
}
