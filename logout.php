<?php
/**
 * Logout — hapus session dan redirect ke login
 */
require_once __DIR__ . '/auth.php';

$auth = new Auth();
$auth->logout();

header('Location: login.php');
exit;
