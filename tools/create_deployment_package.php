<?php
/*
ORDESK CLI deployment package helper.
Run from the project root:
  php tools/create_deployment_package.php
*/

if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("This tool can only be run from the command line.");
}

set_time_limit(0);

if (!class_exists("ZipArchive")) {
    fwrite(STDERR, "PHP ZipArchive extension is required to create the deployment package." . PHP_EOL);
    exit(1);
}

$root = realpath(__DIR__ . "/..");
$outputDir = $root . DIRECTORY_SEPARATOR . "deployment_exports";

if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true)) {
    fwrite(STDERR, "Failed creating deployment_exports directory." . PHP_EOL);
    exit(1);
}

$timestamp = date("Ymd_His");
$zipPath = $outputDir . DIRECTORY_SEPARATOR . "ordesk_code_package_" . $timestamp . ".zip";
$zip = new ZipArchive();

if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Failed creating deployment package." . PHP_EOL);
    exit(1);
}

function packageRelativePath($root, $path) {
    $relative = substr($path, strlen($root) + 1);
    return str_replace(DIRECTORY_SEPARATOR, "/", $relative);
}

function packageShouldSkipFile($relativePath) {
    $relativePath = str_replace("\\", "/", $relativePath);
    $parts = explode("/", $relativePath);
    $first = $parts[0] ?? "";
    $basename = basename($relativePath);

    if (in_array($first, [".git", ".agents", ".codex", "deployment_exports"], true)) {
        return true;
    }

    if (in_array($basename, [".DS_Store", "Thumbs.db"], true)) {
        return true;
    }

    if ($first === "uploads") {
        return $basename !== ".htaccess";
    }

    if ($first === "private_storage") {
        return $basename !== ".htaccess";
    }

    return false;
}

function packageLatestFile($directory, $pattern) {
    $files = glob($directory . DIRECTORY_SEPARATOR . $pattern);
    if (!$files) {
        return "";
    }

    usort($files, function ($a, $b) {
        return filemtime($b) <=> filemtime($a);
    });

    return $files[0];
}

$storageDirs = [
    "uploads",
    "uploads/pouch_attachments",
    "uploads/billing_attachments",
    "uploads/card_ticketing",
    "uploads/jobs",
    "uploads/hr_requests",
    "uploads/hr_inventory",
    "uploads/audit",
    "uploads/creatives",
    "private_storage",
    "private_storage/HR",
    "private_storage/CREATIVES",
    "private_storage/BILLING",
    "private_storage/AUDIT",
    "private_storage/ADMIN_OFFICE",
    "private_storage/STOCK_CONTROL",
    "private_storage/CREATIVE_MATERIALS"
];

foreach ($storageDirs as $dir) {
    $zip->addEmptyDir($dir);
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

$fileCount = 0;
foreach ($iterator as $item) {
    $path = $item->getPathname();
    $relative = packageRelativePath($root, $path);

    if ($item->isDir()) {
        if (!packageShouldSkipFile($relative)) {
            $zip->addEmptyDir($relative);
        }
        continue;
    }

    if (packageShouldSkipFile($relative)) {
        continue;
    }

    $zip->addFile($path, $relative);
    $fileCount++;
}

$latestSql = packageLatestFile($outputDir, "*.sql");
if ($latestSql !== "") {
    $zip->addFile($latestSql, "_database/" . basename($latestSql));
}

$zip->close();

echo "Deployment package created: " . $zipPath . PHP_EOL;
echo "Files included: " . $fileCount . PHP_EOL;
echo $latestSql !== ""
    ? "Included SQL backup: " . basename($latestSql) . PHP_EOL
    : "No SQL backup included. Run tools/export_database.php before packaging if needed." . PHP_EOL;
?>
