<?php
declare(strict_types=1);

$params = $_GET;
$params['tab'] = 'questions';
header('Location: exam-studio.php?' . http_build_query($params), true, 302);
exit;
