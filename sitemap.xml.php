<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/seo_smo_head.php';

header('Content-Type: application/xml; charset=utf-8');
echo generateSitemapXml($pdo, false);
