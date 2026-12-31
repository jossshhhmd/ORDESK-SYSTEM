<?php
/*
PATCH 295: Security Hardening Phase 1 - three-layer login throttling, 429 handling, and security event logging.

PATCH 169: Login Favicon Branding
- Adds ORDESK favicon/browser branding to login page

PATCH 54: ORDESK Login Logo Branding
- New professional login screen based on approved Figma layout
- Keeps existing PHP/MySQL authentication
- Sets role/department/branch/sc_tag sessions for dynamic dashboard routing
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
require_once "config/database.php";
require_once __DIR__."/helpers/personnel_access.php";
require_once __DIR__ . "/helpers/security.php";

if (isset($_SESSION["user_id"])) {
    $existingRole = strtoupper(trim((string)($_SESSION["role"] ?? "")));
    header("Location: " . ($existingRole === "STOCK_CONTROL_VIEWER" ? "reports.php?type=jobs" : "dashboard.php"));
    exit;
}

$error = "";
$email_value = "";
// V2.1117: arrived here because the session was already gone.
if ($_SERVER["REQUEST_METHOD"] === "GET" && ($_GET["session"] ?? "") === "ended") {
    $error = "Your session has ended. Please sign in again.";
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function getUserByEmail($conn, $email) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE email = ? LIMIT 1");

    if (!$stmt) {
        return null;
    }

    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        return null;
    }

    return mysqli_fetch_assoc($result);
}

function isValidPassword($plainPassword, $userRow) {
    $hash = $userRow["password_hash"] ?? "";

    if ($hash !== "" && password_verify($plainPassword, $hash)) {
        return true;
    }

    // Local-only fallback for very old seed/test tables. Disabled in production/live.
    if (!ordesk_is_production()
        && isset($userRow["password"])
        && $userRow["password"] !== ""
        && hash_equals((string)$userRow["password"], $plainPassword)) {
        return true;
    }

    return false;
}

require_csrf_for_post();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email_value = strtolower(trim($_POST["email"] ?? ""));
    $password = trim($_POST["password"] ?? "");
    $clientIp = auth_login_client_ip();

    if ($email_value === "" || $password === "") {
        $error = "Please enter your email and password.";
    } elseif (!filter_var($email_value, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        // PATCH 295: 3-layer protection against brute force and password spraying.
        $rateState = auth_login_rate_limit_state($conn, $email_value, $clientIp, 5, 20, 10, 15);
        if (!empty($rateState["limited"])) {
            $retryAfter = max(60, intval($rateState["retry_after"] ?? 900));
            http_response_code(429);
            header("Retry-After: " . $retryAfter);
            $error = "Too many login attempts. Please wait a few minutes and try again.";
            security_event_log($conn, "LOGIN_RATE_LIMIT", "WARNING", $email_value, "Scope=" . ($rateState["scope"] ?? "UNKNOWN"), 60);
        } else {
            auth_prune_old_login_attempts($conn);
            $user = getUserByEmail($conn, $email_value);

            if (!$user || !isValidPassword($password, $user)) {
                $error = "Invalid email or password.";
                auth_record_login_attempt($conn, $email_value, $clientIp, false);
                security_event_log($conn, "LOGIN_FAILED", "WARNING", $email_value, "Invalid credentials.", 30);
            } elseif (!pacc_eligible(pacc_state($conn,(int)$user["id"]))) {
                $error = "Invalid email or password.";
                auth_record_login_attempt($conn, $email_value, $clientIp, false);
                security_event_log($conn, "LOGIN_FAILED", "WARNING", $email_value, "Authentication rejected.", 30);
            } else {
                auth_record_login_attempt($conn, $email_value, $clientIp, true);
                auth_clear_login_failures($conn, $email_value, $clientIp);
                session_regenerate_id(true);

                $_SESSION["user_id"] = intval($user["id"]);
                pacc_capture($conn,intval($user["id"]));
                $_SESSION["full_name"] = $user["full_name"] ?? "";
                $_SESSION["email"] = $user["email"] ?? "";
                $_SESSION["role"] = strtoupper($user["role"] ?? "");
                $_SESSION["department"] = strtoupper($user["department"] ?? "");
                $_SESSION["branch"] = strtoupper($user["branch"] ?? "");
                $_SESSION["sc_tag"] = strtoupper($user["sc_tag"] ?? "");

                if ($_SESSION["role"] === "ADMIN") {
                    security_event_log($conn, "ADMIN_LOGIN_SUCCESS", "INFO", (string)$_SESSION["email"], "System Administrator signed in.", 5);
                }

                $loginTarget = strtoupper((string)($_SESSION["role"] ?? "")) === "STOCK_CONTROL_VIEWER"
                    ? "reports.php?type=jobs"
                    : "dashboard.php";
                $loginReturn = (string)($_SESSION["ordesk_login_return"] ?? "");
                unset($_SESSION["ordesk_login_return"]);
                if (preg_match('/^pmmd_tracking\.php\?tab=showcases&id=\d+$/', $loginReturn)) {
                    $loginTarget = $loginReturn;
                }
                header("Location: " . $loginTarget);
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- patch-v2.687: ORDESK PHP Sentry monitoring -->
    <meta charset="UTF-8">
    <title>ORDESK | Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">


    <!-- ORDESK favicon and browser branding -->
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260702">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260702">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260702">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260702">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260702">
    <link rel="manifest" href="assets/site.webmanifest?v=20260702">
    <meta name="theme-color" content="#075BCF">

    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif;
        }

        :root {
            --blue: #244a95;
            --blue2: #2e5dbd;
            --navy: #0b2453;
            --text: #17233c;
            --muted: #667085;
            --line: #dce7fa;
            --soft: #f5f8fd;
            --page: #eef3fa;
            --dark: #151b23;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: var(--page);
            color: var(--text);
            overflow-x: hidden;
        }

        .login-shell {
            width: 100%;
            min-height: 100vh;
            background: var(--page);
            overflow: hidden;
            position: relative;
        }

        .hero {
            min-height: 250px;
            padding: 46px clamp(42px, 8vw, 150px);
            background: linear-gradient(135deg, #173b80 0%, #244a95 58%, #2e5dbd 100%);
            position: relative;
            overflow: hidden;
        }

        .hero::before {
            content: "";
            position: absolute;
            right: 108px;
            top: -72px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: rgba(255,255,255,0.06);
        }

        .hero::after {
            content: "";
            position: absolute;
            right: 20px;
            top: 54px;
            width: 185px;
            height: 185px;
            border-radius: 50%;
            background: rgba(255,255,255,0.08);
        }

        .hero-content {
            position: relative;
            z-index: 2;
        }

        .login-brand {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 12px;
        }

        .login-brand-logo {
            width: min(430px, 78vw);
            max-height: 120px;
            object-fit: contain;
            display: block;
            filter: drop-shadow(0 12px 20px rgba(0,0,0,0.18));
        }

        .brand-title {
            margin: 0;
            color: #ffffff;
            font-size: 38px;
            line-height: 1.1;
            font-weight: 800;
            letter-spacing: -0.8px;
        }

        .brand-title.fallback-title {
            display: none;
        }

        .brand-subtitle {
            margin: 2px 0 24px;
            color: #e7efff;
            font-size: 15px;
            font-weight: 600;
            letter-spacing: 0.2px;
        }

        .role-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
        }

        .role-pill {
            min-width: 102px;
            height: 31px;
            padding: 0 20px;
            border-radius: 999px;
            background: #ffffff;
            color: var(--blue);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 800;
            box-shadow: 0 8px 18px rgba(0,0,0,0.10);
        }

        .main-area {
            width: min(1220px, calc(100% - 72px));
            margin: 0 auto;
            padding: 42px 0 72px;
            display: grid;
            grid-template-columns: minmax(0, 1fr) 390px;
            gap: 44px;
            align-items: start;
        }

        .workflow-card,
        .login-card {
            background: #ffffff;
            border-radius: 24px;
            box-shadow: 0 18px 38px rgba(25,59,122,0.08);
            border: 1px solid rgba(220,231,250,0.70);
        }

        .workflow-card {
            min-height: 365px;
            padding: 34px 36px;
        }

        .workflow-card h2 {
            margin: 0;
            font-size: 26px;
            color: var(--navy);
            letter-spacing: -0.3px;
        }

        .workflow-card .desc {
            margin: 11px 0 26px;
            color: var(--muted);
            font-size: 13px;
            font-weight: 600;
        }

        .module-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 24px;
        }

        .module-card {
            min-height: 64px;
            border: 1px solid var(--line);
            background: #fbfdff;
            border-radius: 13px;
            padding: 14px 18px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            text-align: center;
            transition: 0.18s ease;
        }

        .module-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(36,74,149,0.10);
        }

        .module-card b {
            color: var(--blue);
            font-size: 14px;
            line-height: 1.2;
        }

        .module-card span {
            color: #667085;
            font-size: 11px;
            font-weight: 700;
            margin-top: 8px;
            line-height: 1.25;
        }

        .department-access {
            margin-top: 26px;
            border: 1px solid var(--line);
            background: #fbfdff;
            border-radius: 14px;
            padding: 14px 18px;
        }

        @media (min-width: 1200px) and (min-height: 760px) {
            .main-area {
                padding-top: 46px;
            }

            .workflow-card,
            .login-card {
                min-height: 385px;
            }
        }

        .department-access b {
            display: block;
            color: var(--blue);
            font-size: 12px;
            margin-bottom: 8px;
        }

        .department-access span {
            color: #667085;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.35;
        }

        .login-card {
            padding: 48px 40px 32px;
            min-height: 365px;
            margin-top: 0;
        }

        .login-card h2 {
            margin: 0;
            color: var(--navy);
            font-size: 31px;
            letter-spacing: -0.5px;
            font-weight: 800;
        }

        .login-card .login-sub {
            margin: 10px 0 31px;
            color: #667085;
            font-size: 14px;
            font-weight: 500;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            color: #344054;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 7px;
        }

        .input {
            width: 100%;
            height: 49px;
            border: 1px solid #d6e0f3;
            border-radius: 12px;
            background: #ffffff;
            color: var(--text);
            font-size: 14px;
            padding: 0 16px;
            outline: none;
            transition: 0.16s ease;
        }

        .input::placeholder {
            color: #9aa6b7;
        }

        .input:focus {
            border-color: #2596f2;
            box-shadow: 0 0 0 3px rgba(37,150,242,0.13);
        }

        .login-btn {
            width: 100%;
            height: 52px;
            border: none;
            border-radius: 13px;
            margin-top: 10px;
            background: linear-gradient(135deg, #2e5dbd 0%, #244a95 100%);
            color: #ffffff;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 12px 26px rgba(36,74,149,0.22);
            transition: 0.16s ease;
        }

        .login-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(36,74,149,0.26);
        }

        .login-note {
            margin-top: 17px;
            color: #667085;
            font-size: 11px;
            line-height: 1.4;
            text-align: center;
            font-weight: 700;
        }

        .error-box {
            background: #ffe9e9;
            border: 1px solid #ffc9c9;
            color: #b42318;
            border-radius: 12px;
            padding: 11px 13px;
            margin-bottom: 18px;
            font-size: 12px;
            font-weight: 800;
            line-height: 1.4;
        }

        .footer {
            width: min(1220px, calc(100% - 72px));
            margin: -36px auto 20px;
            color: #98a2b3;
            font-size: 12px;
            font-weight: 700;
        }

        @media (max-width: 980px) {
            .hero {
                padding: 34px 28px;
            }

            .brand-title {
                font-size: 31px;
            }

            .login-brand-logo {
                width: min(360px, 82vw);
                max-height: 104px;
            }

            .main-area {
                width: calc(100% - 40px);
                padding: 28px 0 64px;
                grid-template-columns: 1fr;
            }

            .footer {
                width: calc(100% - 40px);
                margin: -34px auto 22px;
            }
        }

        @media (max-width: 620px) {
            .module-grid {
                grid-template-columns: 1fr;
            }

            .role-pill {
                min-width: auto;
            }

            .workflow-card,
            .login-card {
                padding: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="login-shell">
        <header class="hero">
            <div class="hero-content">
                <div class="login-brand">
                    <img
                        class="login-brand-logo"
                        src="assets/ordesk_login_logo.png"
                        alt="ORDESK - Office Request & Dispatch System"
                        onerror="this.style.display='none'; this.nextElementSibling.style.display='block';"
                    >
                    <h1 class="brand-title fallback-title">ORDESK</h1>
                    <p class="brand-subtitle">Centralized portal for branch, stock control, and department operations.</p>
                </div>

                <div class="role-pills">
                    <span class="role-pill">Admin</span>
                    <span class="role-pill">Stock Control</span>
                    <span class="role-pill">Branches</span>
                    <span class="role-pill">Departments</span>
                </div>
            </div>
        </header>

        <main class="main-area">
            <section class="workflow-card">
                <h2>One portal for every workflow</h2>
                <p class="desc">Designed for the current modules and future department features.</p>

                <div class="module-grid">
                    <div class="module-card">
                        <b>Pouch Delivery</b>
                        <span>Branch to SM tracking</span>
                    </div>

                    <div class="module-card">
                        <b>Display Asset</b>
                        <span>Stuchi movement flow</span>
                    </div>

                    <div class="module-card">
                        <b>Billing</b>
                        <span>Branch submissions</span>
                    </div>

                    <div class="module-card">
                        <b>Audit</b>
                        <span>Checking and findings</span>
                    </div>

                    <div class="module-card">
                        <b>HR</b>
                        <span>Employee workflows</span>
                    </div>

                    <div class="module-card">
                        <b>ADL</b>
                        <span>Area monitoring</span>
                    </div>
                </div>

                <div class="department-access">
                    <b>Department Access</b>
                    <span>Admin Office • Creatives / Marketing • Reports • Users • Activity Logs</span>
                </div>
            </section>

            <section class="login-card">
                <h2>Secure Login</h2>
                <p class="login-sub">Access your assigned workspace.</p>

                <?php if (!empty($error)): ?>
                    <div class="error-box"><?php echo h($error); ?></div>
                <?php endif; ?>

                <form method="POST" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input
                            class="input"
                            type="email"
                            id="email"
                            name="email"
                            placeholder="user@monitoring.com"
                            value="<?php echo h($email_value); ?>"
                            required
                            autofocus
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input
                            class="input"
                            type="password"
                            id="password"
                            name="password"
                            placeholder="••••••••"
                            required
                        >
                    </div>

                    <button type="submit" class="login-btn">Sign In to Workspace</button>

                    <p class="login-note">
                        Home changes based on role, branch, or department.
                    </p>
                </form>
            </section>
        </main>

        <div class="footer">
            © 2026 Ocampo’s Fine Jewellery. Internal Use Only. 1 Corinthians 10:31 "So whether you eat or drink or whatever you do, do all to the glory of God"
        </div>
    </div>
<?php if (($_GET["signed_out"] ?? "") === "1"): ?>
<script>
// Explicit logout only: stop background alerts on this (possibly shared) browser.
if ("serviceWorker" in navigator) {
    navigator.serviceWorker.getRegistration().then(function (r) { return r && r.pushManager.getSubscription(); })
        .then(function (s) { return s && s.unsubscribe(); }).catch(function () {});
}
</script>
<?php endif; ?>
</body>
</html>
