<?php
/*
ORDESK CLI database export helper.
Run from the project root:
  php tools/export_database.php
*/

if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("This tool can only be run from the command line.");
}

require_once __DIR__ . "/../helpers/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

set_time_limit(0);

function exportQuoteIdentifier($name) {
    return "`" . str_replace("`", "``", (string)$name) . "`";
}

function exportSqlValue($conn, $value) {
    if ($value === null) {
        return "NULL";
    }

    return "'" . mysqli_real_escape_string($conn, (string)$value) . "'";
}

function exportWrite($handle, $text) {
    if (fwrite($handle, $text) === false) {
        throw new RuntimeException("Failed writing SQL backup file.");
    }
}

$root = realpath(__DIR__ . "/..");
$outputDir = $root . DIRECTORY_SEPARATOR . "deployment_exports";

if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true)) {
    throw new RuntimeException("Failed creating deployment_exports directory.");
}

$dbName = ordesk_env("ORDESK_DB_NAME", "monitoring_system");
$timestamp = date("Ymd_His");
$outputFile = $outputDir . DIRECTORY_SEPARATOR . "ordesk_database_" . $timestamp . ".sql";
$handle = fopen($outputFile, "wb");

if (!$handle) {
    throw new RuntimeException("Failed opening SQL backup output file.");
}

$tableRows = mysqli_query($conn, "SHOW FULL TABLES");

if (!$tableRows) {
    throw new RuntimeException("Failed listing database tables: " . mysqli_error($conn));
}

$tables = [];
while ($row = mysqli_fetch_array($tableRows, MYSQLI_NUM)) {
    $tableName = $row[0] ?? "";
    $tableType = strtoupper((string)($row[1] ?? ""));

    if ($tableName !== "" && $tableType === "BASE TABLE") {
        $tables[] = $tableName;
    }
}

exportWrite($handle, "-- ORDESK SQL Backup\n");
exportWrite($handle, "-- Database: " . $dbName . "\n");
exportWrite($handle, "-- Generated: " . date("Y-m-d H:i:s") . " Asia/Manila\n\n");
exportWrite($handle, "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n");
exportWrite($handle, "SET time_zone = \"+08:00\";\n");
exportWrite($handle, "SET FOREIGN_KEY_CHECKS = 0;\n\n");

$recordCount = 0;

foreach ($tables as $table) {
    $quotedTable = exportQuoteIdentifier($table);
    $createResult = mysqli_query($conn, "SHOW CREATE TABLE " . $quotedTable);

    if (!$createResult) {
        throw new RuntimeException("Failed reading table structure for " . $table . ": " . mysqli_error($conn));
    }

    $createRow = mysqli_fetch_array($createResult, MYSQLI_NUM);
    $createSql = $createRow[1] ?? "";

    exportWrite($handle, "\n-- --------------------------------------------------------\n");
    exportWrite($handle, "-- Table structure for " . $quotedTable . "\n\n");
    exportWrite($handle, "DROP TABLE IF EXISTS " . $quotedTable . ";\n");
    exportWrite($handle, $createSql . ";\n\n");

    $dataResult = mysqli_query($conn, "SELECT * FROM " . $quotedTable);

    if (!$dataResult) {
        throw new RuntimeException("Failed exporting table data for " . $table . ": " . mysqli_error($conn));
    }

    $fields = mysqli_fetch_fields($dataResult);
    $columns = [];
    foreach ($fields as $field) {
        $columns[] = exportQuoteIdentifier($field->name);
    }

    if (count($columns) === 0) {
        continue;
    }

    exportWrite($handle, "-- Data for " . $quotedTable . "\n");

    while ($dataRow = mysqli_fetch_assoc($dataResult)) {
        $values = [];
        foreach ($fields as $field) {
            $values[] = exportSqlValue($conn, $dataRow[$field->name] ?? null);
        }

        exportWrite(
            $handle,
            "INSERT INTO " . $quotedTable . " (" . implode(", ", $columns) . ") VALUES (" . implode(", ", $values) . ");\n"
        );
        $recordCount++;
    }
}

exportWrite($handle, "\nSET FOREIGN_KEY_CHECKS = 1;\n");
fclose($handle);

echo "SQL backup created: " . $outputFile . PHP_EOL;
echo "Tables exported: " . count($tables) . PHP_EOL;
echo "Rows exported: " . $recordCount . PHP_EOL;
?>
