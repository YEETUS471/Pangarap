<?php
require __DIR__ . '/inc/bootstrap.php';
if (current_user()) { audit('Logout', 'User logged out'); }
$_SESSION = [];
session_destroy();
header('Location: index.php');
exit;
