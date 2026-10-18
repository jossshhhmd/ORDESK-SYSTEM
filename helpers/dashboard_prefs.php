<?php
/* V2.660: per-user dashboard preferences (chart colours, Graph Options, palettes) kept on the server, so they survive a reload,
 * logout / login, cleared browser data and another PC. One row per user + preference key. Additive: the table is created at run time
 * (CREATE TABLE IF NOT EXISTS); no existing table or data is touched. The browser's localStorage stays as a fast cache / fallback. */

if (!function_exists('dpref_ensure_table')) {
    function dpref_ensure_table($conn): bool
    {
        if (!($conn instanceof mysqli)) return false;
        static $ready = null;
        if ($ready !== null) return $ready;
        // Cheap check first, so a normal page load never runs DDL.
        $probe = @mysqli_query($conn, 'SELECT 1 FROM dashboard_user_prefs LIMIT 1');
        if ($probe) { mysqli_free_result($probe); return $ready = true; }
        // The table is missing. If this account was not allowed to create it a moment ago, do not try again on every page for 10 minutes:
        // the dashboards simply keep using the browser copy (localStorage), with no message to the user.
        if (isset($_SESSION['dpref_unavailable_at']) && time() - (int) $_SESSION['dpref_unavailable_at'] < 600) return $ready = false;
        $ok = @mysqli_query($conn, 'CREATE TABLE IF NOT EXISTS dashboard_user_prefs (
            user_id BIGINT UNSIGNED NOT NULL,
            pref_key VARCHAR(160) NOT NULL,
            module VARCHAR(32) NOT NULL DEFAULT \'\',
            pref_value MEDIUMTEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, pref_key),
            KEY idx_dashboard_user_prefs_module (user_id, module)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        if (!$ok && session_status() === PHP_SESSION_ACTIVE) $_SESSION['dpref_unavailable_at'] = time();
        return $ready = (bool) $ok;
    }
}

if (!function_exists('dpref_valid_key')) {
    function dpref_valid_key($key): bool
    {
        return is_string($key) && strlen($key) >= 3 && strlen($key) <= 160 && preg_match('/^(ordesk|acal_)[A-Za-z0-9._:\-]*$/', $key) === 1;
    }
}

if (!function_exists('dpref_load')) {
    /* Every saved preference of one user: [key => string]. Capped, so a page can never be flooded. */
    function dpref_load($conn, int $userId): array
    {
        if ($userId <= 0 || !dpref_ensure_table($conn)) return [];
        $out = [];
        $stmt = @mysqli_prepare($conn, 'SELECT pref_key, pref_value FROM dashboard_user_prefs WHERE user_id = ? ORDER BY updated_at DESC LIMIT 300');
        if (!$stmt) return [];
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_bind_result($stmt, $key, $value);
            while (mysqli_stmt_fetch($stmt)) $out[$key] = $value;
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

if (!function_exists('dpref_save')) {
    function dpref_save($conn, int $userId, string $module, string $key, string $value): bool
    {
        if ($userId <= 0 || !dpref_valid_key($key) || strlen($value) > 30000 || !dpref_ensure_table($conn)) return false;
        $count = 0;
        if ($stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM dashboard_user_prefs WHERE user_id = ? AND pref_key <> ?')) {
            mysqli_stmt_bind_param($stmt, 'is', $userId, $key);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_bind_result($stmt, $count);
            mysqli_stmt_fetch($stmt);
            mysqli_stmt_close($stmt);
        }
        if ($count >= 500) return false;
        $stmt = mysqli_prepare($conn, 'INSERT INTO dashboard_user_prefs (user_id, pref_key, module, pref_value) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE module = VALUES(module), pref_value = VALUES(pref_value)');
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 'isss', $userId, $key, $module, $value);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return (bool) $ok;
    }
}

if (!function_exists('dpref_remove')) {
    function dpref_remove($conn, int $userId, string $key): bool
    {
        if ($userId <= 0 || !dpref_valid_key($key) || !dpref_ensure_table($conn)) return false;
        $stmt = mysqli_prepare($conn, 'DELETE FROM dashboard_user_prefs WHERE user_id = ? AND pref_key = ?');
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 'is', $userId, $key);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return (bool) $ok;
    }
}
