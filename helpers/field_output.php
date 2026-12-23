<?php
/* V2.1081 MIS Calendar: schedule "Output" (Done/Pending + text + up to 10 photos) and the TC-managed location list.
 * Profile flag 'output' only (MIS); Audit and Admin keep their report flows. Needs migrations/V2_1081_mis_output.sql. */
require_once __DIR__ . '/field_calendar_profile.php';

const FO_MAX_PHOTOS = 10;

function fo_on() { return !empty(fcal_profile()['output']); }
function fo_t($name) { return str_replace('daily_reports', $name, fcal_t('daily_reports')); }

function fo_ready($conn) {
    if (!fo_on()) return false;
    static $ready = null;
    if ($ready === null) $ready = (int)(aper_query($conn, "SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".fo_t('outputs')."','".fo_t('output_photos')."') AND ENGINE='InnoDB'")[0]['n'] ?? 0) === 2;
    return $ready;
}

/* System Admin, TC and Manager see every output of a schedule (and may reopen). */
function fo_viewer() { return ordesk_is_admin() || afd_viewer(); }

function fo_require($conn, $key) {
    if (!fo_on()) af_error('Unknown action.');
    if (!fo_ready($conn)) af_error('Output is not set up yet. Ask an administrator to apply the V2.1081 SQL.', 503);
    if (!preg_match('/^(visit:\d{1,10}|daily:(native:)?\d{1,12})$/', $key)) af_error('Invalid schedule.');
}

/* The schedule as seen by one assigned person, or null when they are not on it (or the visit is cancelled). */
function fo_activity($conn, $key, $date, $employee) {
    if (preg_match('/^visit:(\d+)$/', $key, $m)) {
        $r = aper_query($conn, 'SELECT i.* FROM '.fcal_t('inventories').' i JOIN '.fcal_t('personnel_assignments').' a ON a.inventory_id=i.id WHERE i.id=? AND a.employee_id=? LIMIT 1', [(int)$m[1], $employee])[0] ?? null;
        if (!$r || !in_array(strtoupper(trim((string)$r['branch_status'])), ['ACTIVE', 'OPEN'], true)) return null;
        return ['date' => (string)$r['inventory_date'], 'visit' => $r];
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$date);
    if (!$d || $d->format('Y-m-d') !== $date) return null;
    foreach (acd_own_rows($conn, $employee, $date, $d->modify('+1 day')->format('Y-m-d')) as $row)
        if ($row['id'] === $key) return ['date' => $date, 'visit' => null];
    return null;
}

/* Done locks after the day it was submitted; Pending stays open; a TC reopen unlocks. */
function fo_locked(array $row, $today = null) {
    return $row['status'] === 'DONE' && $row['reopened_at'] === null && substr((string)$row['done_at'], 0, 10) < ($today ?: date('Y-m-d'));
}

function fo_when($value) {
    $t = strtotime((string)$value);
    return date(date('Y-m-d', $t) === date('Y-m-d') ? 'g:i A' : 'M j, g:i A', $t);
}

function fo_view($conn, $key, $date) {
    fo_require($conn, $key);
    $person = af_identity($conn);
    $me = (int)($person['id'] ?? 0);
    $viewer = fo_viewer();
    $own = $me ? fo_activity($conn, $key, $date, $me) : null;
    if (!$own && !$viewer) af_error('This schedule is not assigned to your account.', 404);
    $rows = aper_query($conn, 'SELECT id,employee_id,employee_name,status,remarks,submitted_at,done_at,reopened_at FROM '.fo_t('outputs').' WHERE activity_key=?' . ($viewer ? '' : ' AND employee_id=?') . ' ORDER BY id LIMIT 50', $viewer ? [$key] : [$key, $me]);
    $photos = [];
    if ($rows) foreach (aper_query($conn, 'SELECT id,output_id FROM '.fo_t('output_photos').' WHERE output_id IN ('.implode(',', array_map(fn($r) => (int)$r['id'], $rows)).') ORDER BY id') as $p)
        $photos[(int)$p['output_id']][] = ['id' => (int)$p['id'], 'url' => fcal_profile()['api_route'].'?action=output_photo&id='.(int)$p['id']];
    $manage = ordesk_can_manage_module(fcal_profile()['module']);
    $tc = $manage && $viewer; // TC or manager (mockup MISO-6)
    $hasMine = false; $out = [];
    foreach ($rows as $r) {
        $mine = $me && (int)$r['employee_id'] === $me;
        if ($mine) $hasMine = true;
        $locked = fo_locked($r);
        $out[] = ['id' => (int)$r['id'], 'name' => $r['employee_name'], 'mine' => $mine, 'status' => $r['status'], 'remarks' => $r['remarks'],
            'submitted' => fo_when($r['submitted_at']), 'locked' => $locked, 'reopened' => $r['reopened_at'] !== null,
            'can_edit' => $mine && $own && $manage && !$locked, 'can_reopen' => $tc && $r['status'] === 'DONE' && $r['reopened_at'] === null,
            'photos' => $photos[(int)$r['id']] ?? []];
    }
    // Reports sent before V2.1081 stay readable (daily/Head Office only; on-site ones stay in the report section).
    $legacy = [];
    if (strncmp($key, 'daily:', 6) === 0) foreach (aper_query($conn, 'SELECT id,employee_name,remarks,created_at,(picture_data IS NOT NULL) has_picture FROM '.fcal_t('daily_reports').' WHERE activity_key=?' . ($viewer ? '' : ' AND employee_id=?') . ' ORDER BY id LIMIT 20', $viewer ? [$key] : [$key, $me]) as $r)
        $legacy[] = ['name' => $r['employee_name'], 'remarks' => $r['remarks'], 'submitted' => fo_when($r['created_at']), 'url' => $r['has_picture'] ? fcal_profile()['api_route'].'?action=daily_picture&id='.(int)$r['id'] : null];
    $open = $own && $manage && !$hasMine;
    $started = $own && $own['date'] !== '' && $own['date'] <= date('Y-m-d');
    return ['outputs' => $out, 'can_add' => $open && $started, 'future' => $open && !$started, 'max' => FO_MAX_PHOTOS, 'legacy' => $legacy];
}

function fo_save($conn, array $post, array $files) {
    if (!ordesk_can_manage_module(fcal_profile()['module'])) af_error('Your account has view-only access.', 403);
    $key = (string)($post['key'] ?? '');
    fo_require($conn, $key);
    $status = (string)($post['status'] ?? '');
    if (!in_array($status, ['DONE', 'PENDING'], true)) af_error('Choose Done or Pending.');
    $remarks = trim(str_replace(["\r\n", "\r"], "\n", (string)($post['remarks'] ?? '')));
    if ($remarks === '' || mb_strlen($remarks) > 4000) af_error('Write what was done (up to 4,000 characters).');
    $keep = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($post['keep'] ?? ''))))));
    $new = [];
    $input = $files['pictures'] ?? null;
    if ($input && is_array($input['name'] ?? null)) {
        if (count($input['name']) > FO_MAX_PHOTOS) af_error('Up to ' . FO_MAX_PHOTOS . ' photos only.');
        foreach (array_keys($input['name']) as $i) {
            $file = []; foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $f) $file[$f] = $input[$f][$i] ?? null;
            $new[] = af_read_picture($file, true);
        }
    }
    return aper_tx($conn, function () use ($conn, $post, $key, $status, $remarks, $keep, $new) {
        $person = af_identity($conn, true);
        $me = (int)($person['id'] ?? 0);
        $act = $me ? fo_activity($conn, $key, (string)($post['date'] ?? ''), $me) : null;
        if (!$act) af_error('This schedule is not assigned to your account.', 404);
        if ($act['date'] === '' || $act['date'] > date('Y-m-d')) af_error('You can add the output on the schedule date.', 409);
        $row = aper_query($conn, 'SELECT * FROM '.fo_t('outputs').' WHERE activity_key=? AND employee_id=? FOR UPDATE', [$key, $me])[0] ?? null;
        if ($row && fo_locked($row)) af_error('This output is locked. Ask your Team Coordinator to reopen it.', 409);
        $now = date('Y-m-d H:i:s');
        $done = $status === 'DONE' ? $now : null;
        $effective = (int)$_SESSION['user_id'];
        $actor = (int)(ordesk_admin_actor_id() ?: $effective);
        $kept = [];
        if ($row) {
            $id = (int)$row['id'];
            aper_query($conn, 'UPDATE '.fo_t('outputs').' SET status=?,remarks=?,submitted_at=?,done_at=?,reopened_at=NULL,reopened_by=NULL,actor_user_id=?,effective_user_id=? WHERE id=?', [$status, $remarks, $now, $done, $actor, $effective, $id]);
            foreach (aper_query($conn, 'SELECT id FROM '.fo_t('output_photos').' WHERE output_id=?', [$id]) as $p) {
                if (in_array((int)$p['id'], $keep, true)) $kept[] = (int)$p['id'];
                else aper_query($conn, 'DELETE FROM '.fo_t('output_photos').' WHERE id=?', [(int)$p['id']]);
            }
        } else {
            aper_query($conn, 'INSERT INTO '.fo_t('outputs').' (activity_key,activity_date,employee_id,employee_name,status,remarks,submitted_at,done_at,actor_user_id,effective_user_id) VALUES (?,?,?,?,?,?,?,?,?,?)', [$key, $act['date'], $me, (string)$person['full_name'], $status, $remarks, $now, $done, $actor, $effective]);
            $id = (int)mysqli_insert_id($conn);
        }
        if (count($kept) + count($new) > FO_MAX_PHOTOS) af_error('Up to ' . FO_MAX_PHOTOS . ' photos only.');
        foreach ($new as [$data, $mime]) aper_query($conn, 'INSERT INTO '.fo_t('output_photos').' (output_id,picture_mime,picture_data) VALUES (?,?,?)', [$id, $mime, $data]);
        if ($done && $act['visit']) af_stamp_report_submitted($conn, (int)$act['visit']['id'], $act['visit'], $effective, (string)$person['full_name']);
        return ['saved' => true];
    });
}

function fo_photo($conn, $id) {
    if (!fo_ready($conn)) af_error('Picture not found.', 404);
    $r = aper_query($conn, 'SELECT o.employee_id,p.picture_mime,p.picture_data FROM '.fo_t('output_photos').' p JOIN '.fo_t('outputs').' o ON o.id=p.output_id WHERE p.id=?', [$id])[0] ?? null;
    $me = af_identity($conn);
    if (!$r || (!fo_viewer() && (int)($me['id'] ?? 0) !== (int)$r['employee_id'])) af_error('Picture not found.', 404);
    header('Content-Type: ' . $r['picture_mime']);
    header('Content-Disposition: inline');
    header('X-Content-Type-Options: nosniff');
    echo $r['picture_data'];
}

function fo_reopen($conn, array $post) {
    if (!fo_ready($conn)) af_error('Unknown action.');
    if (!fo_viewer() || !ordesk_can_manage_module(fcal_profile()['module'])) af_error('Only a Team Coordinator or Manager can reopen an output.', 403);
    $id = filter_var($post['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) af_error('Invalid output.');
    return aper_tx($conn, function () use ($conn, $id) {
        $r = aper_query($conn, 'SELECT status,reopened_at FROM '.fo_t('outputs').' WHERE id=? FOR UPDATE', [$id])[0] ?? null;
        if (!$r) af_error('Output not found.', 404);
        if ($r['status'] !== 'DONE' || $r['reopened_at'] !== null) af_error('This output is already open.', 409);
        aper_query($conn, 'UPDATE '.fo_t('outputs').' SET reopened_at=?, reopened_by=? WHERE id=?', [date('Y-m-d H:i:s'), (int)$_SESSION['user_id'], $id]);
        return ['reopened' => true];
    });
}

/* Only for the System Admin / TC permanent deletes, mirroring how reports are purged. Photos cascade. */
function fo_purge($conn, array $keys) {
    if (!$keys || !fo_ready($conn)) return 0;
    $in = implode(',', array_fill(0, count($keys), '?'));
    $n = (int)aper_query($conn, 'SELECT COUNT(*) n FROM '.fo_t('outputs')." WHERE activity_key IN ($in)", $keys)[0]['n'];
    if ($n) aper_query($conn, 'DELETE FROM '.fo_t('outputs')." WHERE activity_key IN ($in)", $keys);
    return $n;
}

/* Inventory ids that have an output (so an import never replaces or orphans them). */
function fo_visit_ids($conn) {
    if (!fo_ready($conn)) return [];
    return array_map(fn($r) => (int)substr($r['activity_key'], 6), aper_query($conn, 'SELECT DISTINCT activity_key FROM '.fo_t('outputs')." WHERE activity_key LIKE 'visit:%'"));
}

function fo_visit_done($conn, $id) {
    return fo_ready($conn) && (bool)aper_query($conn, 'SELECT id FROM '.fo_t('outputs')." WHERE activity_key=? AND status='DONE' LIMIT 1", ['visit:' . (int)$id]);
}

/* ---------- locations: stored in the MIS master list (list_key LOCATION). active=0 hides a name from the MIS picker only. ---------- */
function fo_locations($conn) {
    if (!fo_on()) return [];
    try { return aper_query($conn, 'SELECT label,active FROM '.fcal_t('master_items')." WHERE list_key='LOCATION' ORDER BY label"); }
    catch (Throwable $e) { return []; }
}

function fo_location_name($value) { return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)$value))); }

function fo_location_save($conn, $op, $value, $by) {
    if (!fo_on() || !in_array($op, ['add', 'remove', 'restore'], true)) throw new RuntimeException('Unknown action.', 422);
    $name = fo_location_name($value);
    if ($name === '' || mb_strlen($name) > 30) throw new RuntimeException('Enter a location name of up to 30 characters.', 422);
    aper_query($conn, 'INSERT INTO '.fcal_t('master_items')." (list_key,code,label,active,sort,updated_by) VALUES ('LOCATION',?,?,?,0,?) ON DUPLICATE KEY UPDATE active=VALUES(active),updated_by=VALUES(updated_by)",
        ['L' . strtoupper(substr(sha1($name), 0, 11)), $name, $op === 'remove' ? 0 : 1, mb_substr((string)$by, 0, 160)]);
    return $name;
}
