<?php
/* PATCH 322: Keep MySQL session timestamps aligned with ORDESK Asia/Manila application time. */
require_once __DIR__ . "/../helpers/bootstrap.php";

$host = ordesk_env("ORDESK_DB_HOST", "localhost");
$user = ordesk_env("ORDESK_DB_USER", "root");
$password = ordesk_env("ORDESK_DB_PASS", "");
$database = ordesk_env("ORDESK_DB_NAME", "monitoring_system");
$port = intval(ordesk_env("ORDESK_DB_PORT", "3306"));

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect($host, $user, $password, $database, $port);

if (!$conn) {
    http_response_code(500);

    if (PHP_SAPI === "cli") {
        fwrite(STDERR, "Database connection failed: " . mysqli_connect_error() . PHP_EOL);
        exit(1);
    }

    if (ordesk_is_production()) {
        exit("Database connection failed. Please contact the system administrator.");
    }

    die("Database connection failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");
// Use a numeric offset so this works even when MySQL timezone-name tables are not installed.
@mysqli_query($conn, "SET time_zone = '+08:00'");

// PATCH 254: central Admin Access session registry.
require_once __DIR__ . "/../helpers/admin_user_control.php";
ordesk_admin_register_session($conn);
?>
