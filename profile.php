<?php
/*
PATCH 50: Profile Settings Page
- Users can update their own profile name/email
- Users can change their own password
- Role, department, branch, and SC tag remain admin-controlled
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/password_policy.php";
require_once __DIR__."/helpers/audit_personnel.php";require_once __DIR__."/helpers/audit_profile_photos.php";
require_once __DIR__."/helpers/access.php"; adir_profile(adir_profile_for_department(ordesk_current_department())); // V2.965: Audit or Admin Office directory by session department

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_csrf_for_post();

$user_id = intval($_SESSION["user_id"]);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function profileFlash($type, $message) {
    $_SESSION["profile_" . $type] = $message;
}

function getProfileFlash($type) {
    $key = "profile_" . $type;

    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }

    return "";
}

function getProfileUser($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result ? mysqli_fetch_assoc($result) : null;
}

function verifyProfilePassword($plainPassword, $userRow) {
    $hash = $userRow["password_hash"] ?? "";

    if ($hash !== "" && password_verify($plainPassword, $hash)) {
        return true;
    }

    if (isset($userRow["password"]) && $userRow["password"] !== "" && hash_equals((string)$userRow["password"], $plainPassword)) {
        return true;
    }

    return false;
}

$user = getProfileUser($conn, $user_id);

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "update_profile") {
        $full_name = trim($_POST["full_name"] ?? "");
        $email = strtolower(trim($_POST["email"] ?? ""));

        if ($full_name === "" || $email === "") {
            profileFlash("error", "Full name and email are required.");
            header("Location: profile.php");
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            profileFlash("error", "Please enter a valid email address.");
            header("Location: profile.php");
            exit;
        }

        // V2.1047: LOG approver is keyed on email, so nobody may take that email and the approver may not change it.
        $sessEmail = strtolower(trim((string)($_SESSION["email"] ?? "")));
        if ($email !== $sessEmail && (ordesk_is_log_approver() || in_array($email, array_map("strtolower", ORDESK_LOG_APPROVER_EMAILS), true))) {
            profileFlash("error", "This email is reserved and cannot be changed here.");
            header("Location: profile.php");
            exit;
        }

        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($check, "si", $email, $user_id);
        mysqli_stmt_execute($check);
        $checkResult = mysqli_stmt_get_result($check);

        if ($checkResult && mysqli_num_rows($checkResult) > 0) {
            profileFlash("error", "Email is already used by another account.");
            header("Location: profile.php");
            exit;
        }

        $stmt = mysqli_prepare($conn, "UPDATE users SET full_name = ?, email = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ssi", $full_name, $email, $user_id);

        if (mysqli_stmt_execute($stmt)) {
            $_SESSION["full_name"] = $full_name;
            $_SESSION["email"] = $email;
            profileFlash("success", "Profile updated successfully.");
        } else {
            profileFlash("error", "Failed to update profile: " . mysqli_error($conn));
        }

        header("Location: profile.php");
        exit;
    }

    if ($action === "change_password") {
        $current_password = trim($_POST["current_password"] ?? "");
        $new_password = trim($_POST["new_password"] ?? "");
        $confirm_password = trim($_POST["confirm_password"] ?? "");

        if ($current_password === "" || $new_password === "" || $confirm_password === "") {
            profileFlash("error", "Please complete all password fields.");
            header("Location: profile.php");
            exit;
        }

        if (!verifyProfilePassword($current_password, $user)) {
            profileFlash("error", "Current password is incorrect.");
            header("Location: profile.php");
            exit;
        }

        if ($new_password !== $confirm_password) {
            profileFlash("error", "New password and confirm password do not match.");
            header("Location: profile.php");
            exit;
        }

        [$passwordOk, $passwordError] = ordesk_validate_password_policy($new_password, $user["email"] ?? "", $user["full_name"] ?? "");
        if (!$passwordOk) {
            profileFlash("error", $passwordError);
            header("Location: profile.php");
            exit;
        }

        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $new_hash, $user_id);

        if (mysqli_stmt_execute($stmt)) {
            cvault_ensure($conn);
            cvault_store($conn, $user_id, $new_password);
            profileFlash("success", "Password changed successfully.");
        } else {
            profileFlash("error", "Failed to change password: " . mysqli_error($conn));
        }

        header("Location: profile.php");
        exit;
    }
}

$user = getProfileUser($conn, $user_id);
$success = getProfileFlash("success");
$error = getProfileFlash("error");

$role = strtoupper($user["role"] ?? "");
$department = strtoupper($user["department"] ?? "");
$branch = strtoupper($user["branch"] ?? "");
$sc_tag = strtoupper($user["sc_tag"] ?? "");
$workspace = $department ?: ($branch ?: $role);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- ORDESK favicon and browser branding -->
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <link rel="manifest" href="assets/site.webmanifest?v=20260608"><?php if(aph_is_audit()) echo aph_assets(); ?>
    <meta name="theme-color" content="#075BCF">

    <meta charset="UTF-8">
    <title>Profile Settings | Ocampo's Operations Hub</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif !important;
            letter-spacing: normal !important;
        }

        body {
            margin: 0;
            background: linear-gradient(135deg, #f8fbff 0%, #eef4ff 100%);
            color: #17233c;
        }

        .main {
            margin-left: 260px;
            padding: 30px;
        }

        .topbar {
            background: white;
            border: 1px solid #e1e8f7;
            border-radius: 22px;
            padding: 26px 28px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.06);
            margin-bottom: 18px;
        }

        .topbar h1 {
            margin: 0;
            color: #244a95;
            font-size: 32px;
            font-weight: 700;
        }

        .topbar p {
            margin: 9px 0 0;
            color: #667085;
            font-weight: 600;
            line-height: 1.45;
        }

        .grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 380px;
            gap: 18px;
        }

        .card {
            background: #fff;
            border: 1px solid #e1e8f7;
            border-radius: 22px;
            padding: 24px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.06);
            margin-bottom: 18px;
        }

        .card h2 {
            margin: 0 0 8px;
            color: #244a95;
            font-size: 22px;
            font-weight: 700;
        }

        .card p {
            margin: 0 0 18px;
            color: #667085;
            font-weight: 600;
            line-height: 1.45;
        }

        label {
            display: block;
            color: #344054;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 7px;
        }

        input {
            width: 100%;
            border: 1px solid #d5dce8;
            border-radius: 12px;
            padding: 12px 13px;
            outline: none;
            background: white;
            color: #111827;
            font-size: 14px;
        }

        input:focus {
            border-color: #2e5dbd;
            box-shadow: 0 0 0 3px rgba(46,93,189,.12);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .form-row {
            margin-bottom: 14px;
        }

        .btn {
            border: none;
            border-radius: 12px;
            padding: 12px 16px;
            cursor: pointer;
            font-weight: 800;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            white-space: nowrap;
            font-size: 13px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
        }

        .btn-light {
            background: #eef3fb;
            color: #244a95;
        }

        .message,
        .error {
            border-radius: 16px;
            padding: 14px 18px;
            margin-bottom: 16px;
            font-weight: 800;
            border: 1px solid transparent;
        }

        .message {
            background: #e8f8ed;
            color: #147a32;
            border-color: #bfe8ca;
        }

        .error {
            background: #ffe5e5;
            color: #b00020;
            border-color: #ffcaca;
        }

        .profile-summary {
            text-align: center;
        }

        .big-avatar {
            width: 88px;
            height: 88px;
            border-radius: 28px;
            margin: 0 auto 16px;
            background: linear-gradient(135deg, #2e5dbd, #244a95);
            color: white;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
            font-weight: 900;
        }

        .profile-summary h3 {
            margin: 0;
            color: #0b2453;
            font-size: 20px;
            font-weight: 800;
        }

        .profile-summary small {
            display: block;
            margin-top: 7px;
            color: #667085;
            font-weight: 700;
            line-height: 1.35;
        }

        .info-list {
            display: grid;
            gap: 10px;
            margin-top: 20px;
            text-align: left;
        }

        .info-item {
            border: 1px solid #e1e8f7;
            background: #fbfdff;
            border-radius: 14px;
            padding: 12px;
        }

        .info-item span {
            display: block;
            color: #667085;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            margin-bottom: 5px;
        }

        .info-item b {
            color: #244a95;
            font-size: 14px;
        }

        .hint {
            background: #f8fbff;
            border: 1px solid #e1e8f7;
            border-radius: 14px;
            padding: 13px 14px;
            color: #667085;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.45;
        }

        @media (max-width: 900px) {
            .grid,
            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 760px) {
            .main {
                margin-left: 0;
                padding: 18px;
            }

            .topbar h1 {
                font-size: 27px;
            }
        }
    </style>
</head>
<body>
<?php include "sidebar.php"; ?>

<div class="main">
    <div class="topbar">
        <h1>Profile Settings</h1>
        <p>Update your account details and password. Role, department, branch, and SC tag are controlled by Admin.</p>
    </div>

    <?php if ($success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php $aphE=null; if(aph_is_audit()){ try{$aphE=aph_self_employee($conn,$user_id);}catch(Throwable $aphX){} } ?>
    <div class="grid">
        <div>
            <div class="card">
                <h2>Account Information</h2>
                <p>Update your display name and login email.</p>

                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="form-grid">
                        <div class="form-row">
                            <label>Full Name</label>
                            <input type="text" name="full_name" value="<?php echo h($user["full_name"] ?? ""); ?>" required>
                        </div>

                        <div class="form-row">
                            <label>Email Address</label>
                            <input type="email" name="email" value="<?php echo h($user["email"] ?? ""); ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Save Profile</button>
                    <a href="dashboard.php" class="btn btn-light">Back to Home</a>
                </form>
            </div>

            <div class="card">
                <h2>Change Password</h2>
                <p>For safety, enter your current password before setting a new one.</p>

                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="form-grid">
                        <div class="form-row">
                            <label>Current Password</label>
                            <input type="password" name="current_password" required>
                        </div>

                        <div></div>

                        <div class="form-row">
                            <label>New Password</label>
                            <input type="password" name="new_password" placeholder="<?php echo h(ordesk_password_policy_text()); ?>" required>
                        </div>

                        <div class="form-row">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm_password" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Change Password</button>
                </form>
            </div>
        </div>

        <div class="card profile-summary">
            <?php if (!$aphE): ?><div class="big-avatar"><?php echo h(strtoupper(substr(($user["full_name"] ?: $user["email"]), 0, 1))); ?></div><?php endif; ?>
            <h3><?php echo h($user["full_name"] ?: "User Account"); ?></h3>
            <small><?php echo h($user["email"] ?? ""); ?></small>

            <div class="info-list">
                <div class="info-item">
                    <span>Role</span>
                    <b><?php echo h($role ?: "-"); ?></b>
                </div>

                <div class="info-item">
                    <span>Department</span>
                    <b><?php echo h($department ?: "-"); ?></b>
                </div>

                <div class="info-item">
                    <span>Branch</span>
                    <b><?php echo h($branch ?: "-"); ?></b>
                </div>

                <div class="info-item">
                    <span>SC Tag</span>
                    <b><?php echo h($sc_tag ?: "-"); ?></b>
                </div>
            </div>

            <div class="hint" style="margin-top:18px;text-align:left;">
                Profile name and email can be edited here. Access level changes such as role, department, branch, and SC tag must be changed by Admin in User Management.
            </div>
        </div>
    </div>
    <!-- patch-v2.690 -->
    <?php if(aph_is_audit()){ ?><section class="card aph-card"><h2>Profile Picture</h2><?php if($aphE): ?><div class="aph-self"><span class="aph-avatar aph-lg" aria-hidden="true"><?php echo aph_avatar_inner((int)$aphE["id"],(string)$aphE["full_name"],strtoupper(substr((string)$aphE["full_name"],0,1))); ?></span><div class="aph-who"><strong><?php echo h($aphE["full_name"]); ?></strong><small>Employee Code <?php echo h($aphE["employee_code"]); ?></small></div></div><?php echo aph_form_html("save_self",(int)$aphE["id"]); ?><?php else: ?><p>No linked Audit Directory employee, so a picture cannot be saved. <?php echo in_array(strtoupper(trim((string)($_SESSION["role"] ?? ""))),["TC","MANAGER"],true) ? "Ask a System Admin to link your Employee Code in User Control." : "Ask your Audit Team Coordinator or Audit Manager to link your Employee Code in My Audit Team."; ?></p><?php endif; ?></section><?php } ?>
    <?php if (function_exists("ordesk_is_pmmd_team") && ordesk_is_pmmd_team()): ?>
    <section class="card" id="pmmdAlerts">
        <h2>PMMD Alerts</h2>
        <p>Link Telegram and allow browser notifications for new PMMD pickup tasks.</p>
        <a href="telegram_pmmd_link.php" class="btn btn-primary">PMMD Telegram Link</a>
        <button type="button" class="btn btn-light" id="pmmdEnableNotifications">Enable Notifications</button>
    </section>
    <script>
    (function () {
        const btn = document.getElementById("pmmdEnableNotifications");
        const key = "ordesk_pmmd_notifications_" + <?php echo json_encode((string)$user_id); ?>;
        function refresh() {
            if (!("Notification" in window) || !window.isSecureContext) { btn.textContent = "In-app Alerts Active"; btn.disabled = true; btn.title = "Browser notifications require HTTPS or localhost."; return; }
            if (Notification.permission === "granted") { btn.textContent = "Notifications Enabled"; btn.disabled = true; localStorage.setItem(key, "enabled"); }
            else if (Notification.permission === "denied") { btn.textContent = "Notifications Blocked"; btn.disabled = true; }
        }
        btn.addEventListener("click", async function () {
            try { if (await Notification.requestPermission() === "granted") { await navigator.serviceWorker.register("pmmd-live-sw.js?v=V2.1028", {updateViaCache: "none"}); } } catch (e) { console.warn(e); }
            refresh();
        });
        refresh();
    })();
    </script>
    <?php endif; ?>
    <?php echo aper_profile_html($conn,$user_id); ?>
</div>
</body>
</html>
