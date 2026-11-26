<?php
/* Audit profile pictures: one private normalized JPEG per Directory employee (<employee_id>.jpg). No DB table.
 * Overwrite = last write wins via atomic rename of a fully written temp file. Requires GD. */
require_once __DIR__.'/access.php';
require_once __DIR__.'/audit_personnel.php';

const APH_MAX_BYTES = 2097152;
const APH_MAX_DIM = 4096;
const APH_SIZE = 512;

function aph_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/* Same containment rules as barcode feedback: outside the app folder and DOCUMENT_ROOT. $override is for tests only. */
function aph_store($override = null) {
    $app = realpath(dirname(__DIR__));
    $web = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: $app;
    $path = $override ?? dirname($web).'/ordesk-private/'.substr(hash('sha256', $app), 0, 16).'/'.adir_profile()['photo_dir'];
    $path = str_replace('\\', '/', (string)$path);
    $fail = 'Picture storage is unavailable. Contact your administrator.';
    if (!preg_match('~^(?:[A-Za-z]:/|/)~', $path) || preg_match('~(?:^|/)\.\.?(/|$)~', $path)) throw new RuntimeException($fail);
    $tail = []; $parent = $path;
    while (!is_dir($parent)) {
        $tail[] = basename($parent); $next = dirname($parent);
        if ($next === $parent) throw new RuntimeException($fail);
        $parent = $next;
    }
    $resolved = str_replace('\\', '/', (string)realpath($parent));
    if ($tail) $resolved .= '/'.implode('/', array_reverse($tail));
    foreach ([$app, $web] as $root) {
        $root = rtrim(str_replace('\\', '/', $root), '/'); $candidate = $resolved;
        if (PHP_OS_FAMILY === 'Windows') { $root = strtolower($root); $candidate = strtolower($candidate); }
        if ($candidate === $root || strpos($candidate, $root.'/') === 0) throw new RuntimeException($fail);
    }
    if (!is_dir($resolved) && !@mkdir($resolved, 0750, true) && !is_dir($resolved)) throw new RuntimeException($fail);
    if (!is_writable($resolved)) throw new RuntimeException($fail);
    return $resolved;
}

function aph_gd_ready() {
    foreach (['imagecreatetruecolor', 'imagecopyresampled', 'imagejpeg', 'imagecreatefromjpeg', 'getimagesize'] as $f) if (!function_exists($f)) return false;
    return true;
}

/* Why uploads are unavailable on this server, or '' when ready. */
function aph_unavailable() {
    if (!aph_gd_ready()) return 'Picture upload is not available on this server (PHP GD is not enabled). Ask your administrator.';
    try { aph_store(); } catch (Throwable $e) { return $e->getMessage(); }
    return '';
}

function aph_is_audit() { return ordesk_is_logged_in() && (in_array(ordesk_current_department(), adir_departments(), true) || ordesk_parent_manager_covers(adir_departments())); } // V2.965: department of the current directory profile
/* Writing another person's picture: effective Audit TC only (Manager and Admin excluded). */
function aph_can_write_other() { return aph_is_audit() && ordesk_raw_role() === 'TC'; }

/* The Directory employee explicitly linked to this user, or null. Throws when the link/code is inconsistent. */
function aph_self_employee($conn, $userId) {
    if (!aper_ready($conn)) return null;
    $e = aper_query($conn, 'SELECT d.* FROM '.adir_t('directory').' d JOIN '.adir_t('links').' l ON l.employee_id=d.id WHERE l.user_id=?', [$userId])[0] ?? null;
    if (!$e) return null;
    $u = aper_query($conn, 'SELECT id,employee_code FROM users WHERE id=?', [$userId])[0] ?? null;
    if (!$u || !aper_link_exists($conn, $e, $u)) return null;
    return $e;
}

function aph_can_read($conn, $employeeId) {
    if (!aph_is_audit() || $employeeId < 1) return false;
    if (adir_can_manage()) return true;
    try { $e = aph_self_employee($conn, (int)($_SESSION['user_id'] ?? 0)); } catch (Throwable $x) { return false; }
    return $e && (int)$e['id'] === $employeeId;
}

/* Authorize a save and return the target Directory employee. Never trusts client IDs for self saves. */
function aph_authorize_save($conn, $action, $postedId) {
    if (!aph_is_audit() || !aper_ready($conn)) throw new RuntimeException('Picture upload is not available for your account.');
    if (function_exists('ordesk_admin_is_view_mode') && ordesk_admin_is_view_mode()) throw new RuntimeException('Picture upload is not available in view-only mode.');
    if ($action === 'save_self') {
        try { $e = aph_self_employee($conn, (int)($_SESSION['user_id'] ?? 0)); }
        catch (Throwable $x) { $e = null; }
        if (!$e) throw new RuntimeException('Your account is not linked to a Directory employee. Ask your '.adir_profile()['label'].' Team Coordinator'.' or '.adir_profile()['label'].' Manager'.' to link your Employee Code.');
        return $e;
    }
    if ($action === 'save_employee') {
        if (!aph_can_write_other()) throw new RuntimeException('Only an '.adir_profile()['label'].' Team Coordinator'.' can change another person\'s picture.');
        $e = aper_query($conn, 'SELECT * FROM '.adir_t('directory').' WHERE id=?', [max(0, (int)$postedId)])[0] ?? null;
        if (!$e) throw new RuntimeException('Directory employee not found.');
        return $e;
    }
    throw new RuntimeException('Unknown picture action.');
}

function aph_path($employeeId, $override = null) { return aph_store($override).'/'.(int)$employeeId.'.jpg'; }

/* Versioned URL for the saved picture, or '' when there is none or the store cannot be read. */
function aph_url($employeeId) {
    try { $p = aph_path($employeeId); } catch (Throwable $e) { return ''; }
    return is_file($p) ? 'audit_profile_photo.php?employee_id='.(int)$employeeId.'&v='.filemtime($p).(adir_profile()['key'] !== 'audit' ? '&directory='.adir_profile()['key'] : '') : ''; // V2.967: non-Audit directory key
}

/* Validate and normalize an upload into 512x512 JPEG bytes. $checkUpload=false is for tests only. */
function aph_process($tmp, $name, $size, $error, $checkUpload = true) {
    if ($error === UPLOAD_ERR_NO_FILE) throw new InvalidArgumentException('Select a picture first.');
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new InvalidArgumentException('The picture is larger than 2 MiB. Choose a smaller file.');
    if ($error === UPLOAD_ERR_PARTIAL) throw new InvalidArgumentException('The upload was interrupted. Try again.');
    if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('Picture upload failed on the server. Contact your administrator.');
    if ($size < 1 || $size > APH_MAX_BYTES) throw new InvalidArgumentException('The picture must be between 1 byte and 2 MiB.');
    if ($checkUpload && !is_uploaded_file($tmp)) throw new InvalidArgumentException('The upload could not be verified. Try again.');
    if (!aph_gd_ready()) throw new RuntimeException('Picture upload is not available on this server (PHP GD is not enabled).');
    $info = @getimagesize($tmp);
    $types = [IMAGETYPE_JPEG => ['jpg', 'jpeg'], IMAGETYPE_PNG => ['png'], IMAGETYPE_WEBP => ['webp']];
    if (!$info || !isset($types[$info[2]])) throw new InvalidArgumentException('Use a JPG, PNG or WebP picture.');
    if (!in_array(strtolower(pathinfo((string)$name, PATHINFO_EXTENSION)), $types[$info[2]], true)) throw new InvalidArgumentException('The file extension does not match the picture type.');
    [$w, $h] = [(int)$info[0], (int)$info[1]];
    if ($w < 1 || $h < 1 || $w > APH_MAX_DIM || $h > APH_MAX_DIM) throw new InvalidArgumentException('The picture must be at most '.APH_MAX_DIM.' pixels on each side.');
    $limit = trim((string)ini_get('memory_limit')); $bytes = (int)$limit;
    if ($limit !== '-1' && $bytes > 0) {
        $unit = strtolower(substr($limit, -1)); $bytes *= $unit === 'g' ? 1073741824 : ($unit === 'm' ? 1048576 : ($unit === 'k' ? 1024 : 1));
        if (memory_get_usage() + $w * $h * 5 > $bytes * 0.9) throw new InvalidArgumentException('The picture is too large to process. Choose a smaller picture.');
    }
    $src = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($tmp) : ($info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($tmp) : (function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false));
    if (!$src) throw new InvalidArgumentException('The picture could not be read. It may be damaged or its format is not supported by this server.');
    // shortcut: only rotation-type EXIF orientations (3,6,8) are applied, mirrored ones are ignored.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $o = (int)(@exif_read_data($tmp)['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle && ($r = imagerotate($src, $angle, 0))) { imagedestroy($src); $src = $r; }
    }
    $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
    $out = imagecreatetruecolor(APH_SIZE, APH_SIZE);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), APH_SIZE, APH_SIZE, $side, $side);
    ob_start(); $ok = imagejpeg($out, null, 85); $jpeg = (string)ob_get_clean();
    imagedestroy($src); imagedestroy($out);
    if (!$ok || strlen($jpeg) < 100) throw new RuntimeException('The picture could not be processed.');
    return $jpeg;
}

function aph_log($conn, $action, array $employee, array $details) {
    aper_query($conn, "INSERT INTO activity_logs(user_id,user_email,role,branch,module,action,reference_code,details) VALUES(?,?,?,?,'".adir_profile()['module']."',?,?,?)",
        [(int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['email'] ?? ''), (string)($_SESSION['role'] ?? ''), (string)($_SESSION['branch'] ?? ''), $action, substr((string)$employee['employee_code'], 0, 100),
         json_encode($details + ['employee_id' => (int)$employee['id'], 'actor_user_id' => function_exists('ordesk_admin_actor_id') && ordesk_admin_actor_id() ? ordesk_admin_actor_id() : (int)($_SESSION['user_id'] ?? 0), 'effective_user_id' => (int)($_SESSION['user_id'] ?? 0)], JSON_UNESCAPED_UNICODE)]);
}

/* Write temp -> required log row -> atomic rename. Any failure before the rename leaves the current picture untouched. */
function aph_save($conn, array $employee, $jpeg, $mode, $store = null) {
    $dir = aph_store($store); $tmp = $dir.'/.tmp-'.bin2hex(random_bytes(12));
    if (@file_put_contents($tmp, $jpeg, LOCK_EX) !== strlen($jpeg)) { @unlink($tmp); throw new RuntimeException('Picture could not be saved. The current picture was not changed.'); }
    try { aph_log($conn, 'PROFILE_PHOTO_SAVE', $employee, ['mode' => $mode, 'bytes' => strlen($jpeg)]); }
    catch (Throwable $e) { @unlink($tmp); throw new RuntimeException('Picture could not be saved because the activity log failed. The current picture was not changed.'); }
    if (!@rename($tmp, $dir.'/'.(int)$employee['id'].'.jpg')) {
        @unlink($tmp);
        try { aph_log($conn, 'PROFILE_PHOTO_SAVE_FAILED', $employee, ['mode' => $mode]); } catch (Throwable $e) {}
        throw new RuntimeException('Picture could not be saved. The current picture was not changed.');
    }
}

/* Picture or initials. Failure falls back to initials through assets/audit_profile_photos.js. */
function aph_avatar_inner($employeeId, $name, $initials) {
    $url = aph_url($employeeId);
    return $url === '' ? aph_h($initials) : '<img class="aph-img" src="'.aph_h($url).'" alt="" loading="lazy" data-aph-employee="'.(int)$employeeId.'" data-initials="'.aph_h($initials).'">';
}

/* Sidebar avatar URL for the signed-in (effective) Audit user, or ''. One light link lookup, no schema scan;
 * audit_profile_photo.php still runs the full read authorization, and a refused image falls back to the icon. Never throws. */
function aph_sidebar_photo_url($conn) {
    // V2.965: every page renders the sidebar; read the photo of the session department's directory, then restore the page profile.
    $prev = adir_profile()['key']; adir_profile(adir_profile_for_department(function_exists('ordesk_current_department') ? ordesk_current_department() : ''));
    try {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if (!$conn || $uid < 1 || !aph_is_audit()) return '';
        $s = mysqli_prepare($conn, 'SELECT employee_id FROM '.adir_t('links').' WHERE user_id=?');
        mysqli_stmt_bind_param($s, 'i', $uid); mysqli_stmt_execute($s); mysqli_stmt_bind_result($s, $eid);
        $found = mysqli_stmt_fetch($s); mysqli_stmt_close($s);
        return $found ? aph_url((int)$eid) : '';
    } catch (Throwable $e) { return ''; } finally { adir_profile($prev); }
}

function aph_assets() {
    return '<!-- patch-v2.788-profile-photos --><!-- patch-v2.789-photo-centering --><!-- patch-profile-settings-ux --><!-- patch-profile-photo-sidebar-jd --><link rel="stylesheet" href="assets/audit_profile_photos.css?v=20261110"><script src="assets/audit_profile_photos.js?v=20261110" defer></script>';
}

/* Upload form. $action save_employee (TC, View Profile) or save_self (Profile Settings). */
function aph_form_html($action, $employeeId, $returnQuery = '') {
    $why = aph_unavailable();
    if ($why !== '') return '<p class="aph-note">'.aph_h($why).'</p>';
    $id = 'aph-file-'.$action.'-'.(int)$employeeId;
    return '<form class="aph-form" method="post" action="audit_profile_photo.php" enctype="multipart/form-data" data-aph-form>'.csrf_field()
        .'<input type="hidden" name="action" value="'.aph_h($action).'">'
        .(adir_profile()['key'] !== 'audit' ? '<input type="hidden" name="directory" value="'.aph_h(adir_profile()['key']).'">' : '')
        .($action === 'save_employee' ? '<input type="hidden" name="employee_id" value="'.(int)$employeeId.'"><input type="hidden" name="return_context" value="'.aph_h($returnQuery).'">' : '')
        .'<div class="aph-pick"><input class="aph-file" id="'.$id.'" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-ordesk-file-preview="off" aria-describedby="'.$id.'-name" required>'
        .'<label class="btn btn-light aph-choose" for="'.$id.'">Choose photo</label>'
        .'<small id="'.$id.'-name" class="aph-fname" data-aph-fname data-default="JPG, PNG or WebP, up to 2 MiB. Large photos are resized in your browser.">JPG, PNG or WebP, up to 2 MiB. Large photos are resized in your browser.</small></div>'
        .'<div class="aph-preview" hidden><canvas width="512" height="512" tabindex="0" role="group" aria-roledescription="photo crop editor" aria-label="Picture position" aria-describedby="'.$id.'-help '.$id.'-position" data-aph-crop></canvas>'
        .'<small id="'.$id.'-help">Drag the picture to position it, or use arrow keys (Shift for larger steps).</small>'
        .'<small id="'.$id.'-position" data-aph-position></small><button class="btn btn-light" type="button" data-aph-reset>Reset position</button></div>'
        .'<div class="aph-actions"><button class="btn btn-primary" type="submit" disabled>Save Picture</button><button class="btn btn-light" type="button" data-aph-cancel hidden>Cancel</button><small class="aph-hint">Choose a photo first to enable Save Picture.</small></div>'
        .'<p class="aph-status" role="status" aria-live="polite"></p></form>';
}
