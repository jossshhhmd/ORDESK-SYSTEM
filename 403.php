<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();

http_response_code(403);

if (!function_exists("ordesk_error_h")) {
    function ordesk_error_h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
    }
}

$message = $ordeskErrorMessage ?? "Your account does not have permission to open this page.";
$isLoggedIn = !empty($_SESSION["user_id"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; letter-spacing: 0; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f7fb; color: #102a56; padding: 24px; }
        .error-shell { width: min(680px, 100%); background: #fff; border: 1px solid #dfe8f7; border-radius: 18px; box-shadow: 0 18px 45px rgba(15,35,80,.10); padding: 34px; }
        .brand { display: flex; align-items: center; gap: 12px; margin-bottom: 26px; color: #184995; font-weight: 900; }
        .mark { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; background: #eaf2ff; color: #184995; font-size: 22px; }
        .code { display: inline-flex; border-radius: 999px; padding: 8px 12px; background: #fee2e2; color: #991b1b; font-size: 12px; font-weight: 900; margin-bottom: 14px; }
        h1 { margin: 0 0 10px; color: #184995; font-size: 34px; line-height: 1.12; }
        p { margin: 0; color: #53647c; font-size: 16px; line-height: 1.55; font-weight: 700; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
        .btn { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; padding: 12px 16px; text-decoration: none; font-weight: 900; border: 1px solid #dbe7ff; color: #184995; background: #eef4ff; }
        .btn.primary { background: #2e5dbd; color: #fff; border-color: #2e5dbd; }
    </style>
</head>
<body>
    <main class="error-shell">
        <div class="brand">
            <span class="mark">!</span>
            <span>ORDESK</span>
        </div>
        <span class="code">403 ACCESS DENIED</span>
        <h1>This page is restricted.</h1>
        <p><?php echo ordesk_error_h($message); ?></p>
        <div class="actions">
            <a class="btn primary" href="<?php echo $isLoggedIn ? "dashboard.php" : "login.php"; ?>">
                <?php echo $isLoggedIn ? "Back to Home" : "Go to Login"; ?>
            </a>
            <?php if ($isLoggedIn): ?>
                <a class="btn" href="profile.php">View Profile</a>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
