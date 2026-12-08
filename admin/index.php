<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!empty($_SESSION['user_id']) && ($_SESSION['role_slug'] ?? '') !== 'student') {
    header('Location: dashboard.php');
    exit;
}

header('Location: login.php');
exit;
