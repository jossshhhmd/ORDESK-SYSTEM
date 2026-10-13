<?php
/* V2.594: Automatic, bounded preparation of the period summaries (no manual Prepare after imports). */
// Rules kept from V2.464/V2.471: preparation uses arm_dims_prepare (verified, revision-bound, locked);
// stale totals are never shown; no Adjustment record is changed. This file only decides WHEN to prepare.

const ARM_AUTO_MAX_ATTEMPTS = 3;
const ARM_AUTO_COOLDOWN_SECONDS = 60;

function arm_auto_state_ready($conn)
{
    static $ready = [];
    $key = spl_object_id($conn);
    if (array_key_exists($key, $ready)) return $ready[$key];
    $ready[$key] = false;
    try {
        $probe = @mysqli_query($conn, 'SELECT report_year FROM audit_adjustment_prepare_state LIMIT 0');
        if ($probe) {
            mysqli_free_result($probe);
            return $ready[$key] = true;
        }
        $ready[$key] = (bool) mysqli_query($conn, "CREATE TABLE IF NOT EXISTS audit_adjustment_prepare_state (
            report_year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
            revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            last_error VARCHAR(255) NULL,
            last_attempt_at DATETIME NULL,
            last_success_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
        error_log('[ORDESK V2.594] Prepare state storage unavailable.');
    }
    return $ready[$key];
}

// Attempts only count for the current data revision; a new import starts again from zero.
function arm_auto_state($conn, $year, $revision)
{
    $state = ['attempts' => 0, 'last_error' => '', 'seconds_since_attempt' => null];
    try {
        $result = mysqli_query($conn, 'SELECT revision,attempts,last_error,TIMESTAMPDIFF(SECOND,last_attempt_at,NOW()) AS seconds
            FROM audit_adjustment_prepare_state WHERE report_year=' . intval($year) . ' LIMIT 1');
        if (!$result) return $state;
        $row = mysqli_fetch_assoc($result);
        mysqli_free_result($result);
        if ($row && (string) $row['revision'] === (string) $revision) {
            $state['attempts'] = intval($row['attempts']);
            $state['last_error'] = (string) ($row['last_error'] ?? '');
            $state['seconds_since_attempt'] = $row['seconds'] === null ? null : intval($row['seconds']);
        }
    } catch (Throwable $e) {
        // Unknown state behaves like a fresh start.
    }
    return $state;
}

function arm_auto_state_save($conn, $year, $revision, $attempts, $error, $success)
{
    $sql = 'INSERT INTO audit_adjustment_prepare_state (report_year,revision,attempts,last_error,last_attempt_at,last_success_at)
        VALUES (' . intval($year) . ',' . arm_q($conn, (string) $revision) . ',' . intval($attempts) . ',' . arm_q($conn, mb_substr((string) $error, 0, 250))
        . ',NOW(),' . ($success ? 'NOW()' : 'NULL') . ')
        ON DUPLICATE KEY UPDATE revision=VALUES(revision),attempts=VALUES(attempts),last_error=VALUES(last_error),
            last_attempt_at=VALUES(last_attempt_at),last_success_at=IF(' . ($success ? '1' : '0') . '=1,VALUES(last_success_at),last_success_at)';
    try { mysqli_query($conn, $sql); } catch (Throwable $e) { error_log('[ORDESK V2.594] Prepare state not saved.'); }
}

function arm_auto_report_years($conn)
{
    $years = [];
    try {
        $result = mysqli_query($conn, 'SELECT DISTINCT report_year FROM audit_adjustment_records WHERE report_year BETWEEN 2000 AND 2100 ORDER BY report_year');
        if ($result) {
            while (($row = mysqli_fetch_assoc($result)) !== null && $row !== false) $years[] = intval($row['report_year']);
            mysqli_free_result($result);
        }
    } catch (Throwable $e) {
        error_log('[ORDESK V2.594] Report years unavailable.');
    }
    return $years;
}

// Years among $years whose current verified summary is missing (same read the dashboard uses).
function arm_auto_unprepared_years($conn, $catalog, $years)
{
    $missing = [];
    foreach ($years as $year) {
        $year = intval($year);
        if ($year >= 2000 && $year <= 2100 && arm_dims_read($conn, $year, $catalog, false, 2) === null) $missing[] = $year;
    }
    return $missing;
}

// Dashboard decision: show "being refreshed" instead of a heavy live scan for every user.
// Returns ['defer'=>bool,'failed'=>[year=>message],'years'=>[missing years]]. Any doubt means "do not defer".
function arm_auto_dashboard_state($conn, $catalog, $years)
{
    $out = ['defer' => false, 'failed' => [], 'years' => []];
    // Escape hatches: ?prepare=skip for one request, the constant to turn the whole gate off.
    if ((($_GET['prepare'] ?? '') === 'skip')
        || (defined('ORDESK_DISABLE_AUTO_PREPARE') && ORDESK_DISABLE_AUTO_PREPARE)) return $out;
    try {
        if (!arm_perf_ready($conn) || !arm_auto_state_ready($conn)) return $out;
        $revision = arm_perf_revision($conn);
        if ($revision === null) return $out;
        $missing = arm_auto_unprepared_years($conn, $catalog, $years);
        foreach ($missing as $year) {
            $state = arm_auto_state($conn, $year, $revision);
            if ($state['attempts'] >= ARM_AUTO_MAX_ATTEMPTS) $out['failed'][$year] = $state['last_error'];
            else { $out['defer'] = true; $out['years'][] = $year; }
        }
    } catch (Throwable $e) {
        error_log('[ORDESK V2.594] Auto-prepare state check failed.');
        return ['defer' => false, 'failed' => [], 'years' => []];
    }
    return $out;
}

// One bounded step: prepares at most ONE year per call. Status: ready, prepared, working, waiting, cooldown, failed, unavailable.
function arm_auto_prepare_step($conn, $catalog, $years = null, $force = false)
{
    if (!arm_perf_ready($conn) || !arm_auto_state_ready($conn)) return ['status' => 'unavailable', 'message' => 'Summary storage is unavailable.'];
    $active = arm_perf_active_inventory_batches($conn);
    $revision = arm_perf_revision($conn);
    if ($revision === null) return ['status' => 'unavailable', 'message' => 'Summary revision is unavailable.'];
    // V2.594: Wait for a committing import, but never forever. Row 0 remembers when this wait started for
    // the current data revision; a batch stuck as COMMITTING for 90 seconds without any data change is ignored.
    if (!$force && ($active === null || $active)) {
        $batches = [];
        foreach ((array) $active as $batch) $batches[] = '#' . intval($batch['id']) . ' ' . (string) $batch['status'];
        $info = $active === null ? 'Import status could not be read.' : 'Import batch ' . implode(', ', $batches) . ' is committing.';
        $wait = arm_auto_state($conn, 0, $revision);
        if ($wait['seconds_since_attempt'] === null) {
            arm_auto_state_save($conn, 0, $revision, 1, 'Waiting for import.', false);
            return ['status' => 'waiting', 'message' => $info];
        }
        if ($wait['seconds_since_attempt'] < 90) return ['status' => 'waiting', 'message' => $info];
    }
    $candidates = $years === null ? arm_auto_report_years($conn) : array_values(array_unique(array_map('intval', $years)));
    $failed = [];
    foreach (arm_auto_unprepared_years($conn, $catalog, $candidates) as $year) {
        $state = arm_auto_state($conn, $year, $revision);
        if ($state['attempts'] >= ARM_AUTO_MAX_ATTEMPTS) { $failed[$year] = $state['last_error']; continue; }
        if ($state['seconds_since_attempt'] !== null && $state['seconds_since_attempt'] < ARM_AUTO_COOLDOWN_SECONDS) {
            return ['status' => 'cooldown', 'year' => $year, 'retry_after' => ARM_AUTO_COOLDOWN_SECONDS - $state['seconds_since_attempt']];
        }
        // Count the attempt first so a timeout or crash cannot loop forever.
        arm_auto_state_save($conn, $year, $revision, $state['attempts'] + 1, 'Preparation started and did not finish.', false);
        @set_time_limit(180);
        try {
            $result = arm_dims_prepare($conn, $year, $catalog);
            arm_auto_state_save($conn, $year, $revision, 0, '', true);
            return ['status' => 'prepared', 'year' => $year, 'records' => intval($result['records'] ?? 0)];
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Another preparation is running') !== false) {
                arm_auto_state_save($conn, $year, $revision, $state['attempts'], $state['last_error'], false);
                return ['status' => 'working', 'year' => $year, 'message' => 'Another preparation is running.'];
            }
            error_log('[ORDESK V2.594] Auto-prepare failed for ' . $year . ': ' . $e->getMessage());
            arm_auto_state_save($conn, $year, $revision, $state['attempts'] + 1, $e->getMessage(), false);
            return ['status' => 'failed', 'year' => $year, 'message' => 'Preparation did not finish. It will retry automatically.'];
        }
    }
    if ($failed) return ['status' => 'failed', 'failed' => $failed, 'message' => 'Preparation failed repeatedly. System Admin: use Dashboard Setup.'];
    return ['status' => 'ready'];
}

// ---- Load management for the live (unprepared) report path ----

// At most two heavy live reports run at the same time on the whole database; others wait politely.
function arm_auto_live_slot($conn)
{
    static $held = null;
    if ($held !== null) return true;
    try {
        $database = arm_rows($conn, 'SELECT DATABASE() db')[0]['db'] ?? 'default';
        foreach ([1, 2] as $slot) {
            $name = 'arm_live_' . $slot . '_' . sha1((string) $database);
            $result = mysqli_query($conn, 'SELECT GET_LOCK(' . arm_q($conn, $name) . ',0) acquired');
            $row = $result ? mysqli_fetch_assoc($result) : [];
            if ($result) mysqli_free_result($result);
            if (intval($row['acquired'] ?? 0) === 1) {
                $held = $name;
                register_shutdown_function(function () use ($conn, $name) {
                    try { mysqli_query($conn, 'SELECT RELEASE_LOCK(' . arm_q($conn, $name) . ')'); } catch (Throwable $e) { /* connection already closed */ }
                });
                return true;
            }
        }
    } catch (Throwable $e) {
        error_log('[ORDESK V2.594] Live slot check failed; continuing without a limit.');
        return true;
    }
    return false;
}

// Upper time bound for the live aggregate so one slow query cannot hold the database indefinitely.
function arm_auto_statement_limit($conn, $seconds)
{
    $seconds = max(5, intval($seconds));
    try {
        $version = arm_rows($conn, 'SELECT VERSION() v')[0]['v'] ?? '';
        if (stripos($version, 'mariadb') !== false) mysqli_query($conn, 'SET SESSION max_statement_time=' . $seconds);
        else mysqli_query($conn, 'SET SESSION MAX_EXECUTION_TIME=' . ($seconds * 1000));
    } catch (Throwable $e) {
        // Older servers without the variable keep their normal behavior.
    }
}

function arm_auto_statement_limit_off($conn)
{
    try {
        $version = arm_rows($conn, 'SELECT VERSION() v')[0]['v'] ?? '';
        if (stripos($version, 'mariadb') !== false) mysqli_query($conn, 'SET SESSION max_statement_time=0');
        else mysqli_query($conn, 'SET SESSION MAX_EXECUTION_TIME=0');
    } catch (Throwable $e) {
    }
}

// Friendly waiting state. mode: refreshing (summary is being prepared) or busy (live report slots are full).
function arm_auto_waiting_html($mode, $years, $reloadUrl, $standalone)
{
    $refreshing = $mode === 'refreshing';
    $title = $refreshing ? 'Preparing the Adjustment summary' : 'The report is busy';
    $text = $refreshing
        ? 'New or changed Adjustment data was found. The summary is being prepared once for everyone, so this page will open faster afterwards. This takes a short while and the page reloads by itself.'
        : 'Many reports are running right now. Please wait a few seconds; this page will try again by itself.';
    $yearsCsv = implode(',', array_map('intval', $years));
    $token = function_exists('csrf_token') ? csrf_token() : '';
    $safeUrl = htmlspecialchars($reloadUrl, ENT_QUOTES, 'UTF-8');
    // Always offer the previous report. Waiting is an optimization and must never block Audit.
    $skipUrl = htmlspecialchars($reloadUrl . (strpos($reloadUrl, '?') !== false ? '&' : '?') . 'prepare=skip', ENT_QUOTES, 'UTF-8');
    $card = '<section class="arm-wait" data-arm-wait data-mode="' . ($refreshing ? 'refreshing' : 'busy') . '" data-years="' . htmlspecialchars($yearsCsv, ENT_QUOTES, 'UTF-8') . '" data-token="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '" data-reload="' . $safeUrl . '" data-skip="' . $skipUrl . '">'
        . '<div class="arm-wait-spin" aria-hidden="true"></div><h2>' . $title . '</h2><p>' . $text . '</p>'
        . '<p class="arm-wait-status" data-arm-wait-status role="status">Working…</p>'
        . '<button type="button" class="arm-wait-link" data-arm-wait-force hidden style="border:0;background:none;cursor:pointer">System Admin: prepare now</button> '
        . '<a class="arm-wait-link" href="' . $safeUrl . '">Reload now</a> '
        . '<a class="arm-wait-link" href="' . $skipUrl . '">Open the report anyway</a></section>';
    $css = '<style>.arm-wait{max-width:520px;margin:60px auto;padding:28px;border:1px solid #dce6f5;border-radius:16px;background:#fff;color:#17376c;text-align:center;font-family:Segoe UI,Arial,sans-serif;box-shadow:0 10px 30px rgba(23,55,108,.08)}'
        . '.arm-wait h2{margin:12px 0 8px;font-size:20px}.arm-wait p{margin:6px 0;color:#52668a;font-size:14px;line-height:1.5}.arm-wait-status{font-weight:700;color:#1764c8!important}'
        . '.arm-wait-link{display:inline-block;margin-top:12px;color:#1764c8;font-weight:700;font-size:13px}'
        . '.arm-wait-spin{width:34px;height:34px;margin:0 auto;border:4px solid #dce6f5;border-top-color:#1764c8;border-radius:50%;animation:armwait 1s linear infinite}@keyframes armwait{to{transform:rotate(360deg)}}</style>';
    $script = '<script>(function(){var box=document.querySelector("[data-arm-wait]");if(!box)return;var status=box.querySelector("[data-arm-wait-status]");'
        . 'var mode=box.dataset.mode,years=box.dataset.years,token=box.dataset.token,reload=box.dataset.reload,skip=box.dataset.skip,started=Date.now(),tries=0,forced=false,force=box.querySelector("[data-arm-wait-force]");if(force)force.addEventListener("click",function(){forced=true;force.hidden=true;say("Preparing now…");});'
        . 'function say(t){status.textContent=t;}function later(ms,fn){setTimeout(fn,ms);}'
        . 'function giveUp(){say("Taking too long. Opening the report the previous way…");location.href=skip;}'
        . 'function step(){if(Date.now()-started>90000){giveUp();return;}'
        . 'if(mode==="busy"){later(6000,function(){location.href=reload;});say("Trying again in a few seconds…");return;}'
        . 'tries++;if(tries>90){giveUp();return;}'
        . 'var body=new URLSearchParams();body.set("csrf_token",token);if(years)body.set("years",years);if(forced)body.set("force","1");'
        . 'fetch("adjustment_prepare_worker.php",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:body.toString()})'
        . '.then(function(r){return r.json();}).then(function(d){var s=d&&d.status;'
        . 'if(s==="ready"||s==="prepared"){say(s==="prepared"?"Summary ready. Opening…":"Opening…");later(600,function(){location.href=reload;});}'
        . 'else if(s==="failed"&&d.failed){location.href=reload;}'
        . 'else if(s==="cooldown"){say("Retrying shortly…");later(Math.max(5,Math.min(60,d.retry_after||15))*1000,step);}'
        . 'else if(s==="failed"){say("Preparation did not finish. Retrying…");later(65000,step);}'
        . 'else if(s==="unavailable"){location.href=reload;}'
        . 'else{say(s==="waiting"?(d.message||"Waiting for the import to finish…"):"Another preparation is running…");if(s==="waiting"&&d.can_force&&force)force.hidden=false;later(8000,step);}'
        . '}).catch(function(){say("Connection issue. Retrying…");later(10000,step);});}'
        . 'step();})();</script>';
    if (!$standalone) return $css . $card;
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Adjustment Report | ORDESK</title>'
        . '<style>body{margin:0;background:#f4f7fb}</style>' . $css . '</head><body>' . $card . $script . '</body></html>';
}
