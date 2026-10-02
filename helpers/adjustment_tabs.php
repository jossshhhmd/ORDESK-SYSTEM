<?php
/* V2.460: Read-only dashboard tab validation and publication notice rendering. */
function arm_tabs_valid_request($method, $query)
{
    $year = $query['year'] ?? null;
    return $method === 'GET'
        && ($query['view'] ?? '') === 'dashboard'
        && ($query['ajax'] ?? '') === 'workspace'
        && is_string($year) && preg_match('/^(?:20[0-9]{2}|2100)$/D', $year)
        && !isset($query['export'])
        && is_string($query['workspace'] ?? null)
        && in_array($query['workspace'], ['overview', 'trends', 'location_company', 'analysis', 'management'], true);
}

function arm_tabs_publication_html($batches)
{
    if ($batches === null) {
        return '<div class="flash error" role="status">Inventory import status could not be checked. Reload this page before relying on the report.</div>';
    }
    if (!$batches) return '';
    return '<div class="flash" role="status" style="background:#fff8e6;color:#785b10;border:1px solid #eedca8">'
        . 'An Inventory import is in progress. These reports include completed imports only. Refresh after the import finishes.'
        . ' <a href="adjustment_report.php?view=import&amp;batch=' . intval($batches[0]['id']) . '">Open import status</a></div>';
}
