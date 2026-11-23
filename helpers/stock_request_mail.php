<?php
/* V2.751: Post-commit Stock Control email, independent of login identity. */
if (!function_exists('stockreq_notify_manager_email')) {
    function stockreq_notify_manager_email($conn, $requestId, $eventStatus) {
        if ((string)ordesk_env('ORDESK_STOCK_MAIL_ENABLED', '0') !== '1') return false;
        try {
            $recipient = trim((string)ordesk_env('ORDESK_STOCK_MAIL_TO', ''));
            $base = rtrim(trim((string)ordesk_env('ORDESK_PUBLIC_BASE_URL', '')), '/');
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
                || !filter_var($base, FILTER_VALIDATE_URL) || strtolower((string)parse_url($base, PHP_URL_SCHEME)) !== 'https'
                || parse_url($base, PHP_URL_USER) !== null || parse_url($base, PHP_URL_QUERY) !== null || parse_url($base, PHP_URL_FRAGMENT) !== null) {
                throw new RuntimeException('Invalid mail configuration.');
            }
            $request = stockreq_get($conn, $requestId);
            if (!$request || !in_array($request['request_type'], ['STOCK_REPLENISHMENT','STOCK_DOCUMENT'], true)
                || !in_array($eventStatus, ['PENDING_MANAGER_APPROVAL','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','MANAGER_DECLINED'], true)) return false;
            $pending = $eventStatus === 'PENDING_MANAGER_APPROVAL';
            $statusLabel = stockreq_status_label($eventStatus);
            $doc = $request['request_type'] === 'STOCK_DOCUMENT'; // documents: title in purpose, note in stock_notes, no materials
            $lines = [
                'Request: '.$request['request_no'],
                'Requester: '.$request['requested_by_name'],
                'Status: '.$statusLabel,
                $pending ? 'Manager review required.' : ($eventStatus === 'MANAGER_DECLINED' ? 'Request declined by Manager.' : ($doc ? 'Approval saved.' : 'Approval saved. Admin Office is next.')),
                '', $doc ? 'Document: '.trim(preg_replace('/\s+/', ' ', (string)$request['purpose'])) : 'Materials (requested):'
            ];
            foreach ($doc ? [] : stockreq_items($conn, $requestId) as $item) {
                $lines[] = '- '.stockreq_format_item($item, false);
                if (!$pending) $lines[] = '  Approved: '.stockreq_format_item($item, true);
            }
            $lines[] = '';
            $lines[] = 'Note: '.trim(preg_replace('/\s+/', ' ', (string)($doc ? $request['stock_notes'] : $request['purpose'])));
            $atts = stockreq_attachments_for($conn, $requestId);
            $files = []; $total = 0; // Gmail caps a message near 25 MB; attach up to 20 MB, the rest stays in ORDESK
            foreach ($atts as $a) {
                $row = stockreq_attachment_get($conn, (int)$a['id'], $requestId);
                $path = $row ? dirname(__DIR__).'/uploads/stock_requests/'.basename((string)$row['file_path']) : '';
                if ($path !== '' && is_file($path) && $total + filesize($path) <= 20 * 1024 * 1024) { $total += filesize($path); $files[] = [$path, (string)$a['file_name']]; }
            }
            $lines[] = 'Attachments: '.count($atts).(count($files) < count($atts) ? ' ('.(count($atts) - count($files)).' not attached because of size; open them in ORDESK)' : '');
            $url = $base.'/stock_requests.php?mode=manager&request_id='.(int)$requestId;
            $lines[] = '';
            $lines[] = 'Open in ORDESK: '.$url;
            $lines[] = 'Log in to ORDESK to view and review the request.';
            require_once __DIR__.'/mail.php';
            $subject = 'ORDESK '.$request['request_no'].' - '.($doc ? trim(preg_replace('/\s+/', ' ', (string)$request['purpose'])).' - ' : '').$statusLabel;
            ordesk_smtp_send($recipient, $subject, implode("\n", $lines), $files);
            return true;
        } catch (Throwable $e) {
            // SMTP replies and exception text can contain credentials or private request details.
            error_log('[ORDESK][stock_mail] send_failed request_id='.(int)$requestId.' event='.preg_replace('/[^A-Z_]/', '', (string)$eventStatus).' type='.get_class($e));
            return false;
        }
    }
}
