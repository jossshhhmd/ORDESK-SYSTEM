<?php
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
session_destroy();

header("Location: login.php");
exit;
?>