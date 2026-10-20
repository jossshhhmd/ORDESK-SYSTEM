<?php
// PATCH V2.687: shared PHP monitoring. Never emit content into HTML/AJAX/downloads.

function ordesk_sentry_scrub_text(string $text): string
{
    $text = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $text);
    $text = preg_replace('/\b(password|passwd|pwd|token|secret|authorization|api[_-]?key|cookie|csrf)\b\s*[=:]\s*(?:"[^"]*"|\'[^\']*\'|[^\s,;&]+)/i', '$1=[redacted]', $text);
    return preg_replace('~(https?://[^\s?]+)\?[^\s]*~i', '$1?[redacted]', $text);
}

function ordesk_sentry_scrub_event(\Sentry\Event $event): \Sentry\Event
{
    // Keep the PHP route and method only; no cookies, IP, body, headers or query.
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'CLI'));
    $route = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'cli'));
    $event->setRequest(['method' => $method, 'url' => '/' . $route]);
    $event->setUser(null);
    $event->setExtra([]);
    $event->setBreadcrumb([]);
    if ($event->getMessage() !== null) {
        $event->setMessage(ordesk_sentry_scrub_text($event->getMessage()));
    }
    $stacks = [$event->getStacktrace()];
    foreach ($event->getExceptions() as $exception) {
        $exception->setValue(ordesk_sentry_scrub_text($exception->getValue()));
        $stacks[] = $exception->getStacktrace();
    }
    foreach ($stacks as $stack) {
        if ($stack === null) continue;
        foreach ($stack->getFrames() as $frame) {
            $frame->setVars([]);
            $path = str_replace('\\', '/', $frame->getAbsoluteFilePath() ?? $frame->getFile());
            if (strpos($path, '/config/') !== false) {
                $frame->setContextLine(null)->setPreContext([])->setPostContext([]);
            }
        }
    }
    return $event;
}

function ordesk_sentry_boot(): void
{
    $enabled = strtolower(trim((string)ordesk_env('ORDESK_SENTRY_ENABLED', '1')));
    if (in_array($enabled, ['0', 'false', 'off', 'no'], true)) return;

    $autoload = __DIR__ . '/sentry-sdk/vendor/autoload.php';
    if (PHP_VERSION_ID < 80200 || !extension_loaded('curl') || !extension_loaded('mbstring') || !is_file($autoload)) {
        error_log('ORDESK Sentry unavailable: requires PHP 8.2+, curl, mbstring and the complete sentry-sdk folder.');
        return;
    }

    try {
        $config = require __DIR__ . '/../config/sentry.php';
        $dsn = trim((string)ordesk_env('SENTRY_DSN', $config['dsn']));
        if ($dsn === '') return;
        require_once $autoload;
        $rate = ordesk_env('SENTRY_TRACES_SAMPLE_RATE', ordesk_is_production() ? '0.1' : '1.0');
        if (!is_numeric($rate) || (float)$rate < 0 || (float)$rate > 1) $rate = '0.1';
        \Sentry\init([
            'dsn' => $dsn,
            'environment' => (string)ordesk_env('SENTRY_ENVIRONMENT', ordesk_app_env()),
            'release' => (string)ordesk_env('SENTRY_RELEASE', $config['release']),
            'server_name' => 'ordesk',
            'send_default_pii' => false,
            'max_request_body_size' => 'never',
            'context_lines' => 0,
            'max_breadcrumbs' => 0,
            'capture_silenced_errors' => false,
            'traces_sample_rate' => (float)$rate,
            'http_connect_timeout' => 1,
            'http_timeout' => 2,
            'http_ssl_native_ca' => PHP_OS_FAMILY === 'Windows',
            'prefixes' => [dirname(__DIR__)],
            'in_app_exclude' => [__DIR__ . '/sentry-sdk/vendor'],
            'before_send' => 'ordesk_sentry_scrub_event',
            'before_send_transaction' => 'ordesk_sentry_scrub_event',
        ]);

        if (PHP_SAPI !== 'cli') {
            $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $route = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
            $context = \Sentry\Tracing\TransactionContext::make()->setName($method . ' ' . $route)->setOp('http.server');
            $context->setStartTimestamp((float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)));
            $transaction = \Sentry\startTransaction($context);
            \Sentry\SentrySdk::getCurrentHub()->setSpan($transaction);
            if (!headers_sent()) header('X-ORDESK-Sentry: patch-v2.687');
            register_shutdown_function(static function () use ($transaction): void {
                try {
                    $last = error_get_last();
                    $fatal = $last && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
                    $transaction->setHttpStatus($fatal ? 500 : (http_response_code() ?: 200));
                    $transaction->finish();
                    \Sentry\flush();
                } catch (\Throwable $error) {
                    error_log('ORDESK Sentry could not finish request telemetry.');
                }
            });
        }
    } catch (\Throwable $error) {
        // Monitoring failure must not break authentication, JSON or file exports.
        error_log('ORDESK Sentry initialization failed; check runtime files and SENTRY_DSN configuration.');
    }
}

ordesk_sentry_boot();
