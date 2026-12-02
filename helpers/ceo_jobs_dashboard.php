<?php
// V2.991 CEO Jobs Dashboard (read-only). Loaded by reports.php only when the session role is CEO.
// Wireframe: Option A "Executive Pulse" (approved by John 2026-12-01). Report-only; no writes.

function ceojd_month_names() {
    return [1=>"January",2=>"February",3=>"March",4=>"April",5=>"May",6=>"June",7=>"July",8=>"August",9=>"September",10=>"October",11=>"November",12=>"December"];
}

// Period state: mode M/Q/Y + checked periods. No cp_set = All (default Monthly / All).
function ceojd_period_state($conn) {
    $mode = strtoupper(trim((string)($_GET["cp_mode"] ?? "M")));
    if (!in_array($mode, ["M","Q","Y"], true)) $mode = "M";
    $year = intval(date("Y"));
    $curMonth = intval(date("n"));
    $labels = [];
    $avail = [];
    if ($mode === "M") {
        $labels = ceojd_month_names();
        for ($i = 1; $i <= $curMonth; $i++) $avail[] = $i;
    } elseif ($mode === "Q") {
        $labels = [1=>"Q1",2=>"Q2",3=>"Q3",4=>"Q4"];
        for ($i = 1; $i <= intval(ceil($curMonth / 3)); $i++) $avail[] = $i;
    } else {
        $years = [];
        $res = @mysqli_query($conn, "SELECT DISTINCT YEAR(created_at) AS y FROM job_tickets WHERE created_at IS NOT NULL ORDER BY y ASC");
        if ($res) while ($r = mysqli_fetch_assoc($res)) { $y = intval($r["y"] ?? 0); if ($y > 1990 && $y <= $year) $years[] = $y; }
        if (!in_array($year, $years, true)) $years[] = $year;
        foreach ($years as $y) { $labels[$y] = (string)$y; $avail[] = $y; }
    }
    $selected = $avail;
    if (isset($_GET["cp_set"])) {
        $raw = $_GET["cp"] ?? [];
        if (!is_array($raw)) $raw = [$raw];
        $selected = [];
        foreach ($raw as $v) { $v = intval($v); if (in_array($v, $avail, true) && !in_array($v, $selected, true)) $selected[] = $v; }
        sort($selected);
    }
    if (count($selected) === 0) $sql = "1=0";
    elseif ($mode === "M") $sql = "(YEAR(j.created_at) = $year AND MONTH(j.created_at) IN (" . implode(",", $selected) . "))";
    elseif ($mode === "Q") $sql = "(YEAR(j.created_at) = $year AND QUARTER(j.created_at) IN (" . implode(",", $selected) . "))";
    else $sql = "(YEAR(j.created_at) IN (" . implode(",", $selected) . "))";
    $isAll = count($selected) === count($avail);
    $periodLabel = $isAll ? "All" : (count($selected) === 0 ? "None" : count($selected) . " selected");
    return ["mode"=>$mode, "year"=>$year, "labels"=>$labels, "avail"=>$avail, "selected"=>$selected, "sql"=>$sql, "isAll"=>$isAll, "label"=>$periodLabel];
}

// URL that keeps the period + filters; $extra adds or overrides, $drop removes keys.
function ceojd_url(array $extra = [], array $drop = []) {
    $keep = ["cp_mode","cp_set","cp","job_branch_multi","job_process_goldsmith_multi","job_actual_goldsmith_multi","job_status_group","job_service_multi","search"];
    $q = ["type" => "jobs"];
    foreach ($keep as $k) {
        if (in_array($k, $drop, true) || !isset($_GET[$k])) continue;
        $val = $_GET[$k];
        if (is_array($val)) { $val = array_values(array_filter($val, function($x) { return !is_array($x) && trim((string)$x) !== ""; })); if (count($val) === 0 && $k !== "cp") continue; }
        elseif (trim((string)$val) === "") continue;
        $q[$k] = $val;
    }
    foreach ($extra as $k => $v) { if ($v === null) unset($q[$k]); else $q[$k] = $v; }
    return "reports.php?" . http_build_query($q);
}

function ceojd_days_between($fromTs, $toTs) {
    return max(0, ($toTs - $fromTs) / 86400);
}

function ceojd_branch_label($code) {
    return function_exists("ordesk_branch_label") ? ordesk_branch_label($code) : $code;
}

// All report numbers for the dashboard and drill-downs, from the already-loaded (period + filter) rows.
function ceojd_build($conn, array $rows, array $per, array $baseWhere, array $baseParams, $baseTypes) {
    $today = strtotime(date("Y-m-d") . " 00:00:00");
    $ids = [];
    foreach ($rows as $r) $ids[] = intval($r["id"] ?? 0);
    $ids = array_values(array_filter($ids));
    $stageAt = [];
    $relAt = [];
    if (count($ids) > 0 && reportTableExists($conn, "job_ticket_logs")) {
        $idList = implode(",", $ids);
        $q = @mysqli_query($conn, "SELECT job_id, MAX(created_at) AS m FROM job_ticket_logs WHERE job_id IN ($idList) AND COALESCE(new_status,'') <> '' GROUP BY job_id");
        if ($q) while ($x = mysqli_fetch_assoc($q)) $stageAt[intval($x["job_id"])] = reportJobsSafeDateTimestamp($x["m"]);
        $q = @mysqli_query($conn, "SELECT job_id, MIN(created_at) AS m FROM job_ticket_logs WHERE job_id IN ($idList) AND new_status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','COMPLETED') GROUP BY job_id");
        if ($q) while ($x = mysqli_fetch_assoc($q)) $relAt[intval($x["job_id"])] = reportJobsSafeDateTimestamp($x["m"]);
    }

    $D = ["total"=>count($rows), "completed"=>0, "release"=>0, "pending"=>0, "inprogress"=>0, "active"=>0, "overdue"=>0, "stuck"=>0,
        "branch"=>[], "gs"=>[], "services"=>[], "attention"=>[], "turn_sum"=>0, "turn_n"=>0, "stage_overdue"=>[]];
    foreach ($rows as $r) {
        $id = intval($r["id"] ?? 0);
        $status = strtoupper(trim((string)($r["status"] ?? "")));
        $closed = reportJobsIsClosedStatus($status);
        $isDone = in_array($status, ["COMPLETED","FOR_BRANCH_RELEASE","FOR_BRANCH_RECEIVE"], true);
        $created = reportJobsSafeDateTimestamp($r["created_at"] ?? "");
        $createdDay = $created ? strtotime(date("Y-m-d", $created) . " 00:00:00") : null;
        $due = reportJobsSafeDateTimestamp($r["due_date"] ?? "");
        $branch = strtoupper(trim((string)($r["request_branch"] ?? "")));
        $gsName = trim((string)($r["report_actual_goldsmith"] ?? ""));
        $gsDoneTs = reportJobsSafeDateTimestamp($r["goldsmith_completion_date"] ?? "");
        $goldsmithState = strtoupper(str_replace(" ", "_", trim((string)($r["jobs_status_goldsmith"] ?? ""))));
        $gsDone = !in_array($status, ["CANCELLED","REJECTED"], true) && ($isDone || $gsDoneTs || in_array($goldsmithState, ["COMPLETED","COMPLETE"], true));
        if ($isDone) $D["completed"]++;
        if (in_array($status, ["FOR_BRANCH_RELEASE","FOR_BRANCH_RECEIVE"], true)) $D["release"]++;
        if (in_array($status, ["PENDING","FOR_GOLDSMITH","SM_RECEIVED","JOBS_RECEIVED"], true)) $D["pending"]++;
        if (in_array($status, ["IN_GOLDSMITH_PROCESS","IN_PROGRESS"], true)) $D["inprogress"]++;
        if (!$closed) $D["active"]++;

        $svcNames = array_keys(reportParseJobServices($r["items_description"] ?? "", $r["job_services_breakdown"] ?? ""));
        $firstService = count($svcNames) ? $svcNames[0] : (trim((string)($r["items_description"] ?? "")) ?: "-");
        foreach (reportParseJobServices($r["items_description"] ?? "", $r["job_services_breakdown"] ?? "") as $sv => $qty) $D["services"][$sv] = ($D["services"][$sv] ?? 0) + intval($qty);

        // turnaround: ticket -> release log, else Goldsmith completion
        $endTs = $relAt[$id] ?? $gsDoneTs;
        if ($created && $endTs && $endTs >= $created) { $D["turn_sum"] += ceojd_days_between($createdDay, strtotime(date("Y-m-d", $endTs) . " 00:00:00")); $D["turn_n"]++; }

        $problem = ""; $problemDays = 0;
        if (!$closed) {
            $stageTs = $stageAt[$id] ?? $created;
            $stageDays = $stageTs ? intval(floor(ceojd_days_between(strtotime(date("Y-m-d", $stageTs) . " 00:00:00"), $today))) : 0;
            if ($due && strtotime(date("Y-m-d", $due) . " 00:00:00") < $today) {
                $problem = "overdue";
                $problemDays = max(1, intval(floor(($today - strtotime(date("Y-m-d", $due) . " 00:00:00")) / 86400)));
                $D["overdue"]++;
            } elseif ($stageDays >= 5) {
                $problem = "stuck"; $problemDays = $stageDays; $D["stuck"]++;
            }
            if ($problem !== "") {
                $D["attention"][] = ["id"=>$id, "job_no"=>($r["job_no"] ?? "-"), "branch"=>$branch, "service"=>$firstService, "gs"=>$gsName,
                    "stage"=>reportJobsDisplayStatus($status), "due"=>substr((string)($r["due_date"] ?? ""), 0, 10), "kind"=>$problem, "days"=>$problemDays];
                $D["stage_overdue"][reportJobsDisplayStatus($status)] = ($D["stage_overdue"][reportJobsDisplayStatus($status)] ?? 0) + 1;
            }
        }

        if ($branch !== "") {
            if (!isset($D["branch"][$branch])) $D["branch"][$branch] = ["n"=>0,"done"=>0,"over"=>0,"stuck"=>0,"ts"=>0,"tn"=>0];
            $b = &$D["branch"][$branch];
            $b["n"]++; if ($isDone) $b["done"]++;
            if ($problem === "overdue") $b["over"]++; if ($problem === "stuck") $b["stuck"]++;
            if ($created && ($relAt[$id] ?? $gsDoneTs) && ($relAt[$id] ?? $gsDoneTs) >= $created) { $b["ts"] += ceojd_days_between($createdDay, strtotime(date("Y-m-d", ($relAt[$id] ?? $gsDoneTs)) . " 00:00:00")); $b["tn"]++; }
            unset($b);
        }
        if ($gsName !== "") {
            if (!isset($D["gs"][$gsName])) $D["gs"][$gsName] = ["n"=>0,"done"=>0,"active"=>0,"prob"=>0,"ts"=>0,"tn"=>0];
            $g = &$D["gs"][$gsName];
            $g["n"]++; if ($gsDone) $g["done"]++; if (!$closed) $g["active"]++; if ($problem !== "") $g["prob"]++;
            if ($created && $gsDoneTs && $gsDoneTs >= $created) { $g["ts"] += ceojd_days_between($createdDay, strtotime(date("Y-m-d", $gsDoneTs) . " 00:00:00")); $g["tn"]++; }
            unset($g);
        }
    }
    usort($D["attention"], function($a, $b) {
        if ($a["kind"] !== $b["kind"]) return $a["kind"] === "overdue" ? -1 : 1;
        return $b["days"] <=> $a["days"];
    });
    arsort($D["services"]);
    uasort($D["gs"], function($a, $b) { return [$b["done"], $b["n"]] <=> [$a["done"], $a["n"]]; });
    uasort($D["branch"], function($a, $b) { return $b["n"] <=> $a["n"]; });
    arsort($D["stage_overdue"]);
    $D["turn_avg"] = $D["turn_n"] > 0 ? round($D["turn_sum"] / $D["turn_n"], 1) : null;

    // Chart: counts for EVERY period of the chosen mode (same filters, no period), so checked/unchecked bars are exact.
    $trend = [];
    $w = $baseWhere; $p = $baseParams; $t = $baseTypes;
    if ($per["mode"] === "M") { $expr = "MONTH(j.created_at)"; $w[] = "YEAR(j.created_at) = " . intval($per["year"]); }
    elseif ($per["mode"] === "Q") { $expr = "QUARTER(j.created_at)"; $w[] = "YEAR(j.created_at) = " . intval($per["year"]); }
    else { $expr = "YEAR(j.created_at)"; }
    $sql = "SELECT $expr AS pk, COUNT(*) AS c FROM job_tickets j" . (count($w) ? " WHERE " . implode(" AND ", $w) : "") . " GROUP BY pk";
    $st = mysqli_prepare($conn, $sql);
    if ($st) {
        reportBindParams($st, $t, $p);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        if ($res) while ($x = mysqli_fetch_assoc($res)) $trend[intval($x["pk"])] = intval($x["c"]);
    }
    $D["trend"] = $trend;

    // This month vs last month (same filters, no period)
    $w = $baseWhere; $p = $baseParams; $t = $baseTypes;
    $cur = date("Y-m"); $prev = date("Y-m", strtotime("first day of last month"));
    $w[] = "DATE_FORMAT(j.created_at, '%Y-%m') IN ('$cur','$prev')";
    $st = mysqli_prepare($conn, "SELECT DATE_FORMAT(j.created_at, '%Y-%m') AS ym, COUNT(*) AS c FROM job_tickets j WHERE " . implode(" AND ", $w) . " GROUP BY ym");
    $D["m_cur"] = 0; $D["m_prev"] = 0;
    if ($st) {
        reportBindParams($st, $t, $p);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        if ($res) while ($x = mysqli_fetch_assoc($res)) { if ($x["ym"] === $cur) $D["m_cur"] = intval($x["c"]); else $D["m_prev"] = intval($x["c"]); }
    }
    return $D;
}

function ceojd_pct($n, $d) { return $d > 0 ? round(($n / $d) * 100, 1) : 0; }
function ceojd_pct_class($p) { return $p >= 80 ? "ok" : ($p >= 70 ? "warn" : "bad"); }
function ceojd_pill_class($status) {
    $c = reportJobsStatusClass($status);
    return $c === "green" ? "ok" : ($c === "orange" ? "warn" : ($c === "red" ? "bad" : "blue"));
}
function ceojd_problem_pill(array $a, $short = false) {
    if ($short) return $a["kind"] === "overdue" ? '<span class="cjd-pill bad">' . intval($a["days"]) . 'd late</span>' : '<span class="cjd-pill warn">' . intval($a["days"]) . 'd in stage</span>';
    if ($a["kind"] === "overdue") return '<span class="cjd-pill bad">' . intval($a["days"]) . ' day' . ($a["days"] == 1 ? "" : "s") . ' late</span>';
    return '<span class="cjd-pill warn">' . intval($a["days"]) . ' days in stage</span>';
}

function ceojd_head($title, $sub, $extraPills = "") {
    echo '<div class="cjd-head"><div><div class="cjd-title-row"><h1>' . h($title) . '</h1><span class="cjd-pill blue">CEO - Read Only</span>' . $extraPills . '</div>' . ($sub !== "" ? '<p class="cjd-sub-lg">' . h($sub) . '</p>' : '') . '</div></div>';
}

function ceojd_bar_html($label, $val, $heightPx, $abbr = "") {
    $lab = $abbr !== "" ? '<span class="full">' . h($label) . '</span><span class="abbr">' . h($abbr) . '</span>' : h($label);
    return '<div class="cjd-bar"><b>' . intval($val) . '</b><i style="height:' . intval($heightPx) . 'px" aria-hidden="true"></i><s>' . $lab . '</s></div>';
}

// ---------------------------------------------------------------- Dashboard (board 1)
function ceojd_render_dashboard(array $D, array $per, array $ctx) {
    $labels = $per["labels"];
    $modeNames = ["M"=>["Monthly","months"], "Q"=>["Quarterly","quarters"], "Y"=>["Yearly","years"]];
    $hidden = function(array $drop = []) {
        $out = "";
        foreach (["job_branch_multi","job_process_goldsmith_multi","job_actual_goldsmith_multi","job_status_group","job_service_multi"] as $k) {
            if (in_array($k, $drop, true) || !isset($_GET[$k])) continue;
            $vals = is_array($_GET[$k]) ? $_GET[$k] : [$_GET[$k]];
            foreach ($vals as $v) { if (is_array($v) || trim((string)$v) === "") continue; $out .= '<input type="hidden" name="' . h($k) . '[]" value="' . h($v) . '">'; }
        }
        if (isset($_GET["search"]) && trim((string)$_GET["search"]) !== "") $out .= '<input type="hidden" name="search" value="' . h($_GET["search"]) . '">';
        return $out;
    };
    $exportCsv = $ctx["export_csv"]; $exportXlsx = $ctx["export_xlsx"];
    $chartMax = 1; $chartTotal = 0; $bars = [];
    foreach ($labels as $k => $lab) {
        $v = intval($D["trend"][$k] ?? 0);
        $sel = in_array($k, $per["selected"], true);
        if ($sel) { $chartMax = max($chartMax, $v); $chartTotal += $v; }
        $bars[] = [$lab, $v, $sel];
    }
    $chartTitle = $per["mode"] === "Y" ? "Jobs Summary" : $per["year"] . " Jobs Summary";
    $sub = "Jobs created, " . strtolower($modeNames[$per["mode"]][0]) . " view";
    $topStage = count($D["stage_overdue"]) ? array_key_first($D["stage_overdue"]) : "";
    $firstOver = null; foreach ($D["attention"] as $a) { if ($a["kind"] === "overdue") { $firstOver = $a; break; } }
    $attTotal = count($D["attention"]);
    $momNote = $D["m_prev"] > 0
        ? (($D["m_cur"] >= $D["m_prev"] ? "+" : "") . round((($D["m_cur"] - $D["m_prev"]) / $D["m_prev"]) * 100) . "% vs last month")
        : "No jobs last month";
    $filtersActive = count($ctx["f_branch"]) > 0 || count($ctx["f_goldsmith"]) > 0 || count($ctx["f_status"]) > 0 || count($ctx["f_service"]) > 0 || trim((string)($_GET["search"] ?? "")) !== "";
    ?>
<div class="cjd" id="cjd-root">
 <div class="cjd-head">
  <div>
   <div class="cjd-title-row"><h1>Jobs Dashboard</h1><span class="cjd-pill blue">CEO - Read Only</span></div>
   <p class="cjd-sub-lg">What is happening with jobs, and what needs your attention.</p>
  </div>
  <div class="cjd-tools no-print">
   <form method="get" action="reports.php" class="cjd-seg" aria-label="Period view">
    <input type="hidden" name="type" value="jobs">
    <?php echo $hidden(); ?>
    <?php foreach ($modeNames as $mk => $mn): ?><button type="submit" name="cp_mode" value="<?php echo h($mk); ?>" aria-pressed="<?php echo $per["mode"] === $mk ? "true" : "false"; ?>" class="<?php echo $per["mode"] === $mk ? "on" : ""; ?>"><?php echo h($mn[0]); ?></button><?php endforeach; ?>
   </form>
   <button type="button" class="cjd-btn" data-cjd-toggle="cjd-picker" data-cjd-group="top" aria-expanded="false">Period: <?php echo h($per["label"]); ?> &#9662;</button>
   <button type="button" class="cjd-btn" data-cjd-toggle="cjd-download" data-cjd-group="top" aria-expanded="false">Download Report &#9662;</button>
  </div>
 </div>

 <section class="cjd-card cjd-pop no-print" id="cjd-picker" hidden>
  <form method="get" action="reports.php" id="cjd-period-form">
   <input type="hidden" name="type" value="jobs"><input type="hidden" name="cp_mode" value="<?php echo h($per["mode"]); ?>"><input type="hidden" name="cp_set" value="1">
   <?php echo $hidden(); ?>
   <div class="cjd-card-head"><div><h2>Select <?php echo h($modeNames[$per["mode"]][1]); ?></h2><p class="cjd-sub">Tick one or more. The whole dashboard follows your selection. Future periods are disabled.</p></div>
    <div class="cjd-row-gap"><button type="button" class="cjd-btn" id="cjd-all">All</button><button type="button" class="cjd-btn" id="cjd-clear">Clear</button><button type="submit" class="cjd-btn primary">Apply</button></div></div>
   <div class="cjd-checks">
    <?php foreach ($labels as $k => $lab): $isAvail = in_array($k, $per["avail"], true); ?>
     <label class="cjd-check<?php echo $isAvail ? "" : " off"; ?>"><input type="checkbox" name="cp[]" value="<?php echo intval($k); ?>" <?php echo in_array($k, $per["selected"], true) ? "checked" : ""; ?> <?php echo $isAvail ? "" : "disabled"; ?>><span><?php echo h($lab); ?></span></label>
    <?php endforeach; ?>
   </div>
  </form>
 </section>

 <section class="cjd-card cjd-pop no-print" id="cjd-download" hidden>
  <div class="cjd-card-head"><div><h2>Download Report</h2><p class="cjd-sub">Uses the same <?php echo h($modeNames[$per["mode"]][1]); ?> selection and filters as the dashboard: <b><?php echo h($per["label"]); ?></b></p></div><button type="button" class="cjd-btn" data-cjd-close="cjd-download">Close</button></div>
  <div class="cjd-row-gap cjd-dl">
   <label class="cjd-fmt"><input type="radio" name="cjd-fmt" value="Excel" data-href="<?php echo h($exportXlsx); ?>" checked><span>Excel</span></label>
   <label class="cjd-fmt"><input type="radio" name="cjd-fmt" value="PDF" data-href="print"><span>PDF</span></label>
   <label class="cjd-fmt"><input type="radio" name="cjd-fmt" value="CSV" data-href="<?php echo h($exportCsv); ?>"><span>CSV</span></label>
   <button type="button" class="cjd-btn primary" id="cjd-dl-go">Download</button>
   <span class="cjd-pill ok" id="cjd-dl-note" hidden></span>
  </div>
 </section>

 <?php if ($D["overdue"] > 0 || $D["stuck"] > 0): ?>
 <section class="cjd-card cjd-alert">
  <div class="cjd-alert-icon" aria-hidden="true">!</div>
  <div class="cjd-alert-text"><strong><?php echo intval($D["overdue"]); ?> job<?php echo $D["overdue"] == 1 ? "" : "s"; ?> overdue and <?php echo intval($D["stuck"]); ?> stuck in a stage for 5+ days</strong>
   <span><?php echo $topStage !== "" ? "Most of them are in " . h($topStage) . "." : ""; ?><?php echo $firstOver ? " Biggest delay: " . h(ceojd_branch_label($firstOver["branch"])) . ", " . intval($firstOver["days"]) . " day" . ($firstOver["days"] == 1 ? "" : "s") . " past Date Needed." : ""; ?></span></div>
  <a class="cjd-btn" href="<?php echo h(ceojd_url(["ceo_view"=>"attention"])); ?>">See the list</a>
 </section>
 <?php else: ?>
 <section class="cjd-card cjd-alert ok"><div class="cjd-alert-icon ok" aria-hidden="true">&#10003;</div><div class="cjd-alert-text"><strong>No overdue or stuck jobs</strong><span>Every active job is on schedule for the selected period.</span></div></section>
 <?php endif; ?>

 <div class="cjd-kpis">
  <div class="cjd-card cjd-kpi"><div class="kl">Total Jobs</div><div class="kv navy"><?php echo intval($D["total"]); ?></div><div class="kn"><?php echo h($momNote); ?></div></div>
  <div class="cjd-card cjd-kpi"><div class="kl">Completed</div><div class="kv ok"><?php echo h(ceojd_pct($D["completed"], $D["total"])); ?>%</div><div class="kn"><?php echo intval($D["completed"]); ?> jobs, incl. <?php echo intval($D["release"]); ?> ready for release</div></div>
  <div class="cjd-card cjd-kpi"><div class="kl">In Progress</div><div class="kv teal"><?php echo intval($D["inprogress"]); ?></div><div class="kn"><?php echo intval($D["pending"]); ?> waiting for a goldsmith</div></div>
  <a class="cjd-card cjd-kpi bad-border" href="<?php echo h(ceojd_url(["ceo_view"=>"attention","ceo_f"=>"overdue"])); ?>"><div class="kl">Overdue</div><div class="kv bad"><?php echo intval($D["overdue"]); ?></div><div class="kn"><?php echo h(ceojd_pct($D["overdue"], max(1, $D["active"]))); ?>% of <?php echo intval($D["active"]); ?> active jobs</div></a>
  <div class="cjd-card cjd-kpi"><div class="kl">Avg Turnaround</div><div class="kv navy"><?php echo $D["turn_avg"] !== null ? h(number_format($D["turn_avg"], 1)) . ' <small>days</small>' : "&mdash;"; ?></div><div class="kn">ticket to ready for release</div></div>
 </div>

 <div class="cjd-grid-23">
  <section class="cjd-card">
   <div class="cjd-card-head"><div><h2><?php echo h($chartTitle); ?></h2><p class="cjd-sub"><?php echo h($sub); ?></p></div><span class="cjd-pill blue"><?php echo intval($chartTotal); ?> jobs</span></div>
   <div class="cjd-chart" role="img" aria-label="<?php echo h($chartTitle); ?> bar chart">
    <?php $anyBar = false; foreach ($bars as $b) { if (!$b[2]) continue; $anyBar = true; echo ceojd_bar_html($b[0], $b[1], max(4, round($b[1] / $chartMax * 150)), $per["mode"] === "M" ? substr($b[0], 0, 3) : ""); } ?>
    <?php if (!$anyBar): ?><div class="cjd-empty">No period selected. Open Period and press All.</div><?php endif; ?>
   </div>
  </section>
  <section class="cjd-card">
   <div class="cjd-card-head"><h2>Needs Attention</h2><a href="<?php echo h(ceojd_url(["ceo_view"=>"attention"])); ?>" class="cjd-link">View all <?php echo intval($attTotal); ?> &#8250;</a></div>
   <p class="cjd-sub">Overdue or stuck 5+ days, worst first</p>
   <div class="cjd-list">
    <?php foreach (array_slice($D["attention"], 0, 5) as $a): ?>
     <a class="cjd-li" href="<?php echo h(ceojd_url(["ceo_view"=>"job","ceo_job"=>$a["id"]])); ?>"><b><?php echo h($a["job_no"]); ?></b><span class="grow muted"><?php echo h(ceojd_branch_label($a["branch"])); ?> - <?php echo h($a["service"]); ?></span><?php echo ceojd_problem_pill($a, true); ?></a>
    <?php endforeach; ?>
    <?php if ($attTotal === 0): ?><div class="cjd-empty">Nothing needs attention.</div><?php endif; ?>
   </div>
  </section>
 </div>

 <div class="cjd-grid-3">
  <section class="cjd-card"><h2>Top Goldsmiths</h2><p class="cjd-sub">Click a name for details</p>
   <div class="cjd-list">
    <?php $gsMax = 1; foreach ($D["gs"] as $g) $gsMax = max($gsMax, $g["done"]); $rank = 0; foreach ($D["gs"] as $gname => $g): if ($g["done"] < 1) continue; $rank++; if ($rank > 4) break; ?>
     <a class="cjd-li" href="<?php echo h(ceojd_url(["ceo_view"=>"goldsmith","ceo_gs"=>$gname])); ?>"><b class="rk"><?php echo $rank; ?></b><span class="nm"><?php echo h($gname); ?></span><span class="cjd-hb"><i style="width:<?php echo max(3, round($g["done"] / $gsMax * 100)); ?>%"></i></span><b><?php echo intval($g["done"]); ?></b><span class="muted w48"><?php echo $g["tn"] > 0 ? h(number_format($g["ts"] / $g["tn"], 1)) . "d" : "-"; ?></span></a>
    <?php endforeach; if ($rank === 0): ?><div class="cjd-empty">No Goldsmith work recorded for this period.</div><?php endif; ?>
   </div></section>
  <section class="cjd-card"><h2>Jobs by Branch</h2><p class="cjd-sub">Click a branch for details</p>
   <div class="cjd-list">
    <?php // All 6 Ocampo branches always show (sorted by jobs, 0 greyed); SW Asia is a separate group at the bottom.
    $brZero = ["n"=>0,"done"=>0];
    $brOcampo = []; foreach (["OMOA","OGAL","OFAR","ORMI","OMEG","OBIC"] as $oc) $brOcampo[$oc] = $D["branch"][$oc] ?? $brZero;
    uasort($brOcampo, function($a, $b) { return $b["n"] <=> $a["n"]; });
    $brMax = 1; foreach ($brOcampo as $b) $brMax = max($brMax, $b["n"]); $brMax = max($brMax, $D["branch"]["SWASIA"]["n"] ?? 0);
    $brRow = function($bc, $b, $cls = "") use ($brMax) {
        $zero = $b["n"] < 1; $bp = ceojd_pct($b["done"], $b["n"]);
        $in = '<span class="nm sm">' . h(ceojd_branch_label($bc)) . '</span><span class="cjd-hb"><i style="width:' . ($zero ? 0 : max(3, round($b["n"] / $brMax * 100))) . '%"></i></span><b>' . intval($b["n"]) . '</b><span class="pc ' . ($zero ? "muted" : ceojd_pct_class($bp)) . '">' . ($zero ? "-" : h(round($bp)) . "%") . '</span>';
        return $zero ? '<div class="cjd-li zero ' . $cls . '">' . $in . '</div>' : '<a class="cjd-li ' . $cls . '" href="' . h(ceojd_url(["ceo_view"=>"branch","ceo_br"=>$bc])) . '">' . $in . '</a>';
    }; ?>
    <div class="cjd-grp">Ocampo branches</div>
    <?php foreach ($brOcampo as $bc => $b) echo $brRow($bc, $b); ?>
    <div class="cjd-sep"><span>SW Asia (separate)</span></div>
    <?php echo $brRow("SWASIA", $D["branch"]["SWASIA"] ?? $brZero, "sw"); ?>
   </div></section>
  <section class="cjd-card"><h2>Top Services</h2><p class="cjd-sub">Most requested</p>
   <div class="cjd-list">
    <?php $svMax = max(1, intval(reset($D["services"]) ?: 1)); $rank = 0; foreach ($D["services"] as $sv => $qty): $rank++; if ($rank > 4) break; ?>
     <div class="cjd-li"><span class="nm lg" title="<?php echo h($sv); ?>"><?php echo h($sv); ?></span><span class="cjd-hb"><i style="width:<?php echo max(3, round($qty / $svMax * 100)); ?>%"></i></span><b><?php echo intval($qty); ?></b></div>
    <?php endforeach; if ($rank === 0): ?><div class="cjd-empty">No service activity for this period.</div><?php endif; ?>
   </div></section>
 </div>

 <section class="cjd-card" id="cjd-joblist">
  <div class="cjd-card-head"><div><h2>Job List</h2><p class="cjd-sub">Read-only. Filters are collapsed by default.</p></div>
   <button type="button" class="cjd-btn no-print" data-cjd-toggle="cjd-filters" data-cjd-group="filters" aria-expanded="<?php echo $filtersActive ? "true" : "false"; ?>"><?php echo $filtersActive ? "Hide filters" : "Open filters"; ?> &#9662;</button></div>
  <div class="cjd-filters cjd-pop no-print" id="cjd-filters" <?php echo $filtersActive ? "" : "hidden"; ?>>
   <form method="get" action="reports.php" class="cjd-filter-form">
    <input type="hidden" name="type" value="jobs"><input type="hidden" name="cp_mode" value="<?php echo h($per["mode"]); ?>">
    <?php if (isset($_GET["cp_set"])): ?><input type="hidden" name="cp_set" value="1"><?php foreach ($per["selected"] as $sv): ?><input type="hidden" name="cp[]" value="<?php echo intval($sv); ?>"><?php endforeach; endif; ?>
    <div class="cjd-fields">
     <div class="cjd-fl"><label for="cjd-fb">Branch</label><select id="cjd-fb" name="job_branch_multi[]"><option value="">All Branches</option><?php foreach ($ctx["branch_options"] as $bo): ?><option value="<?php echo h($bo); ?>" <?php echo in_array($bo, $ctx["f_branch"], true) ? "selected" : ""; ?>><?php echo h(ceojd_branch_label($bo)); ?></option><?php endforeach; ?></select></div>
     <div class="cjd-fl"><label for="cjd-fg">Goldsmith</label><select id="cjd-fg" name="job_actual_goldsmith_multi[]"><option value="">All Goldsmiths</option><?php foreach ($ctx["goldsmith_options"] as $go): ?><option value="<?php echo h($go); ?>" <?php echo in_array($go, $ctx["f_goldsmith"], true) ? "selected" : ""; ?>><?php echo h($go); ?></option><?php endforeach; ?></select></div>
     <div class="cjd-fl"><label for="cjd-fs">Job Status</label><select id="cjd-fs" name="job_status_group[]"><option value="">All Status</option><?php foreach ($ctx["status_groups"] as $gk => $gi): ?><option value="<?php echo h($gk); ?>" <?php echo in_array($gk, $ctx["f_status"], true) ? "selected" : ""; ?>><?php echo h($gi["label"] ?? $gk); ?></option><?php endforeach; ?></select></div>
     <div class="cjd-fl"><label for="cjd-fv">Service</label><select id="cjd-fv" name="job_service_multi[]"><option value="">All Services</option><?php foreach ($ctx["service_options"] as $so): ?><option value="<?php echo h($so); ?>" <?php echo in_array($so, $ctx["f_service"], true) ? "selected" : ""; ?>><?php echo h($so); ?></option><?php endforeach; ?></select></div>
     <div class="cjd-fl"><label for="cjd-fq">Search</label><input id="cjd-fq" type="text" name="search" placeholder="Job no., customer..." value="<?php echo h($_GET["search"] ?? ""); ?>"></div>
    </div>
    <div class="cjd-row-gap"><button type="submit" class="cjd-btn primary">Apply</button><a class="cjd-btn" href="<?php echo h(ceojd_url([], ["job_branch_multi","job_process_goldsmith_multi","job_actual_goldsmith_multi","job_status_group","job_service_multi","search"])); ?>">Clear</a></div>
   </form>
  </div>
  <?php
   $pageSize = 10; $rows = $ctx["rows"]; $total = count($rows);
   $pageCount = max(1, intval(ceil($total / $pageSize))); $pg = max(1, min($pageCount, intval($_GET["job_page"] ?? 1)));
   $pageRows = array_slice($rows, ($pg - 1) * $pageSize, $pageSize);
   $today = strtotime(date("Y-m-d") . " 00:00:00");
  ?>
  <table class="cjd-table">
   <thead><tr><th style="width:15%">Job</th><th style="width:9%">Branch</th><th style="width:20%">Service</th><th style="width:15%">Goldsmith</th><th style="width:24%">Status</th><th style="width:9%">Days open</th><th style="width:8%"><span class="sr-only">View</span></th></tr></thead>
   <tbody>
   <?php foreach ($pageRows as $r): $svn = array_keys(reportParseJobServices($r["items_description"] ?? "", $r["job_services_breakdown"] ?? "")); $svl = count($svn) ? $svn[0] . (count($svn) > 1 ? " +" . (count($svn) - 1) : "") : (trim((string)($r["items_description"] ?? "")) ?: "-"); $cts = reportJobsSafeDateTimestamp($r["created_at"] ?? ""); $closedRow = reportJobsIsClosedStatus($r["status"] ?? ""); $jid = intval($r["id"] ?? 0); $gnm = trim((string)($r["report_actual_goldsmith"] ?? "")); $bcode = strtoupper(trim((string)($r["request_branch"] ?? ""))); ?>
    <tr>
     <td data-label="Job"><a href="<?php echo h(ceojd_url(["ceo_view"=>"job","ceo_job"=>$jid])); ?>"><b><?php echo h($r["job_no"] ?? "-"); ?></b></a></td>
     <td data-label="Branch"><?php echo $bcode !== "" ? '<a href="' . h(ceojd_url(["ceo_view"=>"branch","ceo_br"=>$bcode])) . '">' . h(ceojd_branch_label($bcode)) . '</a>' : "-"; ?></td>
     <td data-label="Service"><?php echo h($svl); ?></td>
     <td data-label="Goldsmith"><?php echo $gnm !== "" ? '<a href="' . h(ceojd_url(["ceo_view"=>"goldsmith","ceo_gs"=>$gnm])) . '">' . h($gnm) . '</a>' : "-"; ?></td>
     <td data-label="Status"><span class="cjd-pill <?php echo h(ceojd_pill_class($r["status"] ?? "")); ?>"><?php echo h(reportJobsDisplayStatus($r["status"] ?? "")); ?></span></td>
     <td data-label="Days open"><?php echo (!$closedRow && $cts) ? intval(floor(($today - strtotime(date("Y-m-d", $cts) . " 00:00:00")) / 86400)) : "&mdash;"; ?></td>
     <td data-label=""><a href="<?php echo h(ceojd_url(["ceo_view"=>"job","ceo_job"=>$jid])); ?>">View</a></td>
    </tr>
   <?php endforeach; if (count($pageRows) === 0): ?><tr><td colspan="7" class="cjd-empty">No jobs match the selected period and filters.</td></tr><?php endif; ?>
   </tbody>
  </table>
  <div class="cjd-foot"><span>Page <?php echo $pg; ?> / <?php echo $pageCount; ?> &middot; <?php echo intval($total); ?> jobs</span><span class="cjd-row-gap no-print"><?php if ($pg > 1): ?><a class="cjd-btn" href="<?php echo h(ceojd_url(["job_page"=>$pg - 1])); ?>#cjd-joblist">Previous</a><?php endif; ?><?php if ($pg < $pageCount): ?><a class="cjd-btn" href="<?php echo h(ceojd_url(["job_page"=>$pg + 1])); ?>#cjd-joblist">Next</a><?php endif; ?></span></div>
 </section>
 <p class="cjd-note">Last updated: <?php echo h(date("M d, Y \\a\\t h:i A")); ?></p>
</div>
<script>
(function(){
 var root=document.getElementById('cjd-root'); if(!root) return;
 function openPanel(id,btn){var p=document.getElementById(id); if(!p) return; var group=btn.getAttribute('data-cjd-group'); var willOpen=p.hasAttribute('hidden');
  root.querySelectorAll('[data-cjd-toggle][data-cjd-group="'+group+'"]').forEach(function(b){var t=document.getElementById(b.getAttribute('data-cjd-toggle')); if(t){t.setAttribute('hidden',''); b.setAttribute('aria-expanded','false');}});
  if(willOpen){p.removeAttribute('hidden'); btn.setAttribute('aria-expanded','true');}
  if(group==='filters'){btn.textContent=willOpen?'Hide filters ▾':'Open filters ▾';}}
 root.querySelectorAll('[data-cjd-toggle]').forEach(function(b){b.addEventListener('click',function(){openPanel(b.getAttribute('data-cjd-toggle'),b);});});
 root.querySelectorAll('[data-cjd-close]').forEach(function(b){b.addEventListener('click',function(){var p=document.getElementById(b.getAttribute('data-cjd-close')); if(p) p.setAttribute('hidden','');});});
 var pf=document.getElementById('cjd-period-form');
 if(pf){pf.querySelectorAll('input[type=checkbox]').forEach(function(c){c.addEventListener('change',function(){pf.submit();});});
  document.getElementById('cjd-all').addEventListener('click',function(){pf.querySelectorAll('input[type=checkbox]:not(:disabled)').forEach(function(c){c.checked=true;});pf.submit();});
  document.getElementById('cjd-clear').addEventListener('click',function(){pf.querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=false;});pf.submit();});}
 var go=document.getElementById('cjd-dl-go');
 if(go){go.addEventListener('click',function(){var r=root.querySelector('input[name=cjd-fmt]:checked'); if(!r) return; var note=document.getElementById('cjd-dl-note'); note.textContent='Report started: '+r.value; note.removeAttribute('hidden'); var h=r.getAttribute('data-href'); if(h==='print'){window.print();} else {window.location.href=h;}});}
 var m=location.hash; if(m==='#cjd-joblist'){var el=document.getElementById('cjd-joblist'); if(el) el.scrollIntoView();}
})();
</script>
<?php
}

// ---------------------------------------------------------------- Needs Attention (board 2)
function ceojd_render_attention(array $D, array $ctx) {
    $f = strtolower((string)($_GET["ceo_f"] ?? "all"));
    if (!in_array($f, ["all","overdue","stuck"], true)) $f = "all";
    $items = array_values(array_filter($D["attention"], function($a) use ($f) { return $f === "all" || $a["kind"] === $f; }));
    $pageSize = 15; $pageCount = max(1, intval(ceil(count($items) / $pageSize))); $pg = max(1, min($pageCount, intval($_GET["ceo_page"] ?? 1)));
    $slice = array_slice($items, ($pg - 1) * $pageSize, $pageSize);
    $chip = function($key, $label, $cls) use ($f) { return '<a class="cjd-chip ' . $cls . ($f === $key ? " on" : "") . '" href="' . h(ceojd_url(["ceo_view"=>"attention","ceo_f"=>$key])) . '">' . h($label) . '</a>'; };
    echo '<div class="cjd"><a class="cjd-back" href="' . h(ceojd_url([])) . '">&#8249; Back to Jobs Dashboard</a>';
    ceojd_head("Needs Attention", "Jobs that are overdue, or stuck in one stage for 5+ days. Worst first.");
    echo '<div class="cjd-chips">' . $chip("all", "All " . count($D["attention"]), "navy") . $chip("overdue", "Overdue " . $D["overdue"], "bad") . $chip("stuck", "Stuck 5+ days " . $D["stuck"], "warn") . '</div>';
    echo '<section class="cjd-card"><table class="cjd-table"><thead><tr><th>Job</th><th>Branch</th><th>Service</th><th>Goldsmith</th><th>Stage</th><th>Date needed</th><th>Problem</th></tr></thead><tbody>';
    foreach ($slice as $a) {
        echo '<tr><td data-label="Job"><a href="' . h(ceojd_url(["ceo_view"=>"job","ceo_job"=>$a["id"]])) . '"><b>' . h($a["job_no"]) . '</b></a></td>';
        echo '<td data-label="Branch">' . ($a["branch"] !== "" ? '<a href="' . h(ceojd_url(["ceo_view"=>"branch","ceo_br"=>$a["branch"]])) . '">' . h(ceojd_branch_label($a["branch"])) . '</a>' : "-") . '</td>';
        echo '<td data-label="Service">' . h($a["service"]) . '</td>';
        echo '<td data-label="Goldsmith">' . ($a["gs"] !== "" ? '<a href="' . h(ceojd_url(["ceo_view"=>"goldsmith","ceo_gs"=>$a["gs"]])) . '">' . h($a["gs"]) . '</a>' : "-") . '</td>';
        echo '<td data-label="Stage">' . h($a["stage"]) . '</td><td data-label="Date needed">' . h($a["due"] !== "" ? $a["due"] : "-") . '</td><td data-label="Problem">' . ceojd_problem_pill($a) . '</td></tr>';
    }
    if (count($slice) === 0) echo '<tr><td colspan="7" class="cjd-empty">Nothing in this list for the selected period.</td></tr>';
    echo '</tbody></table><div class="cjd-foot"><span>Showing ' . count($slice) . ' of ' . count($items) . '</span><span class="cjd-row-gap">';
    if ($pg > 1) echo '<a class="cjd-btn" href="' . h(ceojd_url(["ceo_view"=>"attention","ceo_f"=>$f,"ceo_page"=>$pg - 1])) . '">Previous</a>';
    if ($pg < $pageCount) echo '<a class="cjd-btn" href="' . h(ceojd_url(["ceo_view"=>"attention","ceo_f"=>$f,"ceo_page"=>$pg + 1])) . '">Next</a>';
    echo '</span></div></section><p class="cjd-note">Click any job, branch or goldsmith to drill down. "In stage" counts days since the last recorded status change.</p></div>';
}

// ---------------------------------------------------------------- Job detail (board 3)
function ceojd_render_job($conn, array $ctx) {
    $id = intval($_GET["ceo_job"] ?? 0);
    $job = null;
    if ($id > 0) {
        $st = mysqli_prepare($conn, "SELECT j.*, (SELECT MAX(NULLIF(TRIM(ga.goldsmith_name),'')) FROM goldsmith_accomplishments ga WHERE ga.job_id = j.id) AS report_actual_goldsmith FROM job_tickets j WHERE j.id = ? LIMIT 1");
        if (!$st) { $st = mysqli_prepare($conn, "SELECT j.*, '' AS report_actual_goldsmith FROM job_tickets j WHERE j.id = ? LIMIT 1"); }
        if ($st) { mysqli_stmt_bind_param($st, "i", $id); mysqli_stmt_execute($st); $res = mysqli_stmt_get_result($st); if ($res) $job = mysqli_fetch_assoc($res); }
    }
    echo '<div class="cjd"><div class="cjd-backs"><a class="cjd-back" href="' . h(ceojd_url([])) . '">&#8249; Jobs Dashboard</a><a class="cjd-back" href="' . h(ceojd_url(["ceo_view"=>"attention"])) . '">&#8249; Needs Attention</a></div>';
    if (!$job) { ceojd_head("Job not found", "This job does not exist or was removed."); echo '</div>'; return; }
    $status = strtoupper((string)($job["status"] ?? "")); $closed = reportJobsIsClosedStatus($status);
    $today = strtotime(date("Y-m-d") . " 00:00:00");
    $cts = reportJobsSafeDateTimestamp($job["created_at"] ?? ""); $dts = reportJobsSafeDateTimestamp($job["due_date"] ?? "");
    $late = (!$closed && $dts && strtotime(date("Y-m-d", $dts)) < $today) ? max(1, intval(floor(($today - strtotime(date("Y-m-d", $dts))) / 86400))) : 0;
    $pills = '<span class="cjd-pill ' . h(ceojd_pill_class($status)) . '">' . h(reportJobsDisplayStatus($status)) . '</span>' . ($late ? '<span class="cjd-pill bad">' . $late . ' day' . ($late == 1 ? "" : "s") . ' late</span>' : "");
    ceojd_head("Job " . ($job["job_no"] ?? "-"), "", $pills);
    $bc = strtoupper(trim((string)($job["request_branch"] ?? ""))); $gs = trim((string)($job["report_actual_goldsmith"] ?? ""));
    $svc = array_keys(reportParseJobServices($job["items_description"] ?? "", $job["job_services_breakdown"] ?? ""));
    $field = function($l, $v) { return '<div class="cjd-f"><small>' . h($l) . '</small><b>' . $v . '</b></div>'; };
    echo '<div class="cjd-grid-2"><section class="cjd-card"><h2>Job summary</h2><div class="cjd-fgrid">';
    echo $field("Branch", $bc !== "" ? '<a href="' . h(ceojd_url(["ceo_view"=>"branch","ceo_br"=>$bc])) . '">' . h(ceojd_branch_label($bc)) . '</a>' : "-");
    echo $field("Customer", h(($job["customer_name"] ?? "") ?: "-"));
    echo $field("Service", h(count($svc) ? implode(", ", $svc) : (($job["items_description"] ?? "") ?: "-")));
    echo $field("Workspace", h(($job["process_goldsmith"] ?? "") ? ordesk_goldsmith_workspace_label($job["process_goldsmith"]) : "-"));
    echo $field("Actual goldsmith", $gs !== "" ? '<a href="' . h(ceojd_url(["ceo_view"=>"goldsmith","ceo_gs"=>$gs])) . '">' . h($gs) . '</a>' : "-");
    echo $field("Payment", h(($job["payment_status"] ?? "") ?: "-"));
    echo $field("Ticket created", h($cts ? date("M d, Y", $cts) : "-"));
    echo $field("Date needed", h($dts ? date("M d, Y", $dts) : "-"));
    echo $field("Days open", (!$closed && $cts) ? intval(floor(($today - strtotime(date("Y-m-d", $cts))) / 86400)) . " days" : "&mdash;");
    echo '</div></section><section class="cjd-card"><h2>Activity timeline</h2><p class="cjd-sub">From the job record</p><div class="cjd-tl">';
    $n = 0;
    if (reportTableExists($conn, "job_ticket_logs")) {
        $st = mysqli_prepare($conn, "SELECT action, old_status, new_status, details, created_at FROM job_ticket_logs WHERE job_id = ? ORDER BY id DESC LIMIT 12");
        if ($st) { mysqli_stmt_bind_param($st, "i", $id); mysqli_stmt_execute($st); $res = mysqli_stmt_get_result($st);
            if ($res) while ($l = mysqli_fetch_assoc($res)) { $n++;
                $title = trim((string)($l["new_status"] ?? "")) !== "" ? reportJobsDisplayStatus($l["new_status"]) : ucwords(strtolower(str_replace("_", " ", (string)($l["action"] ?? ""))));
                $when = reportJobsSafeDateTimestamp($l["created_at"] ?? "");
                echo '<div class="cjd-tli"><span class="dot" aria-hidden="true"></span><div><b>' . h($title) . '</b><div class="cjd-sub">' . h($when ? date("M d, Y", $when) : "") . (trim((string)($l["details"] ?? "")) !== "" ? " - " . h(mb_strimwidth((string)$l["details"], 0, 90, "...")) : "") . '</div></div></div>'; } }
    }
    if ($n === 0) echo '<div class="cjd-empty">No activity has been recorded for this job yet.</div>';
    echo '</div></section></div>';
    echo '<section class="cjd-card"><h2>Items and services</h2><div class="cjd-list"><div class="cjd-li"><span class="grow"><b>' . h(($job["item_category"] ?? "") ?: "Item") . '</b><div class="cjd-sub">' . h(($job["items_description"] ?? "") ?: "-") . '</div></div><span class="cjd-pill ' . h(ceojd_pill_class($status)) . '">' . h(reportJobsDisplayStatus($status)) . '</span></div></div></section>';
    echo '<p class="cjd-note">Read-only view. No actions for the CEO.</p></div>';
}

// ---------------------------------------------------------------- Goldsmith detail (board 4)
function ceojd_render_goldsmith(array $D, array $per, array $ctx) {
    $want = trim((string)($_GET["ceo_gs"] ?? "")); $name = null;
    foreach ($D["gs"] as $k => $g) { if (strcasecmp($k, $want) === 0) { $name = $k; break; } }
    echo '<div class="cjd"><a class="cjd-back" href="' . h(ceojd_url([])) . '">&#8249; Back to Jobs Dashboard</a>';
    if ($name === null) { ceojd_head("Goldsmith not found", "No work recorded for this goldsmith in the selected period."); echo '</div>'; return; }
    $g = $D["gs"][$name]; $today = strtotime(date("Y-m-d") . " 00:00:00");
    $isTop = (array_key_first($D["gs"]) === $name && $g["done"] > 0);
    ceojd_head($name, "", ($isTop ? '<span class="cjd-pill ok">Top performer</span>' : ""));
    echo '<div class="cjd-kpis four"><div class="cjd-card cjd-kpi"><div class="kl">Jobs done</div><div class="kv navy">' . intval($g["done"]) . '</div></div>';
    echo '<div class="cjd-card cjd-kpi"><div class="kl">Avg turnaround</div><div class="kv ok">' . ($g["tn"] > 0 ? h(number_format($g["ts"] / $g["tn"], 1)) . ' <small>days</small>' : "&mdash;") . '</div></div>';
    echo '<div class="cjd-card cjd-kpi"><div class="kl">Active now</div><div class="kv teal">' . intval($g["active"]) . '</div></div>';
    echo '<div class="cjd-card cjd-kpi bad-border"><div class="kl">Overdue / stuck</div><div class="kv bad">' . intval($g["prob"]) . '</div></div></div>';
    $months = array_fill(1, 12, 0); $svc = []; $active = [];
    foreach ($ctx["rows"] as $r) {
        if (strcasecmp(trim((string)($r["report_actual_goldsmith"] ?? "")), $name) !== 0) continue;
        $dts = reportJobsSafeDateTimestamp($r["goldsmith_completion_date"] ?? "");
        if ($dts && intval(date("Y", $dts)) === intval($per["year"])) $months[intval(date("n", $dts))]++;
        foreach (reportParseJobServices($r["items_description"] ?? "", $r["job_services_breakdown"] ?? "") as $sv => $q) $svc[$sv] = ($svc[$sv] ?? 0) + intval($q);
    }
    arsort($svc);
    foreach ($D["attention"] as $a) { if (strcasecmp($a["gs"], $name) === 0) $active[] = $a; }
    $mx = max(1, max($months));
    echo '<div class="cjd-grid-21"><section class="cjd-card"><h2>Jobs done per month</h2><p class="cjd-sub">' . intval($per["year"]) . ', by Goldsmith completion date</p><div class="cjd-chart small">';
    foreach (ceojd_month_names() as $mi => $mn) echo ceojd_bar_html(substr($mn, 0, 3), $months[$mi], max(3, round($months[$mi] / $mx * 120)));
    echo '</div></section><section class="cjd-card"><h2>Service mix</h2><div class="cjd-list">';
    $sm = max(1, intval(reset($svc) ?: 1)); $i = 0; foreach ($svc as $sv => $q) { if (++$i > 4) break; echo '<div class="cjd-li"><span class="nm lg" title="' . h($sv) . '">' . h($sv) . '</span><span class="cjd-hb"><i style="width:' . max(3, round($q / $sm * 100)) . '%"></i></span><b>' . intval($q) . '</b></div>'; }
    if ($i === 0) echo '<div class="cjd-empty">No services recorded.</div>';
    echo '</div></section></div><section class="cjd-card"><h2>Jobs needing attention</h2><div class="cjd-list">';
    foreach (array_slice($active, 0, 8) as $a) echo '<a class="cjd-li" href="' . h(ceojd_url(["ceo_view"=>"job","ceo_job"=>$a["id"]])) . '"><b>' . h($a["job_no"]) . '</b><span class="grow muted">' . h(ceojd_branch_label($a["branch"])) . ' - ' . h($a["service"]) . '</span>' . ceojd_problem_pill($a) . '</a>';
    if (count($active) === 0) echo '<div class="cjd-empty">No overdue or stuck jobs for this goldsmith.</div>';
    echo '</div></section><p class="cjd-note">Figures follow the selected period and filters. Read only.</p></div>';
}

// ---------------------------------------------------------------- Branch detail (board 5)
function ceojd_render_branch(array $D, array $per, array $ctx) {
    $want = strtoupper(trim((string)($_GET["ceo_br"] ?? ""))); $code = isset($D["branch"][$want]) ? $want : null;
    echo '<div class="cjd"><a class="cjd-back" href="' . h(ceojd_url([])) . '">&#8249; Back to Jobs Dashboard</a>';
    if ($code === null) { ceojd_head("Branch not found", "No jobs for this branch in the selected period."); echo '</div>'; return; }
    $b = $D["branch"][$code]; $pct = ceojd_pct($b["done"], $b["n"]); $cls = ceojd_pct_class($pct);
    $badge = $cls === "ok" ? '<span class="cjd-pill ok">On track</span>' : ($cls === "warn" ? '<span class="cjd-pill warn">Watch</span>' : '<span class="cjd-pill bad">Needs help</span>');
    ceojd_head(ceojd_branch_label($code), "", $badge);
    echo '<div class="cjd-kpis four"><div class="cjd-card cjd-kpi"><div class="kl">Jobs</div><div class="kv navy">' . intval($b["n"]) . '</div></div>';
    echo '<div class="cjd-card cjd-kpi"><div class="kl">Completed</div><div class="kv ok">' . h(round($pct)) . '%</div></div>';
    echo '<div class="cjd-card cjd-kpi"><div class="kl">Avg turnaround</div><div class="kv navy">' . ($b["tn"] > 0 ? h(number_format($b["ts"] / $b["tn"], 1)) . ' <small>days</small>' : "&mdash;") . '</div></div>';
    echo '<div class="cjd-card cjd-kpi bad-border"><div class="kl">Overdue / stuck</div><div class="kv bad">' . intval($b["over"] + $b["stuck"]) . '</div></div></div>';
    $gs = []; $svc = [];
    foreach ($ctx["rows"] as $r) {
        if (strtoupper(trim((string)($r["request_branch"] ?? ""))) !== $code) continue;
        $g = trim((string)($r["report_actual_goldsmith"] ?? "")); if ($g !== "") $gs[$g] = ($gs[$g] ?? 0) + 1;
        foreach (reportParseJobServices($r["items_description"] ?? "", $r["job_services_breakdown"] ?? "") as $sv => $q) $svc[$sv] = ($svc[$sv] ?? 0) + intval($q);
    }
    arsort($gs); arsort($svc);
    echo '<div class="cjd-grid-2"><section class="cjd-card"><h2>Goldsmiths working on this branch</h2><div class="cjd-list">';
    $m = max(1, intval(reset($gs) ?: 1)); $i = 0;
    foreach ($gs as $n => $c) { if (++$i > 5) break; echo '<a class="cjd-li" href="' . h(ceojd_url(["ceo_view"=>"goldsmith","ceo_gs"=>$n])) . '"><span class="nm">' . h($n) . '</span><span class="cjd-hb"><i style="width:' . max(3, round($c / $m * 100)) . '%"></i></span><b>' . intval($c) . '</b></a>'; }
    if ($i === 0) echo '<div class="cjd-empty">No goldsmith recorded yet.</div>';
    echo '</div></section><section class="cjd-card"><h2>Services requested</h2><div class="cjd-list">';
    $m = max(1, intval(reset($svc) ?: 1)); $i = 0;
    foreach ($svc as $n => $c) { if (++$i > 5) break; echo '<div class="cjd-li"><span class="nm lg" title="' . h($n) . '">' . h($n) . '</span><span class="cjd-hb"><i style="width:' . max(3, round($c / $m * 100)) . '%"></i></span><b>' . intval($c) . '</b></div>'; }
    if ($i === 0) echo '<div class="cjd-empty">No services recorded.</div>';
    echo '</div></section></div><section class="cjd-card"><h2>Open problems in this branch</h2><div class="cjd-list">';
    $shown = 0; foreach ($D["attention"] as $a) { if ($a["branch"] !== $code) continue; if (++$shown > 8) break; echo '<a class="cjd-li" href="' . h(ceojd_url(["ceo_view"=>"job","ceo_job"=>$a["id"]])) . '"><b>' . h($a["job_no"]) . '</b><span class="grow muted">' . h($a["service"]) . ($a["gs"] !== "" ? " - " . h($a["gs"]) : "") . '</span>' . ceojd_problem_pill($a) . '</a>'; }
    if ($shown === 0) echo '<div class="cjd-empty">No overdue or stuck jobs in this branch.</div>';
    echo '</div></section><p class="cjd-note">Figures follow the selected period and filters. Read only.</p></div>';
}
