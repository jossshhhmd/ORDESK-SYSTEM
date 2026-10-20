<?php
$root = dirname(__DIR__, 2);
function ensure($condition, $label) { if (!$condition) throw new RuntimeException($label); }
if (($argv[1] ?? '') === 'disabled') {
    putenv('ORDESK_SENTRY_ENABLED=0');
    ob_start();
    require $root . '/helpers/bootstrap.php';
    ensure(ob_get_clean() === '', 'Bootstrap emitted output');
    ensure(!class_exists('Sentry\\SentrySdk', false), 'Disabled SDK loaded');
    echo "PASS scenario 1: disabled bootstrap emits no output and loads no SDK\n";
    exit;
}
putenv('ORDESK_ENV=local');
require $root . '/helpers/bootstrap.php';
$client = \Sentry\SentrySdk::getCurrentHub()->getClient();
ensure($client !== null, 'SDK not initialized');
$options = $client->getOptions();
ensure($options->getRelease() === 'ordesk@2.687', 'Release mismatch');
ensure($options->getEnvironment() === 'local', 'Environment mismatch');
ensure(!$options->shouldSendDefaultPii(), 'PII default enabled');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_NAME'] = '/monitoring_system/login.php';
$event = \Sentry\Event::createEvent();
$event->setRequest(['data' => ['password' => 'private-example'], 'cookies' => ['session' => 'private-example'], 'query_string' => 'token=private-example']);
$event->setUser(new \Sentry\UserDataBag(null, 'someone@example.com', '127.0.0.1'));
$event->setExtra(['secret' => 'private-example']);
$event->setMessage('password=private-example email someone@example.com https://example.com/path?token=private-example');
$scrubbed = ordesk_sentry_scrub_event($event);
ensure($scrubbed->getRequest() === ['method' => 'POST', 'url' => '/login.php'], 'Request not scrubbed');
ensure($scrubbed->getUser() === null && $scrubbed->getExtra() === [] && $scrubbed->getBreadcrumbs() === [], 'Context not scrubbed');
ensure(strpos($scrubbed->getMessage(), 'private-example') === false && strpos($scrubbed->getMessage(), 'someone@') === false, 'Message not scrubbed');
echo "PASS scenario 2: real bootstrap initializes SDK, release/environment and request/message privacy\n";
