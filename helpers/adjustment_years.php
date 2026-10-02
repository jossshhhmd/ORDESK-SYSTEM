<?php
/* V2.463: bounded descending year seeks; same publication visibility as reports. */
function arm_years_seek_sql($beforeYear)
{
    if (!is_int($beforeYear) || $beforeYear < 2001 || $beforeYear > 2101) {
        throw new InvalidArgumentException('Invalid reporting-year boundary.');
    }
    return "SELECT r.report_year FROM audit_adjustment_records r
        WHERE r.report_year>=2000 AND r.report_year<{$beforeYear} AND " . arm_perf_visibility_sql()
        . ' ORDER BY r.report_year DESC LIMIT 1';
}

function arm_years_record_years($conn)
{
    $driver = new mysqli_driver();
    $previousMode = $driver->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $years = [];
        $before = 2101;
        while ($before > 2000) {
            $rows = arm_perf_rows($conn, arm_years_seek_sql($before));
            if (!$rows) break;
            $value = $rows[0]['report_year'] ?? null;
            if (count($rows) !== 1 || !is_scalar($value) || !ctype_digit((string)$value)) {
                throw new RuntimeException('Reporting years could not be read completely.');
            }
            $year = intval($value);
            if ($year < 2000 || $year >= $before) {
                throw new RuntimeException('Invalid reporting-year lookup result.');
            }
            $years[] = $year;
            $before = $year; // Each next lookup excludes the entire previous year.
        }
        return $years;
    } finally {
        mysqli_report($previousMode);
    }
}
