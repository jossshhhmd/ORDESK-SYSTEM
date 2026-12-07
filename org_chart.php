<?php
/* V2.1011/1012: MP Directory > Org Chart (Manpower Planning Manager only; effective session role, 403 for everyone else on GET and POST). */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/admin_user_control.php';
require_once __DIR__ . '/helpers/password_policy.php';
require_once __DIR__ . '/helpers/audit_directory.php';
require_once __DIR__ . '/helpers/audit_personnel.php';
require_once __DIR__ . '/helpers/org_chart.php';

orgc_require();
require_csrf_for_post();
try { orgc_ensure_schema($conn); } catch (Throwable $e) { http_response_code(503); exit(orgc_h($e->getMessage())); }
cvault_ensure($conn);

$chart = orgc_load($conn);
$people = $chart['people'];
$uid = (int)($_SESSION['user_id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $go = 'org_chart.php';
    try {
        $act = (string)($_POST['action'] ?? 'save_details');
        $target = (int)($_POST['user_id'] ?? 0);
        if ($act === 'create_account') {
            $sec = orgc_section((string)($_POST['section'] ?? ''));
            if (!$sec) throw new RuntimeException('Unknown section.');
            adir_profile($sec['profile']);
            $res = orgc_auto_create_account($conn, $_POST['employee_code'] ?? '');
            $_SESSION['orgc_cred'] = $res + ['title' => 'Account created', '_t' => time()];
            $_SESSION['orgc_ok'] = $res['message'];
            $go = 'org_chart.php?u=' . $res['user_id'] . '#orgc-detail';
        } elseif ($act === 'reset_account' || $act === 'reveal_password') {
            if ($target === $uid || !isset($people[$target])) throw new RuntimeException('That person is not in the org chart.');
            if ($act === 'reset_account') {
                $res = orgc_reset_password($conn, $target);
                $_SESSION['orgc_cred'] = $res + ['title' => 'Password reset', '_t' => time()];
                $_SESSION['orgc_ok'] = $res['message'];
            } else {
                // System Admin / MIS only; refused if the view cannot be logged (fail closed).
                if (!cvault_can_view()) ordesk_forbidden('Only System Admin or MIS can view stored passwords.');
                if (!cvault_can_view_target($people[$target]['role'] === 'Staff' ? 'STAFF' : $people[$target]['role'])) throw new RuntimeException('You can only view passwords of Staff accounts.');
                $plain = cvault_reveal($conn, $target);
                if ($plain === null) throw new RuntimeException('No password is stored for this user yet. Reset the password to set one.');
                if (!cvault_log_reveal($conn, $target, $people[$target]['email'])) throw new RuntimeException('The password view could not be logged, so it was not shown.');
                $_SESSION['orgc_cred'] = ['title' => 'Current password', 'name' => $people[$target]['name'], 'email' => $people[$target]['email'], 'password' => $plain, 'user_id' => $target, '_t' => time()];
            }
            $go = 'org_chart.php?u=' . $target . '#orgc-detail';
        } else {
            $_SESSION['orgc_ok'] = orgc_save($conn, $people, $_POST);
            $go = 'org_chart.php?u=' . $target . '#orgc-detail';
        }
    } catch (Throwable $e) {
        $_SESSION['orgc_err'] = $e instanceof mysqli_sql_exception ? 'The action failed. Check for a duplicate email or Employee Code.' : $e->getMessage();
        $go = 'org_chart.php' . ((int)($_POST['user_id'] ?? 0) ? '?u=' . (int)$_POST['user_id'] . '#orgc-detail' : '');
    }
    header('Location: ' . $go); exit;
}
$ok = $_SESSION['orgc_ok'] ?? ''; $err = $_SESSION['orgc_err'] ?? ''; $cred = $_SESSION['orgc_cred'] ?? null; if ($cred && time() - (int)($cred['_t'] ?? 0) > 120) $cred = null;
unset($_SESSION['orgc_ok'], $_SESSION['orgc_err'], $_SESSION['orgc_cred']);
if ($cred) { header('Cache-Control: no-store, no-cache, must-revalidate, private'); header('Pragma: no-cache'); }

$sel = (int)($_GET['u'] ?? 0);
$cur = $people[$sel] ?? null;
$pend = (!$cur && isset($chart['pending'][(string)($_GET['e'] ?? '')])) ? $chart['pending'][(string)$_GET['e']] : null;
$editing = $cur && ($_GET['edit'] ?? '') === '1';
$canView = cvault_can_view();
/** Directory picture when one exists, otherwise initials. */
function orgc_av(array $p) { return !empty($p['photo']) ? '<img class="aph-img" src="' . orgc_h($p['photo']) . '" alt="" loading="lazy">' : orgc_h($p['ini']); }
function orgc_card(array $p, int $sel, string $cls = '') {
    $on = $p['id'] === $sel;
    return '<a class="orgc-card ' . $cls . ($on ? ' is-on' : '') . '" href="org_chart.php?u=' . $p['id'] . '#orgc-detail"' . ($on ? ' aria-current="true"' : '') . '>'
        . '<span class="orgc-av">' . orgc_av($p) . '</span><span class="orgc-who"><b>' . orgc_h($p['name']) . '</b><small>' . orgc_h($p['role']) . '</small></span></a>';
}
function orgc_pending_card(array $e, string $selKey) {
    $on = $e['key'] === $selKey;
    return '<a class="orgc-card orgc-pending' . ($on ? ' is-on' : '') . '" href="org_chart.php?e=' . rawurlencode($e['key']) . '#orgc-detail"' . ($on ? ' aria-current="true"' : '') . '>'
        . '<span class="orgc-av">' . orgc_av($e) . '</span><span class="orgc-who"><b>' . orgc_h($e['name']) . '</b><small>No account yet</small></span></a>';
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Org Chart | ORDESK</title>
<link rel="icon" href="assets/favicon.ico?v=20260608">
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/ordesk-ui.css?v=20260813-254">
<link rel="stylesheet" href="assets/audit_profile_photos.css?v=20261110">
<link rel="stylesheet" href="assets/org_chart.css?v=2.1014">
</head>
<body class="orgc-page">
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="main">
<?php if ($ok !== ''): ?><div class="alert success"><?= orgc_h($ok) ?></div><?php endif; ?>
<?php if ($err !== ''): ?><div class="alert error"><?= orgc_h($err) ?></div><?php endif; ?>

<header class="card orgc-head">
    <div><h1>Org Chart</h1><p>Click a person to see their job description and duties.</p></div>
    <nav class="orgc-tabs" aria-label="MP Directory">
        <a class="btn btn-primary" href="org_chart.php" aria-current="page">Org Chart</a>
        <a class="btn btn-light" href="audit_directory.php?view=dashboard">Audit</a>
        <a class="btn btn-light" href="admin_office_directory.php?view=dashboard">Admin Section</a>
        <a class="btn btn-light" href="mis_directory.php?view=dashboard">MIS</a>
    </nav>
</header>

<section class="card orgc-chart" aria-label="Organization chart">
<?php if ($chart['manager']): echo orgc_card($chart['manager'], $sel, 'orgc-top'); endif; ?>
    <span class="orgc-line orgc-line-v"></span>
    <div class="orgc-branches">
    <?php foreach ($chart['sections'] as $s): ?>
        <div class="orgc-branch">
            <span class="orgc-line orgc-line-v orgc-stub"></span>
            <div class="orgc-sec"><b><?= orgc_h($s['name']) ?></b><small><?= orgc_h($s['sub']) ?></small></div>
            <span class="orgc-line orgc-line-v"></span>
            <?php if ($s['tcs']): foreach ($s['tcs'] as $p) echo orgc_card($p, $sel, 'orgc-tc'); else: ?>
                <div class="orgc-empty">No Team Coordinator assigned.</div>
            <?php endif; ?>
            <span class="orgc-line orgc-line-v"></span>
            <div class="orgc-staff"><div class="orgc-label">Staff</div>
            <?php foreach ($s['staff'] as $p) echo orgc_card($p, $sel); ?>
            <?php foreach ($s['pending'] as $e) echo orgc_pending_card($e, $pend['key'] ?? ''); ?>
            <?php if (!$s['staff'] && !$s['pending']): ?><div class="orgc-empty">No staff yet.</div><?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</section>

<?php if ($cur || $pend): ?>
<section class="card orgc-detail" id="orgc-detail" aria-label="Details">
<?php if ($cred): ?>
    <div class="alert success orgc-cred" role="status">
        <b><?= orgc_h($cred['title']) ?> for <?= orgc_h($cred['name']) ?></b>
        <div>Login email: <code><?= orgc_h($cred['email']) ?></code></div>
        <div>Password: <code><?= orgc_h($cred['password']) ?></code></div>
        <small>Shown once on this screen. This view is logged. Hand it over now; the user can change it in Profile.</small>
    </div>
<?php endif; ?>
<?php if ($pend): ?>
    <div class="orgc-dhead">
        <span class="orgc-av orgc-av-lg"><?= orgc_av($pend) ?></span>
        <div><h2><?= orgc_h($pend['name']) ?></h2><p>Directory employee &middot; <?= orgc_h($pend['team']) ?> &middot; Code <?= orgc_h($pend['code']) ?></p></div>
        <div class="orgc-dactions"><a class="btn btn-light" href="org_chart.php">Close</a></div>
    </div>
    <div class="orgc-box orgc-account">
        <h3>Account</h3>
        <p>This employee is in the <?= orgc_h($pend['team']) ?> Directory but has no login yet. Creating the account links it to the Directory and puts the person under their team in this chart.</p>
        <form method="post"><?= csrf_field() ?>
            <input type="hidden" name="action" value="create_account">
            <input type="hidden" name="section" value="<?= orgc_h($pend['sec']) ?>">
            <input type="hidden" name="employee_code" value="<?= orgc_h($pend['code']) ?>">
            <button class="btn btn-primary" type="submit">Create account</button>
        </form>
    </div>
<?php else: ?>
    <div class="orgc-dhead">
        <span class="orgc-av orgc-av-lg"><?= orgc_av($cur) ?></span>
        <div><h2><?= orgc_h($cur['name']) ?></h2><p><?= orgc_h($cur['role']) ?> &middot; <?= orgc_h($cur['team']) ?></p></div>
        <div class="orgc-dactions">
            <?php if (!$editing): ?><a class="btn btn-light" href="org_chart.php?u=<?= $cur['id'] ?>&amp;edit=1#orgc-detail">Edit details</a><?php endif; ?>
            <a class="btn btn-light" href="org_chart.php">Close</a>
        </div>
    </div>
    <?php if ($editing): ?>
    <form method="post" class="orgc-form"><?= csrf_field() ?>
        <input type="hidden" name="user_id" value="<?= $cur['id'] ?>">
        <label for="orgc-jd">Job description</label>
        <textarea id="orgc-jd" name="job_description" rows="5" maxlength="2000"><?= orgc_h($cur['jd']) ?></textarea>
        <label for="orgc-du">Main duties (one per line)</label>
        <textarea id="orgc-du" name="main_duties" rows="6" maxlength="4000"><?= orgc_h(implode("\n", $cur['duties'])) ?></textarea>
        <div class="orgc-dactions"><button class="btn btn-primary" type="submit">Save details</button><a class="btn btn-light" href="org_chart.php?u=<?= $cur['id'] ?>#orgc-detail">Cancel</a></div>
    </form>
    <?php else: ?>
    <div class="orgc-grid">
        <div class="orgc-box"><h3>Job description</h3><p><?= $cur['jd'] !== '' ? nl2br(orgc_h($cur['jd'])) : '<span class="orgc-muted">Not set yet.</span>' ?></p></div>
        <div class="orgc-box"><h3>Main duties</h3>
            <?php if ($cur['duties']): ?><ul><?php foreach ($cur['duties'] as $d): ?><li><?= orgc_h($d) ?></li><?php endforeach; ?></ul><?php else: ?><p class="orgc-muted">Not set yet.</p><?php endif; ?></div>
        <?php if ($cur['reports'] !== ''): ?><div class="orgc-box"><h3>Reports to</h3><p><?= orgc_h($cur['reports']) ?></p></div><?php endif; ?>
        <?php if ($cur['id'] !== $uid): ?>
        <div class="orgc-box orgc-account"><h3>Account</h3>
            <p>Login email: <b><?= orgc_h($cur['email']) ?></b></p>
            <div class="orgc-dactions">
            <?php if ($cur['role'] === 'Staff'): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset_account"><input type="hidden" name="user_id" value="<?= $cur['id'] ?>"><button class="btn btn-light" type="submit">Reset password</button></form>
            <?php endif; ?>
            <?php if ($canView && cvault_can_view_target($cur['role'] === 'Staff' ? 'STAFF' : $cur['role'])): ?>
                <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="reveal_password"><input type="hidden" name="user_id" value="<?= $cur['id'] ?>"><button class="btn btn-light" type="submit">Show current password</button></form>
            <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
</section>
<?php endif; ?>
</main>
</body></html>
