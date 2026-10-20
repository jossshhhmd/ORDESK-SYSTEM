# ORDESK Sentry - V2.687

PHP error monitoring ang sakop ng setup na ito. Ang pages, AJAX endpoints at CLI jobs
na naglo-load ng `helpers/bootstrap.php` ay gumagamit ng iisang Sentry initialization.
Kasama ang uncaught exceptions, fatal errors at unsuppressed PHP warnings/notices.
Ang exceptions na nahuhuli at hinahawakan ng application ay hindi awtomatikong ipinapadala.
Walang browser JavaScript SDK sa patch na ito.

## Runtime at configuration

- PHP 8.2+, `curl`, `mbstring`, JSON at outbound HTTPS sa Sentry ingest endpoint.
- Project: `bliztsync/ordesk`. SDK: `sentry/sentry` 4.34.0.
- `config/sentry.php`: public ingest DSN at default release `ordesk@2.687`.
- `helpers/sentry-sdk/`: isolated Composer manifest, lock at kumpletong production vendor runtime.
  Hindi kailangan ng Composer sa live kapag buong folder ang na-upload.
- Hindi naglo-load ng `.env` file ang bootstrap. Ilagay ang overrides sa aktuwal na
  PHP-FPM/Apache/hosting environment; hindi sapat ang gumawa lang ng `.env`.

Optional hosting variables:

| Variable | Default / gamit |
| --- | --- |
| `ORDESK_SENTRY_ENABLED` | `1`; `0` para patayin ang monitoring |
| `SENTRY_DSN` | Public ingest DSN sa config; walang account/API token |
| `SENTRY_ENVIRONMENT` | Existing `ordesk_app_env()` (`local` o `production`) |
| `SENTRY_RELEASE` | `ordesk@2.687`; baguhin kasabay ng susunod na release |
| `SENTRY_TRACES_SAMPLE_RATE` | `0.1` sa production; `1.0` sa local; `0` para errors lamang |

May sampled `http.server` request transactions. Walang awtomatikong MySQL query spans
sa plain MySQLi setup. Ang 200 ingest response para sa transaction ay naobserbahan;
wala pang span result sa MCP trace search sa oras ng verification.

## Data at failure behavior

Inaalis sa outgoing event ang HTTP headers, query, body, cookies, user identity,
extras, breadcrumbs at stack argument variables. Source excerpt sa `config/` ay
inaalis; ibang frames ay may file, line at kasalukuyang source line lamang.
Basic email/credential/URL-query scrubbing ang inilalapat sa error messages.
Normal PHP/OS runtime context at file paths ay ginagamit para sa debugging.
Walang session replay, user tracking o application-log forwarding na idinagdag.

SDK absence, unsupported PHP/extensions at initialization errors ay nilalaktawan
at itinatala sa server error log. Hindi nag-e-emit ng HTML ang monitoring helper;
JSON/download output at existing PHP handlers ay pinananatili ng SDK defaults.
May 1-second connect at 2-second HTTP timeout bawat telemetry send.
Upload dependencies muna at bootstrap huli; huwag mag-upload ng partial vendor tree.

## Verification noong 20 Okt 2026

1. Disabled bootstrap: walang output at walang SDK load.
2. Actual bootstrap init: release/environment at synthetic request/message redaction passed.
3. Temporary failure sa actual `login.php` bago ang session/database access:
   `RuntimeException: ORDESK Sentry verification V2.687 20261020`.
   MCP-confirmed issue: https://bliztsync.sentry.io/issues/ORDESK-1
   Readable PHP file/line at throw source confirmed. Temporary trigger at debug logger removed.

PHP syntax at Composer platform requirements passed. Hindi sinubukan ang authenticated
business flows, actual AJAX/downloads, browser JS capture o live-host ingestion.
Si John ang mag-u-upload ng package sa production.
