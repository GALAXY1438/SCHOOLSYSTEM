<?php
session_id('qodersmstest');
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'Super Administrator';
$_SESSION['role'] = 'super_admin';
$_SESSION['last_regeneration'] = time();
header('Location: settings.php');
exit;
