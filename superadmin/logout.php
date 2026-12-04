<?php
require_once dirname(__DIR__) . '/includes/db.php';

unset($_SESSION['superadmin_auth'], $_SESSION['superadmin_email']);
header('Location: login.php');
exit;
