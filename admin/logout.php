<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session

unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_key']);
header('Location: login.php');
exit;
