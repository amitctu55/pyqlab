<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
pyqlab_start_session();

if (!empty($_SESSION['staff_id']) && ($_SESSION['staff_role'] ?? '') !== 'student') {
    header('Location: dashboard.php');
    exit;
}

header('Location: login.php');
exit;
