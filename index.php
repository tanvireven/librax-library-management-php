<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$user = getCurrentUser($pdo);
if ($user) {
    redirect(getDashboardPathByRole($user['role']));
}

redirect('login.php');