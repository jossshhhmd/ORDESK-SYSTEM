<?php
/* V2.1012: encrypted copy of each account's CURRENT password so System Admin / MIS can look it up after the user changes it.
 * AES-256-GCM, bound to the user id (a copied row for another user will not decrypt). Key lives in private_storage/credential_key.php
 * (PHP file that returns the key, so a web server that ignores .htaccess still cannot serve it; never in the DB, git or a patch ZIP).
 * Login still uses users.password_hash only; this table is never read for authentication.
 * shortcut: a password set by editing the DB directly is not captured; the viewer then shows "Not captured yet". */
function cvault_key() {
    static $key = null;
    if ($key !== null) return $key;
    $file = dirname(__DIR__) . '/private_storage/credential_key.php';
    $read = function () use ($file) { $h = is_file($file) ? include $file : ''; return (is_string($h) && preg_match('/^[0-9a-f]{64}$/', $h)) ? $h : null; };
    $hex = $read();
    if ($hex === null) {
        // An existing but unreadable/invalid key file is never overwritten (that would orphan every stored password).
        if (is_file($file) && filesize($file) > 0) throw new RuntimeException('Credential vault key file is invalid. Restore it from backup.');
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) throw new RuntimeException('Credential vault key folder is not writable.');
        $h = @fopen($file, 'x'); // exclusive create: a second first-time request cannot replace the key
        if ($h) { $hex = bin2hex(random_bytes(32)); fwrite($h, "<?php\nreturn '" . $hex . "';\n"); fclose($h); @chmod($file, 0600); }
        else { usleep(200000); $hex = $read(); }
        if ($hex === null) throw new RuntimeException('Credential vault key could not be created.');
    }
    return $key = hex2bin($hex);
}
function cvault_ensure($conn) {
    // Same statement as migrations/V2_1012_user_credential_vault.sql. Call at page start, never inside a transaction (DDL commits).
    if (!mysqli_query($conn, "CREATE TABLE IF NOT EXISTS user_credential_vault (user_id INT NOT NULL PRIMARY KEY, secret TEXT NOT NULL, updated_by INT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        error_log('ORDESK credential vault schema: ' . mysqli_error($conn));
        return false;
    }
    return true;
}
/** Store the current password for a user. Never throws and never blocks a password change; on any failure the old copy is removed so the viewer cannot show a stale password. */
function cvault_store($conn, $userId, $plain) {
    $userId = (int)$userId;
    try {
        if ($userId <= 0 || (string)$plain === '') throw new RuntimeException('bad input');
        $iv = random_bytes(12); $tag = '';
        $ct = openssl_encrypt((string)$plain, 'aes-256-gcm', cvault_key(), OPENSSL_RAW_DATA, $iv, $tag, 'u' . $userId, 16);
        if ($ct === false) throw new RuntimeException('encrypt failed');
        $secret = 'v1:' . base64_encode($iv . $tag . $ct);
        $by = (int)($_SESSION['user_id'] ?? 0);
        $st = mysqli_prepare($conn, 'INSERT INTO user_credential_vault (user_id, secret, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE secret=VALUES(secret), updated_by=VALUES(updated_by)');
        if (!$st) throw new RuntimeException('prepare failed');
        mysqli_stmt_bind_param($st, 'isi', $userId, $secret, $by);
        if (!mysqli_stmt_execute($st)) throw new RuntimeException('save failed');
        return true;
    } catch (Throwable $e) {
        error_log('ORDESK credential vault store: ' . $e->getMessage());
        if ($userId > 0) @mysqli_query($conn, 'DELETE FROM user_credential_vault WHERE user_id=' . $userId);
        return false;
    }
}
function cvault_has($conn, $userId) {
    $r = @mysqli_query($conn, 'SELECT 1 FROM user_credential_vault WHERE user_id=' . (int)$userId);
    return $r && mysqli_num_rows($r) > 0;
}
/** Decrypt the stored password, or null when none is captured / it cannot be decrypted. Callers must check cvault_can_view() first and log. */
function cvault_reveal($conn, $userId) {
    $userId = (int)$userId;
    $r = @mysqli_query($conn, 'SELECT secret FROM user_credential_vault WHERE user_id=' . $userId);
    $row = $r ? mysqli_fetch_assoc($r) : null;
    if (!$row || strpos($row['secret'], 'v1:') !== 0) return null;
    $raw = base64_decode(substr($row['secret'], 3), true);
    if ($raw === false || strlen($raw) < 29) return null;
    try {
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', cvault_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'u' . $userId);
    } catch (Throwable $e) { return null; }
    return $plain === false ? null : $plain;
}
/** System Admin (also while "acting as" someone) or MIS Team Coordinator / Manager. Everyone else, including the Manpower Planning Manager, is refused. */
function cvault_can_view() {
    if (!function_exists('ordesk_is_logged_in') || !ordesk_is_logged_in()) return false;
    if (strtoupper(trim((string)($_SESSION['role'] ?? ''))) === 'ADMIN') return true;
    if (function_exists('ordesk_admin_actor_id') && ordesk_admin_actor_id() > 0) return true;
    return in_array(ordesk_current_department(), ['MIS', 'MANAGEMENT INFORMATION SYSTEM', 'MANAGEMENT INFORMATION SYSTEMS'], true)
        && in_array(ordesk_raw_role(), ['TC', 'MANAGER'], true);
}
/** System Admin may view any account; MIS TC/Manager only STAFF accounts (never Managers, CEO, TCs or Admin: that would be a way to sign in as them). */
function cvault_can_view_target($targetRole) {
    if (strtoupper(trim((string)($_SESSION['role'] ?? ''))) === 'ADMIN' || (function_exists('ordesk_admin_actor_id') && ordesk_admin_actor_id() > 0)) return true;
    return cvault_can_view() && strtoupper(trim((string)$targetRole)) === 'STAFF';
}
/** Every reveal is written to activity_logs (who looked at whose password). Returns false when it could not be logged. */
function cvault_log_reveal($conn, $targetUserId, $targetEmail) {
    $uid = (int)($_SESSION['user_id'] ?? 0); $email = (string)($_SESSION['email'] ?? ''); $role = (string)($_SESSION['role'] ?? '');
    $branch = (string)($_SESSION['branch'] ?? ''); $module = 'USER_MANAGEMENT'; $action = 'VIEW_PASSWORD'; $ref = (string)$targetEmail;
    $actor = function_exists('ordesk_admin_actor_id') && ordesk_admin_actor_id() > 0 ? ' (System Admin acting as this user, actor user_id=' . ordesk_admin_actor_id() . ')' : '';
    $details = 'Viewed stored password of user_id=' . (int)$targetUserId . $actor . '.';
    $st = @mysqli_prepare($conn, 'INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,?,?,?,?)');
    if (!$st) return false;
    mysqli_stmt_bind_param($st, 'isssssss', $uid, $email, $role, $branch, $module, $action, $ref, $details);
    return @mysqli_stmt_execute($st);
}
/** Random temp password that passes ordesk_validate_password_policy (14 chars, all four classes). */
function cvault_generate_password($email = '', $fullName = '') {
    $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%*?'];
    for ($try = 0; $try < 20; $try++) {
        $chars = []; foreach ($sets as $s) $chars[] = $s[random_int(0, strlen($s) - 1)];
        $all = implode('', $sets); while (count($chars) < 14) $chars[] = $all[random_int(0, strlen($all) - 1)];
        for ($i = count($chars) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]]; }
        $pw = implode('', $chars);
        if (!function_exists('ordesk_validate_password_policy') || ordesk_validate_password_policy($pw, $email, $fullName)[0]) return $pw;
    }
    throw new RuntimeException('Could not generate a password.');
}
/** first.last@2log.ordesk from a directory name ("LAST, FIRST M." or "First Middle Last"); adds 2, 3... when taken. */
function cvault_email_for_name($conn, $fullName) {
    $name = trim((string)$fullName);
    if (strpos($name, ',') !== false) { [$last, $rest] = array_map('trim', explode(',', $name, 2)); $name = $rest . ' ' . $last; }
    $ascii = function_exists('iconv') ? (@iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name) : $name;
    $parts = array_values(array_filter(preg_split('/[^a-z0-9]+/', strtolower($ascii))));
    if (count($parts) === 0) throw new RuntimeException('Directory name is empty; cannot create an email.');
    $local = count($parts) > 1 ? $parts[0] . '.' . $parts[count($parts) - 1] : $parts[0];
    $local = substr($local, 0, 60);
    for ($n = 1; $n < 100; $n++) {
        $email = $local . ($n > 1 ? $n : '') . '@2log.ordesk';
        $st = mysqli_prepare($conn, 'SELECT id FROM users WHERE email=? LIMIT 1');
        mysqli_stmt_bind_param($st, 's', $email); mysqli_stmt_execute($st);
        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($st))) return $email;
    }
    throw new RuntimeException('Could not find a free email for this name.');
}
