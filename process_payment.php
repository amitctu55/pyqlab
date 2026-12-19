<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
pyqlab_start_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['payment_error'] = 'Legacy instant-buy payment processor is disabled. Please complete payment using Dynamic UPI / QR or Razorpay on Checkout.';
}

header('Location: checkout.php', true, 302);
exit;
