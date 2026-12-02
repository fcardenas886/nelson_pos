<?php
require_once __DIR__ . '/includes/auth.php';
rememberMeClearCookie();
$_SESSION = [];
session_destroy();
$next = ($_GET['next'] ?? '') === 'movil' ? '?next=movil' : '';
header('Location: login.php' . $next);
exit;
