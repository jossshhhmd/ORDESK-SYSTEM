<?php
/* Clean URLs check (CLI only). Private php -S server (serves index.php for unknown paths, like Nginx try_files) on a
   schema-only scratch DB with one fake admin; the scratch DB and session files are removed at the end.
   Every root page: (1) page visit to /x.php redirects to /x, (2) /x answers like /x.php, anonymous and as admin. GET only. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8127;
$db = 'ordesk_chk_url_' . bin2hex(random_bytes(4));
$fail = []; $pass = 0;
function ok($c, $l) { global $fail, $pass; if ($c) $pass++; else $fail[] = $l; }
$proc = null;
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES (1,'ZZ Test Admin','zz@test.local','ADMIN','','','ACTIVE')");
    putenv('ORDESK_DB_NAME=' . $db);
    // Array form: no cmd.exe wrapper, so proc_terminate really stops the server.
    $cmd = [PHP_BINARY, '-d', 'auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php', '-S', "127.0.0.1:$port", '-t', $root];
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);

    $admin = json_encode(['user_id' => 1, 'email' => 'zz@test.local', 'full_name' => 'ZZ Test Admin', 'role' => 'ADMIN', 'department' => '', 'branch' => '']);
    $req = function ($path, $who = null, $headers = '', $post = null) use ($port) {
        $h = $headers . ($who ? "X-Test-User: $who\r\n" : '');
        $o = ['method' => $post === null ? 'GET' : 'POST', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60];
        if ($post !== null) { $h .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['content'] = http_build_query($post); }
        $o['header'] = $h;
        $body = @file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => $o]));
        $hd = $http_response_header ?? []; $code = 0; $loc = '';
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        foreach ($hd as $line) if (stripos($line, 'Location:') === 0) $loc = trim(substr($line, 9));
        return [$code, $loc, (string)$body];
    };
    // Per-request noise (tokens, clocks, generated ids) must not count as a difference.
    $norm = function ($s) {
        // signed report payloads are base64 JSON with issue times inside: compare their decoded content
        $s = preg_replace_callback('/eyJ[A-Za-z0-9+\/_-]{40,}={0,2}/', function ($m) { return (string)base64_decode(strtr($m[0], '-_', '+/')); }, $s);
        $s = preg_replace('/[a-f0-9]{16,}/i', 'H', $s);
        $s = preg_replace('/\b\d+(\.\d+)?\s?(ms|MB|KB)\b/', 'M', $s);
        $s = preg_replace('/(nonce|token|signature|csrf)([^"\'<>]{0,12}["\']\s*(value|content)?\s*[=:]\s*["\'])[^"\']*/i', '$1$2T', $s);
        $s = preg_replace('/\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?([+-]\d{2}:\d{2}|Z)?/', 'D', $s);
        return preg_replace('/\b\d{1,2}:\d{2}(:\d{2})?\s?(AM|PM)?\b|\b1[78]\d{8,11}\b/i', 'C', $s);
    };
    $diff = function ($a, $b) { // the text around the first differing byte
        $i = 0; $n = min(strlen($a), strlen($b));
        while ($i < $n && $a[$i] === $b[$i]) $i++;
        return "at $i: [" . substr($a, max(0, $i - 80), 200) . "] vs [" . substr($b, max(0, $i - 80), 200) . "]";
    };

    [$c, , $b] = $req('/dashboard', $admin);
    ok($c === 200 && strpos($b, 'ZZ Test Admin') !== false, "admin session renders dashboard on the scratch DB (HTTP $c)");

    $pages = []; $skipped = []; $noRedirect = []; $codes = [];
    foreach (glob($root . '/*.php') as $file) {
        $page = basename($file, '.php');
        if ($page === 'index' || (count($argv) > 1 && !in_array($page, $argv, true))) continue; // args = only these pages
        if (in_array($page, ['audit_dashboard_dataset', 'pmmd_tracking_view'], true)) continue; // include fragments, not pages
        if (preg_match('/telegram|webhook|worker|^push_/', $page)) { $skipped[] = $page; continue; } // talk to outside services
        $pages[] = $page;
        [$c, $loc] = $req("/$page.php?probe=1", null, "Sec-Fetch-Dest: document\r\n");
        if (!($c === 302 && $loc === "/$page?probe=1")) $noRedirect[] = "$page($c $loc)";
        foreach (['anon' => null, 'admin' => $admin] as $label => $who) {
            [$c1, $l1, $b1] = $req("/$page.php", $who);
            [$c2, $l2, $b2] = $req("/$page", $who);
            // this page prints its own query timings, which differ on every request
            if ($page === 'adjustment_performance_check') { $b1 = preg_replace('/\d+\.\d+/', 'T', $b1); $b2 = preg_replace('/\d+\.\d+/', 'T', $b2); }
            $same = $c1 === $c2 && $l1 === $l2 && $norm($b1) === $norm($b2);
            if (!$same) { // retry once: first visit can consume a flash message or create a row
                [$c1, $l1, $b1] = $req("/$page.php", $who);
                [$c2, $l2, $b2] = $req("/$page", $who);
                if ($page === 'adjustment_performance_check') { $b1 = preg_replace('/\d+\.\d+/', 'T', $b1); $b2 = preg_replace('/\d+\.\d+/', 'T', $b2); }
                $same = $c1 === $c2 && $l1 === $l2 && $norm($b1) === $norm($b2);
            }
            ok($same, "$page [$label]: .php $c1 $l1 vs clean $c2 $l2 " . ($c1 === $c2 ? $diff($norm($b1), $norm($b2)) : ''));
            if ($label === 'admin') $codes[$c2] = ($codes[$c2] ?? 0) + 1;
        }
    }
    ok(!$noRedirect, 'page visit to .php did not redirect: ' . implode(', ', $noRedirect));

    // Untouched traffic: fetch, iframe, POST.
    foreach (["Sec-Fetch-Dest: empty\r\n", "Sec-Fetch-Dest: iframe\r\n", ''] as $h) {
        [$c, $loc] = $req('/dashboard.php', $admin, $h);
        ok($c === 200, 'non-visit request keeps .php: ' . trim($h) . " HTTP $c $loc");
    }
    // Real session cookie + CSRF token, so the POST reaches the credential check.
    $post = function ($path) use ($req, $port) {
        $form = @file_get_contents("http://127.0.0.1:$port$path");
        preg_match('/name="csrf_token"[^>]*value="([^"]+)"/', (string)$form, $t);
        preg_match('/Set-Cookie:\s*([^;]+)/i', implode("\n", $http_response_header ?? []), $k);
        return $req($path, null, "Sec-Fetch-Dest: document\r\nCookie: " . ($k[1] ?? '') . "\r\n",
            ['email' => 'nobody@test.local', 'password' => 'x', 'csrf_token' => $t[1] ?? '']);
    };
    [$p1, $pl1] = $post('/login.php');
    [$p2, $pl2] = $post('/login');
    ok($p1 === $p2 && $pl1 === $pl2 && $p1 === 200, "login POST same on both forms ($p1/$p2)");

    // Router refuses anything that is not a root page.
    foreach (['abc123', 'index', 'helpers/bootstrap', 'config/database', 'dashboard/', '..%2findex', 'dashboard%00', 'tasks'] as $x) {
        [$c, , $b] = $req("/$x", $admin);
        ok($c === 404 || ($x === 'tasks' && $c !== 200), "/$x refused (HTTP $c)");
    }
    [$c, $loc] = $req('//evil.example/dashboard.php', null, "Sec-Fetch-Dest: document\r\n");
    ok(strpos($loc, 'evil') === false, "no off-site redirect ($c $loc)");

    echo count($pages) . ' pages; skipped (outside services, redirect logic only shared): ' . implode(', ', $skipped) . "\n";
    echo 'admin status codes on clean URLs: ' . json_encode($codes) . "\n";
} finally {
    if ($proc) { proc_terminate($proc); proc_close($proc); }
    foreach (glob(sys_get_temp_dir() . '/sess_chkhttp*') ?: [] as $f) @unlink($f);
    exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
}
foreach ($fail as $f) echo "FAIL: $f\n";
echo "$pass passed, " . count($fail) . " failed\n";
exit($fail ? 1 : 0);
