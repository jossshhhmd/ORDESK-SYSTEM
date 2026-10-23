<?php
/* V2.706: Directory-only read models. Historical snapshots require a population ledger;
 * current-state rows are never projected backwards or summed across periods. */

function adir_status_labels(): array
{
    return ['ACTIVE'=>'Active', 'RESIGN'=>'Resigned', 'AWOL'=>'AWOL', 'TERMINATED'=>'Terminated', 'TRANSFER'=>'Transferred'];
}

function adir_end_field(string $status): ?string
{
    return ['RESIGN'=>'resignation_date', 'AWOL'=>'awol_date', 'TERMINATED'=>'termination_date', 'TRANSFER'=>'transfer_date'][$status] ?? null;
}

function adir_unique_people(array $records): array
{
    $people = [];
    foreach ($records as $row) $people[(int)$row['id']] = $row;
    return array_values($people);
}

function adir_status_model(array $records, ?string $today = null): array
{
    $today = $today ?? adir_today();
    $records = adir_unique_people($records);
    $counts = array_fill_keys(array_keys(adir_status_labels()), 0);
    $years = []; $events = []; $missing = 0; $unknown = 0;
    foreach ($records as $row) {
        $status = $row['status'];
        if (isset($counts[$status])) $counts[$status]++; else $unknown++;
        $hire = $row['date_hired'] ?? null;
        if (adir_calendar_date($hire) && $hire <= $today) {
            $years[(int)substr($hire, 0, 4)] = true;
            $events[] = ['id'=>(int)$row['id'], 'status'=>'ACTIVE', 'date'=>$hire];
        } else $missing++;
        $field = adir_end_field($status);
        if ($field) {
            $date = $row[$field] ?? null;
            if (adir_calendar_date($date) && $date <= $today && (!adir_calendar_date($hire) || $date >= $hire)) {
                $years[(int)substr($date, 0, 4)] = true;
                $events[] = ['id'=>(int)$row['id'], 'status'=>$status, 'date'=>$date];
            } else $missing++;
        }
    }
    $available = array_keys($years); sort($available, SORT_NUMERIC);
    return ['today'=>$today, 'counts'=>$counts, 'total'=>count($records), 'years'=>$available,
        'events'=>$events, 'missing_dates'=>$missing, 'unknown_statuses'=>$unknown,
        'snapshot_history'=>false];
}

function adir_tenure_records(array $records, string $asOf): array
{
    $out = [];
    foreach (adir_unique_people($records) as $row) {
        $hire = $row['date_hired'] ?? null;
        // A future hire is outside this as-of population, including its missing-date total.
        if (adir_calendar_date($hire) && $hire > $asOf) continue;
        $field = adir_end_field($row['status']);
        $end = $field ? ($row[$field] ?? null) : ($row['status']==='ACTIVE' ? $asOf : null);
        // An as-of date before a documented exit truncates the service interval, never extends it.
        $effectiveEnd = adir_calendar_date($end) && $end > $asOf ? $asOf : $end;
        $value = $field && adir_calendar_date($end) && $end > adir_today() ? null : adir_elapsed($hire, $effectiveEnd, $asOf);
        $months = null;
        if ($value !== null) {
            $interval = adir_calendar_date($hire)->diff(adir_calendar_date($effectiveEnd));
            $months = $interval->y * 12 + $interval->m;
        }
        $out[] = ['id'=>(int)$row['id'], 'employee_code'=>$row['employee_code'], 'name'=>$row['full_name'],
            'position'=>$row['position'] ?: 'Not Assigned', 'date_hired'=>adir_calendar_date($hire)?$hire:null,
            'end_date'=>$field && adir_calendar_date($end)?$end:null, 'status'=>$row['status'],
            'duration'=>$value['text'] ?? 'Not available', 'days'=>$value['days'] ?? null,
            'bucket'=>$months===null?null:($months<6?0:($months<12?1:($months<24?2:($months<60?3:4))))];
    }
    return $out;
}

function adir_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) return '?';
    return mb_strtoupper(mb_substr($parts[0], 0, 1).(count($parts)>1?mb_substr(end($parts), 0, 1):''));
}
