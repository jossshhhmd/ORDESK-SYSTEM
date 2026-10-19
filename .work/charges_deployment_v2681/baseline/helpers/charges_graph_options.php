<?php
/** Charges-only projections of the already authorised/filter-applied rows. No SQL. */
function cov_graph_choices($totalRows, $employeeRows, $years, $months, $quarters, $filters, $seeds, $periodRows, $defaultPeriod, $defaultData) {
    $options = ['monthly'=>[], 'quarterly'=>[]];
    foreach ($months as $m) if (in_array((int)ceil($m/3), $quarters, true)) $options['monthly'][(string)$m] = acm_month_name($m);
    foreach ($quarters as $q) if (array_intersect($months, range(($q-1)*3+1, $q*3))) $options['quarterly'][(string)$q] = 'Q'.$q;
    $result = [];
    $fields = ['categories'=>'category','companies'=>'company','branches'=>'branch_section','areas'=>'area_ho','business-groups'=>'business_group'];
    foreach ($fields as $id=>$field) $result[$id] = ['kind'=>'group','years'=>array_map('strval',$years),'periodOptions'=>$options,'defaultPeriod'=>$defaultPeriod,'defaultData'=>$defaultData,'choices'=>[]];
    foreach (['total'=>$totalRows,'employee'=>$employeeRows] as $mode=>$source) {
        $scopes = ['all'=>null];
        foreach ($options as $period=>$positions) foreach ($positions as $position=>$label) $scopes[$period.'_'.$position] = [$period,(int)$position];
        foreach ($scopes as $scope=>$selection) {
            $scopeFilters = $filters;
            if ($selection) $scopeFilters[$selection[0] === 'monthly' ? 'months' : 'quarters'] = [$selection[1]];
            $selected = $mode === 'employee' ? ad_filter_employee_rows($source, $scopeFilters, 'auto') : array_values(array_filter($source, static function($row) use ($selection) {
                return !$selection || intval($row[$selection[0] === 'monthly' ? 'report_month' : 'report_quarter'] ?? 0) === $selection[1];
            }));
            $partitions = [];
            foreach ($years as $year) {
                $yearFilters=$scopeFilters;$yearFilters['year']=[$year];
                $partitions[$year] = $mode === 'employee' ? ad_filter_employee_rows($selected,$yearFilters,'auto') : array_values(array_filter($selected, static function($row) use ($year){return intval($row['report_year']??0)===$year;}));
            }
            foreach ($fields as $id=>$field) {
                $empty = in_array($id,['areas','business-groups'],true) ? 'Unspecified' : '';
                $combined = $id==='categories' ? ada_category_totals($selected) : ada_group_totals($selected,$field,$empty);
                // Preserve the approved company universe and business exclusions.
                if ($id==='companies') $combined=array_values(array_filter($combined,static function($row) use($seeds){return in_array((string)$row['company'],$seeds['companies'],true);}));
                $index=cov_year_index($combined,$field);
                foreach ($seeds[$id]??[] as $label) if (!isset($index[$label])) $index[$label]=[$field=>$label,'total'=>0.0,'records'=>0];
                $data=[];
                foreach ($years as $year) $data[$year][$id]=cov_year_index($id==='categories'?ada_category_totals($partitions[$year]):ada_group_totals($partitions[$year],$field,$empty),$field);
                $rows=cov_year_group_rows(array_values($index),$data,$years,$id,$field,$id==='categories');
                usort($rows,static function($a,$b){return ($b['amount']<=>$a['amount']) ?: ($b['records']<=>$a['records']) ?: strnatcasecmp($a['label'],$b['label']);});
                $result[$id]['choices'][$mode.'_'.$scope]=$rows;
            }
        }
    }
    foreach (['summary-total','summary-employee','detail-summary'] as $id) $result[$id]=['kind'=>'trend','defaultPeriod'=>$defaultPeriod,'defaultData'=>$defaultData,'choices'=>$periodRows,'periodOptions'=>$options];
    return $result;
}
