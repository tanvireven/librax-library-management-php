<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Invalid logout request.');
    redirect('index.php');
}

logoutUser($pdo);

// Re-start clean session solely to carry the goodbye toast
session_start();
setFlash('info', 'You have been signed out safely.');
redirect('login.php');