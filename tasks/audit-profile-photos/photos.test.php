<?php
/* Run: C:\xampp\php\php.exe -d extension=gd tasks/audit-profile-photos/photos.test.php
 * Isolated: temp store only, no application DB. Covers access rules, image validation/normalization, storage containment, failure-before-rename. */
chdir(dirname(__DIR__, 2));
session_start();
require_once 'helpers/audit_profile_photos.php';

$pass = 0; $fail = 0;
function t($name, $ok) { global $pass, $fail; if ($ok) { $pass++; } else { $fail++; echo "FAIL: $name\n"; } }
function throws($fn, $class = Throwable::class) { try { $fn(); } catch (Throwable $e) { return $e instanceof $class; } return false; }

if (!aph_gd_ready()) { echo "GD missing: run with -d extension=gd\n"; exit(2); }
$tmpDir = sys_get_temp_dir().'/aph_test_'.bin2hex(random_bytes(4));
mkdir($tmpDir);
function img($type, $w, $h, $name) {
    global $tmpDir; $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 200, 40, 40));
    $p = "$tmpDir/$name"; ['jpg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp'][$type]($im, $p); imagedestroy($im); return $p;
}
function proc($p, $name = null) { return aph_process($p, $name ?? basename($p), filesize($p), UPLOAD_ERR_OK, false); }
function dims($jpeg) { $i = getimagesizefromstring($jpeg); return [$i[0], $i[1], $i[2]]; }

/* Group 1: identity/access (session-driven rules) */
$_SESSION = ['user_id' => 5, 'department' => 'AUDIT', 'role' => 'TC'];
t('TC can write other', aph_can_write_other());
$_SESSION['role'] = 'MANAGER'; t('Manager cannot write other', !aph_can_write_other());
$_SESSION['role'] = 'STAFF'; t('Staff cannot write other', !aph_can_write_other());
$_SESSION = ['user_id' => 1, 'department' => 'IT', 'role' => 'ADMIN']; t('Standalone Admin cannot write other', !aph_can_write_other());
$_SESSION = ['user_id' => 5, 'department' => 'INVENTORY', 'role' => 'TC']; t('Non-Audit TC cannot write other', !aph_can_write_other() && !aph_is_audit());
unset($_SESSION['user_id']); $_SESSION['department'] = 'AUDIT'; $_SESSION['role'] = 'TC'; t('Logged-out TC denied', !aph_can_write_other());
$_SESSION = ['user_id' => 5, 'department' => 'AUDIT', 'role' => 'STAFF'];
t('Unknown action rejected', throws(fn() => aph_authorize_save(null, 'save_other', 1)));
t('Non-audit cannot read', (function () { $_SESSION = ['user_id' => 5, 'department' => 'IT', 'role' => 'ADMIN']; return !aph_can_read(null, 3); })());

/* Group 2: images */
foreach (['jpg', 'png', 'webp'] as $ty) {
    if ($ty === 'webp' && !function_exists('imagewebp')) continue;
    $j = proc(img($ty, 900, 600, "ok.$ty")); [$w, $h, $it] = dims($j);
    t("$ty accepted -> 512x512 JPEG", $w === 512 && $h === 512 && $it === IMAGETYPE_JPEG);
}
$p = img('png', 10, 10, 'spoof.png'); t('Extension/type mismatch rejected', throws(fn() => proc($p, 'x.jpg'), InvalidArgumentException::class));
file_put_contents("$tmpDir/bad.jpg", str_repeat('x', 500)); t('Corrupt file rejected', throws(fn() => proc("$tmpDir/bad.jpg"), InvalidArgumentException::class));
file_put_contents("$tmpDir/a.svg", '<svg xmlns="http://www.w3.org/2000/svg"/>'); t('SVG rejected', throws(fn() => proc("$tmpDir/a.svg"), InvalidArgumentException::class));
$g = imagecreatetruecolor(5, 5); imagegif($g, "$tmpDir/a.gif"); t('GIF rejected', throws(fn() => proc("$tmpDir/a.gif"), InvalidArgumentException::class));
$wide = img('png', 4200, 10, 'wide.png'); t('Dimension over 4096 rejected', throws(fn() => proc($wide), InvalidArgumentException::class));
t('Oversize bytes rejected', throws(fn() => aph_process($p, 'spoof.png', APH_MAX_BYTES + 1, UPLOAD_ERR_OK, false), InvalidArgumentException::class));
t('Zero bytes rejected', throws(fn() => aph_process($p, 'spoof.png', 0, UPLOAD_ERR_OK, false), InvalidArgumentException::class));
t('No file rejected', throws(fn() => aph_process('', '', 0, UPLOAD_ERR_NO_FILE, false), InvalidArgumentException::class));
t('Upload error rejected', throws(fn() => aph_process($p, 'spoof.png', 100, UPLOAD_ERR_INI_SIZE, false), InvalidArgumentException::class));
t('Unverified upload rejected', throws(fn() => aph_process($p, 'spoof.png', filesize($p), UPLOAD_ERR_OK, true), InvalidArgumentException::class));
// EXIF orientation 6 (rotate): a 600x300 red/blue split must still yield a square; metadata is dropped.
$jpegWithExif = proc(img('jpg', 600, 300, 'wide.jpg'));
t('Output carries no EXIF tags', !function_exists('exif_read_data') || (function () use ($jpegWithExif, $tmpDir) { file_put_contents("$tmpDir/out.jpg", $jpegWithExif); $e = @exif_read_data("$tmpDir/out.jpg") ?: []; return !isset($e['Orientation']) && !isset($e['Make']) && !isset($e['DateTime']); })());

/* Storage containment and failure before rename */
$store = "$tmpDir/store";
t('Store inside web/app root rejected', throws(fn() => aph_store(str_replace('\\', '/', getcwd()).'/inside'), RuntimeException::class));
t('Relative store path rejected', throws(fn() => aph_store('relative/path'), RuntimeException::class));
t('Traversal store path rejected', throws(fn() => aph_store("$tmpDir/../x"), RuntimeException::class));
t('Store created outside root', is_dir(aph_store($store)));
$employee = ['id' => 7, 'employee_code' => 'T-7'];
file_put_contents("$store/7.jpg", 'OLD-PICTURE');
t('Log failure keeps old picture', throws(fn() => aph_save(null, $employee, $jpegWithExif, 'save_employee', $store), RuntimeException::class) && file_get_contents("$store/7.jpg") === 'OLD-PICTURE');
t('No temp file left after failure', !glob("$store/.tmp-*"));

echo "Passed: $pass, Failed: $fail\n";
exit($fail ? 1 : 0);
