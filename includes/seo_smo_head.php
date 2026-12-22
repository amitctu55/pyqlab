<?php
declare(strict_types=1);

/**
 * Reusable SEO & SMO (Social Media Optimization) Metadata Helper + Sitemap Generator for PYQLAB.
 * Resolution order: Entity Override -> Parent (Exam/Page) -> Global Default -> Safe Code Fallback.
 */

if (!function_exists('getSeoSmoStaticPages')) {
    function getSeoSmoStaticPages(): array
    {
        return [
            'index'                => ['label' => 'Home (Landing Page)', 'path' => 'index.php'],
            'courses'              => ['label' => 'Courses & PYQ Catalog', 'path' => 'courses.php'],
            'test-series'          => ['label' => 'Live Test Series', 'path' => 'test-series.php'],
            'our-stories'          => ['label' => 'Toppers & Our Stories', 'path' => 'our-stories.php'],
            'techniques'           => ['label' => 'Mentor Techniques & FAQs', 'path' => 'techniques.php'],
            'about-us'             => ['label' => 'About Us', 'path' => 'about-us.php'],
            'terms-and-conditions' => ['label' => 'Terms & Conditions', 'path' => 'terms-and-conditions.php'],
            'refund-policy'        => ['label' => 'Refund Policy', 'path' => 'refund-policy.php'],
            'privacy-policy'       => ['label' => 'Privacy Policy', 'path' => 'privacy-policy.php'],
        ];
    }
}

if (!function_exists('ensureSeoSmoSchema')) {
    function ensureSeoSmoSchema(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `seo_settings` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `entity_type` ENUM('global','page','exam','sub_exam','paper') NOT NULL DEFAULT 'global',
                  `entity_id` VARCHAR(80) NOT NULL DEFAULT '',
                  `meta_title` VARCHAR(160) NULL DEFAULT NULL,
                  `meta_description` VARCHAR(320) NULL DEFAULT NULL,
                  `meta_keywords` VARCHAR(500) NULL DEFAULT NULL,
                  `canonical_url` VARCHAR(500) NULL DEFAULT NULL,
                  `robots_directive` VARCHAR(60) NOT NULL DEFAULT 'index,follow',
                  `schema_json` MEDIUMTEXT NULL DEFAULT NULL,
                  `ga4_id` VARCHAR(64) NULL DEFAULT NULL,
                  `gsc_verification` VARCHAR(255) NULL DEFAULT NULL,
                  `meta_pixel_id` VARCHAR(64) NULL DEFAULT NULL,
                  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
                  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_seo_entity` (`entity_type`, `entity_id`),
                  KEY `idx_seo_updated_by` (`updated_by`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `smo_settings` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `entity_type` ENUM('global','page','exam','sub_exam','paper') NOT NULL DEFAULT 'global',
                  `entity_id` VARCHAR(80) NOT NULL DEFAULT '',
                  `og_title` VARCHAR(160) NULL DEFAULT NULL,
                  `og_description` VARCHAR(320) NULL DEFAULT NULL,
                  `og_image` VARCHAR(500) NULL DEFAULT NULL,
                  `og_type` VARCHAR(40) NOT NULL DEFAULT 'website',
                  `twitter_card` VARCHAR(40) NOT NULL DEFAULT 'summary_large_image',
                  `twitter_title` VARCHAR(160) NULL DEFAULT NULL,
                  `twitter_description` VARCHAR(320) NULL DEFAULT NULL,
                  `twitter_image` VARCHAR(500) NULL DEFAULT NULL,
                  `twitter_site` VARCHAR(80) NULL DEFAULT NULL,
                  `social_youtube` VARCHAR(255) NULL DEFAULT NULL,
                  `social_telegram` VARCHAR(255) NULL DEFAULT NULL,
                  `social_instagram` VARCHAR(255) NULL DEFAULT NULL,
                  `social_twitter` VARCHAR(255) NULL DEFAULT NULL,
                  `social_linkedin` VARCHAR(255) NULL DEFAULT NULL,
                  `social_facebook` VARCHAR(255) NULL DEFAULT NULL,
                  `social_whatsapp` VARCHAR(255) NULL DEFAULT NULL,
                  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
                  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_smo_entity` (`entity_type`, `entity_id`),
                  KEY `idx_smo_updated_by` (`updated_by`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $pdo->exec(
                "INSERT IGNORE INTO `permissions` (`module`, `action`, `slug`, `description`) VALUES
                  ('seo', 'edit', 'manage_seo', 'Manage SEO metadata, Sitemap, and Robots.txt'),
                  ('smo', 'edit', 'manage_smo', 'Manage SMO Open Graph, Twitter Cards, and Social Profiles')"
            );
            $pdo->exec(
                "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
                 SELECT r.id, p.id FROM `roles` r
                 JOIN `permissions` p ON p.slug IN ('manage_seo', 'manage_smo')
                 WHERE r.slug IN ('super_admin', 'admin')"
            );
        } catch (Throwable) {
        }
    }
}

if (!function_exists('seoSmoAbsUrl')) {
    function seoSmoAbsUrl(?string $url): string
    {
        $u = trim((string) $url);
        if ($u === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $u)) {
            return $u;
        }
        $base = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
        return $base . '/' . ltrim($u, '/');
    }
}

if (!function_exists('getSeoSmoSocialLinks')) {
    function getSeoSmoSocialLinks(PDO $pdo): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $cached = [];
        try {
            $stmt = $pdo->query("SELECT social_youtube, social_telegram, social_instagram, social_twitter, social_linkedin, social_facebook, social_whatsapp FROM smo_settings WHERE entity_type = 'global' AND entity_id = '' LIMIT 1");
            $row = $stmt ? ($stmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
            $map = [
                'youtube'   => ['label' => 'YouTube', 'url' => trim((string) ($row['social_youtube'] ?? ''))],
                'telegram'  => ['label' => 'Telegram', 'url' => trim((string) ($row['social_telegram'] ?? ''))],
                'instagram' => ['label' => 'Instagram', 'url' => trim((string) ($row['social_instagram'] ?? ''))],
                'twitter'   => ['label' => 'X (Twitter)', 'url' => trim((string) ($row['social_twitter'] ?? ''))],
                'linkedin'  => ['label' => 'LinkedIn', 'url' => trim((string) ($row['social_linkedin'] ?? ''))],
                'facebook'  => ['label' => 'Facebook', 'url' => trim((string) ($row['social_facebook'] ?? ''))],
                'whatsapp'  => ['label' => 'WhatsApp', 'url' => trim((string) ($row['social_whatsapp'] ?? ''))],
            ];
            foreach ($map as $k => $v) {
                if ($v['url'] !== '' && preg_match('#^https?://#i', $v['url'])) {
                    $cached[$k] = $v;
                }
            }
        } catch (Throwable) {
        }
        return $cached;
    }
}

if (!function_exists('resolveSeoSmoContext')) {
    function resolveSeoSmoContext(PDO $pdo): array
    {
        $script = pathinfo(basename((string) ($_SERVER['PHP_SELF'] ?? 'index.php')), PATHINFO_FILENAME);
        $entityType = 'page';
        $entityId = $script;
        $parent = null;
        $fallback = [];

        try {
            if ($script === 'courses' && !empty($_GET['exam'])) {
                $examParam = str_replace('_', ' ', strtoupper(trim((string) $_GET['exam'])));
                $st = $pdo->prepare("SELECT id, exam_code, exam_name FROM exam_categories WHERE REPLACE(UPPER(exam_code), '_', ' ') = ? LIMIT 1");
                $st->execute([$examParam]);
                $ex = $st->fetch(PDO::FETCH_ASSOC);
                if ($ex) {
                    $entityType = 'exam';
                    $entityId = (string) $ex['id'];
                    $parent = ['type' => 'page', 'id' => 'courses'];
                    $fallback = [
                        'title' => $ex['exam_name'] . ' — PYQLAB',
                        'description' => 'Practice authentic bilingual ' . $ex['exam_name'] . ' with CBT mock tests and AIR analytics on PYQLAB.',
                    ];
                }
            } elseif ($script === 'course_papers') {
                $subId = (int) ($_GET['sub_exam_id'] ?? 0);
                if ($subId > 0) {
                    $st = $pdo->prepare("SELECT se.id, se.exam_category_id, se.sub_exam_code, se.sub_exam_full_name, ec.exam_name FROM sub_exams se JOIN exam_categories ec ON ec.id = se.exam_category_id WHERE se.id = ? LIMIT 1");
                    $st->execute([$subId]);
                    $se = $st->fetch(PDO::FETCH_ASSOC);
                    if ($se) {
                        $entityType = 'sub_exam';
                        $entityId = (string) $se['id'];
                        $parent = ['type' => 'exam', 'id' => (string) $se['exam_category_id']];
                        $fallback = [
                            'title' => $se['sub_exam_full_name'] . ' (' . $se['exam_name'] . ') — PYQLAB',
                            'description' => 'Attempt year-wise bilingual ' . $se['sub_exam_full_name'] . ' PYQ papers with official keys and instant AIR analytics.',
                        ];
                    }
                }
            } elseif ($script === 'exam-simulator' && !empty($_GET['ywp_id'])) {
                $ywpId = (int) $_GET['ywp_id'];
                $st = $pdo->prepare("SELECT id, sub_exam_id, exam_category_id, paper_title, paper_year FROM year_wise_papers WHERE id = ? LIMIT 1");
                $st->execute([$ywpId]);
                $yp = $st->fetch(PDO::FETCH_ASSOC);
                if ($yp) {
                    $entityType = 'paper';
                    $entityId = (string) $yp['id'];
                    $parent = ['type' => 'sub_exam', 'id' => (string) $yp['sub_exam_id'], 'exam_id' => (string) $yp['exam_category_id']];
                    $fallback = [
                        'title' => $yp['paper_title'] . ' (' . $yp['paper_year'] . ') CBT Mock — PYQLAB',
                        'description' => 'Practice ' . $yp['paper_title'] . ' in bilingual EN/HI CBT simulator mode on PYQLAB.',
                    ];
                }
            }
        } catch (Throwable) {
        }

        return [
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'parent'      => $parent,
            'fallback'    => $fallback,
        ];
    }
}

if (!function_exists('renderSeoSmoTags')) {
    /**
     * Render SEO + Open Graph + Twitter Card + Analytics + JSON-LD tags.
     * Resolution: Entity Override -> Parent (Sub-Exam/Exam/Page) -> Global Default -> Safe Code Fallback.
     */
    function renderSeoSmoTags(string $entityType = 'global', ?string $entityId = null, array $fallback = [], ?PDO $pdoOverride = null): string
    {
        global $pdo;
        $db = $pdoOverride ?? ($pdo ?? null);
        if (!$db instanceof PDO) {
            return '';
        }

        $eId = (string) ($entityId ?? '');
        $chain = [];
        if ($entityType !== 'global') {
            $chain[] = [$entityType, $eId];
        }
        if (!empty($fallback['_parent']) && is_array($fallback['_parent'])) {
            $p = $fallback['_parent'];
            if (!empty($p['type'])) {
                $chain[] = [(string) $p['type'], (string) ($p['id'] ?? '')];
            }
            if (!empty($p['exam_id'])) {
                $chain[] = ['exam', (string) $p['exam_id']];
            }
        }
        $chain[] = ['global', ''];

        $fetchRow = static function (string $table, string $type, string $id) use ($db): array {
            try {
                $st = $db->prepare("SELECT * FROM `{$table}` WHERE entity_type = ? AND entity_id = ? LIMIT 1");
                $st->execute([$type, $id]);
                return $st->fetch(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) {
                return [];
            }
        };

        $seoRows = [];
        $smoRows = [];
        foreach ($chain as [$t, $id]) {
            $seoRows[] = $fetchRow('seo_settings', $t, $id);
            $smoRows[] = $fetchRow('smo_settings', $t, $id);
        }

        $pick = static function (array $rows, string $field, string $default = ''): string {
            foreach ($rows as $r) {
                if (isset($r[$field]) && trim((string) $r[$field]) !== '') {
                    return trim((string) $r[$field]);
                }
            }
            return $default;
        };

        $baseUrl = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
        $defaultImg = $baseUrl . '/assets/images/logo.png';
        $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $currentUrl = $baseUrl . '/' . ltrim(strtok($reqUri, '#') ?: '', '/');

        $fbTitle = trim((string) ($fallback['title'] ?? ''));
        $fbDesc  = trim((string) ($fallback['description'] ?? ''));
        $fbImg   = trim((string) ($fallback['image'] ?? $defaultImg));

        $entitySeoRows = ($entityType !== 'global') ? array_slice($seoRows, 0, -1) : $seoRows;
        $entitySmoRows = ($entityType !== 'global') ? array_slice($smoRows, 0, -1) : $smoRows;

        $metaTitle    = $pick($entitySeoRows, 'meta_title', $fbTitle !== '' ? $fbTitle : $pick($seoRows, 'meta_title', 'PYQLAB — One Destination for Complete Exam Preparation'));
        $metaDesc     = $pick($entitySeoRows, 'meta_description', $fbDesc !== '' ? $fbDesc : $pick($seoRows, 'meta_description', 'Practice authentic bilingual PYQs, timed CBT mocks, and AIR analytics on PYQLAB.'));
        $metaKeywords = $pick($seoRows, 'meta_keywords', '');
        $canonical    = $pick($seoRows, 'canonical_url', $currentUrl);
        $robots       = $pick($seoRows, 'robots_directive', 'index,follow');
        $schemaJson   = $pick($seoRows, 'schema_json', '');

        $globalSeo = end($seoRows) ?: [];
        $ga4Id     = trim((string) ($globalSeo['ga4_id'] ?? ''));
        $gscToken  = trim((string) ($globalSeo['gsc_verification'] ?? ''));
        $pixelId   = trim((string) ($globalSeo['meta_pixel_id'] ?? ''));

        $ogTitle  = $pick($entitySmoRows, 'og_title', $fbTitle !== '' ? $metaTitle : $pick($smoRows, 'og_title', $metaTitle));
        $ogDesc   = $pick($entitySmoRows, 'og_description', $fbDesc !== '' ? $metaDesc : $pick($smoRows, 'og_description', $metaDesc));
        $ogImage  = seoSmoAbsUrl($pick($smoRows, 'og_image', $fbImg));
        $ogType   = $pick($smoRows, 'og_type', 'website');

        $twCard   = $pick($smoRows, 'twitter_card', 'summary_large_image');
        $twTitle  = $pick($smoRows, 'twitter_title', $ogTitle);
        $twDesc   = $pick($smoRows, 'twitter_description', $ogDesc);
        $twImage  = seoSmoAbsUrl($pick($smoRows, 'twitter_image', $ogImage));
        $twSite   = $pick($smoRows, 'twitter_site', '');

        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $out = [];
        $out[] = '<title>' . $e($metaTitle) . '</title>';
        if ($metaDesc !== '') {
            $out[] = '<meta name="description" content="' . $e($metaDesc) . '">';
        }
        if ($metaKeywords !== '') {
            $out[] = '<meta name="keywords" content="' . $e($metaKeywords) . '">';
        }
        if ($robots !== '') {
            $out[] = '<meta name="robots" content="' . $e($robots) . '">';
        }
        if ($canonical !== '') {
            $out[] = '<link rel="canonical" href="' . $e(seoSmoAbsUrl($canonical)) . '">';
        }
        if ($gscToken !== '') {
            $out[] = '<meta name="google-site-verification" content="' . $e($gscToken) . '">';
        }

        // Open Graph
        $out[] = '<meta property="og:site_name" content="PYQLAB">';
        $out[] = '<meta property="og:type" content="' . $e($ogType) . '">';
        $out[] = '<meta property="og:title" content="' . $e($ogTitle) . '">';
        if ($ogDesc !== '') {
            $out[] = '<meta property="og:description" content="' . $e($ogDesc) . '">';
        }
        if ($ogImage !== '') {
            $out[] = '<meta property="og:image" content="' . $e($ogImage) . '">';
        }
        if ($canonical !== '') {
            $out[] = '<meta property="og:url" content="' . $e(seoSmoAbsUrl($canonical)) . '">';
        }

        // Twitter Card
        $out[] = '<meta name="twitter:card" content="' . $e($twCard) . '">';
        $out[] = '<meta name="twitter:title" content="' . $e($twTitle) . '">';
        if ($twDesc !== '') {
            $out[] = '<meta name="twitter:description" content="' . $e($twDesc) . '">';
        }
        if ($twImage !== '') {
            $out[] = '<meta name="twitter:image" content="' . $e($twImage) . '">';
        }
        if ($twSite !== '') {
            $out[] = '<meta name="twitter:site" content="' . $e($twSite) . '">';
        }

        // Organization JSON-LD with official sameAs links
        $socialLinks = getSeoSmoSocialLinks($db);
        $sameAs = array_values(array_map(static fn (array $s): string => $s['url'], $socialLinks));
        $orgSchema = [
            '@context' => 'https://schema.org',
            '@type'    => 'Organization',
            'name'     => 'PYQLAB',
            'url'      => $baseUrl ?: 'https://pyqlab.in',
            'logo'     => $defaultImg,
        ];
        if (!empty($sameAs)) {
            $orgSchema['sameAs'] = $sameAs;
        }
        $out[] = '<script type="application/ld+json">' . json_encode($orgSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';

        if ($schemaJson !== '') {
            $decoded = json_decode($schemaJson, true);
            if (is_array($decoded)) {
                $out[] = '<script type="application/ld+json">' . json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
            }
        }

        // Optional GA4
        if ($ga4Id !== '' && preg_match('/^G-[A-Z0-9]+$/i', $ga4Id)) {
            $safeGa = $e($ga4Id);
            $out[] = "<script async src=\"https://www.googletagmanager.com/gtag/js?id={$safeGa}\"></script>";
            $out[] = "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{$safeGa}');</script>";
        }

        // Optional Meta Pixel
        if ($pixelId !== '' && preg_match('/^\d{6,20}$/', $pixelId)) {
            $safePx = $e($pixelId);
            $out[] = "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{$safePx}');fbq('track','PageView');</script>";
        }

        return implode("\n  ", $out) . "\n";
    }
}

if (!function_exists('generateSitemapXml')) {
    function generateSitemapXml(PDO $pdo, bool $writeFile = false): string
    {
        $base = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : 'https://pyqlab.in';
        $urls = [];
        $today = date('Y-m-d');

        foreach (getSeoSmoStaticPages() as $slug => $meta) {
            $loc = ($slug === 'index') ? ($base . '/') : ($base . '/' . $meta['path']);
            $urls[$loc] = [
                'loc'        => $loc,
                'lastmod'    => $today,
                'changefreq' => ($slug === 'index' || $slug === 'courses') ? 'daily' : 'weekly',
                'priority'   => $slug === 'index' ? '1.0' : '0.8',
            ];
        }

        try {
            $exams = $pdo->query("SELECT exam_code FROM exam_categories WHERE is_active = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($exams as $ex) {
                $loc = $base . '/courses.php?exam=' . urlencode(str_replace('_', ' ', (string) $ex['exam_code']));
                $urls[$loc] = [
                    'loc'        => $loc,
                    'lastmod'    => $today,
                    'changefreq' => 'weekly',
                    'priority'   => '0.85',
                ];
            }

            $subs = $pdo->query("SELECT id FROM sub_exams WHERE is_active = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($subs as $se) {
                $loc = $base . '/course_papers.php?sub_exam_id=' . (int) $se['id'];
                $urls[$loc] = [
                    'loc'        => $loc,
                    'lastmod'    => $today,
                    'changefreq' => 'weekly',
                    'priority'   => '0.80',
                ];
            }

            $papers = $pdo->query("SELECT id FROM year_wise_papers WHERE status = 'published' AND is_live = 1 ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($papers as $yp) {
                $loc = $base . '/exam-simulator.php?ywp_id=' . (int) $yp['id'];
                $urls[$loc] = [
                    'loc'        => $loc,
                    'lastmod'    => $today,
                    'changefreq' => 'monthly',
                    'priority'   => '0.70',
                ];
            }
        } catch (Throwable) {
        }

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $u) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
            $xml .= '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</lastmod>\n";
            $xml .= '    <changefreq>' . htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</changefreq>\n";
            $xml .= '    <priority>' . htmlspecialchars($u['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= "</urlset>\n";

        if ($writeFile) {
            @file_put_contents(dirname(__DIR__) . '/sitemap.xml', $xml);
        }

        return $xml;
    }
}
