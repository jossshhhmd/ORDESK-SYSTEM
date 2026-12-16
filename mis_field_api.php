<?php
/* MIS Calendar entry: same page as Audit with the MIS section profile. The profile is fixed here, never read from the request. */
require_once __DIR__ . '/helpers/field_calendar_profile.php';
fcal_profile('mis');
adir_profile('mis');
require __DIR__ . '/audit_field_api.php';
