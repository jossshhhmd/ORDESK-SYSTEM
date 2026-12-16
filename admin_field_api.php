<?php
/* Admin Section Calendar entry: same page as Audit with the Admin Section section profile. The profile is fixed here, never read from the request. */
require_once __DIR__ . '/helpers/field_calendar_profile.php';
fcal_profile('admin_office');
adir_profile('admin_office');
require __DIR__ . '/audit_field_api.php';
