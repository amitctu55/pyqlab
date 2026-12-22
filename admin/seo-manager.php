<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
$adminUser = require_permission('manage_seo');

require_once __DIR__ . '/../includes/seo_smo_head.php';
require_once __DIR__ . '/../includes/AuditService.php';
ensureSeoSmoSchema($pdo);

$pageTitle = 'SEO Manager — PYQLAB Admin';
$activeNav = 'seo-manager.php';

$tab = (string) ($_GET['tab'] ?? 'global');
if (!in_array($tab, ['global', 'pages', 'exams', 'papers', 'sitemap'], true)) {
    $tab = 'global';
}

$flashSuccess = '';
$flashError = '';

$staticPages = getSeoSmoStaticPages();
$exams = $pdo->query("SELECT id, exam_code, exam_name FROM exam_categories ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$subExams = $pdo->query(
    "SELECT se.id, se.sub_exam_code, se.sub_exam_full_name, ec.exam_code
     FROM sub_exams se JOIN exam_categories ec ON ec.id = se.exam_category_id
     ORDER BY ec.id ASC, se.id ASC"
)->fetchAll(PDO::FETCH_ASSOC);
$papers = $pdo->query(
    "SELECT ywp.id, ywp.paper_title, ywp.paper_year, ec.exam_code, se.sub_exam_code
     FROM year_wise_papers ywp
     JOIN exam_categories ec ON ec.id = ywp.exam_category_id
     JOIN sub_exams se ON se.id = ywp.sub_exam_id
     ORDER BY ywp.id DESC LIMIT 200"
)->fetchAll(PDO::FETCH_ASSOC);

$robotsPath = dirname(__DIR__) . '/robots.txt';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        try {
            if ($action === 'save_seo') {
                $entityType = (string) ($_POST['entity_type'] ?? 'global');
                $entityId   = trim((string) ($_POST['entity_id'] ?? ''));
                if (!in_array($entityType, ['global', 'page', 'exam', 'sub_exam', 'paper'], true)) {
                    throw new RuntimeException('Invalid entity type.');
                }
                if ($entityType === 'global') {
                    $entityId = '';
                } elseif ($entityId === '') {
                    throw new RuntimeException('Please select a target entity.');
                }

                $metaTitle    = mb_substr(trim((string) ($_POST['meta_title'] ?? '')), 0, 160);
                $metaDesc     = mb_substr(trim((string) ($_POST['meta_description'] ?? '')), 0, 320);
                $metaKeywords = mb_substr(trim((string) ($_POST['meta_keywords'] ?? '')), 0, 500);
                $canonical    = mb_substr(trim((string) ($_POST['canonical_url'] ?? '')), 0, 500);
                $robots       = trim((string) ($_POST['robots_directive'] ?? 'index,follow'));
                if (!in_array($robots, ['index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow'], true)) {
                    $robots = 'index,follow';
                }

                $schemaRaw = trim((string) ($_POST['schema_json'] ?? ''));
                if ($schemaRaw !== '') {
                    json_decode($schemaRaw, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        throw new RuntimeException('Schema JSON-LD is invalid JSON: ' . json_last_error_msg());
                    }
                }

                $ga4Id    = ($entityType === 'global') ? mb_substr(trim((string) ($_POST['ga4_id'] ?? '')), 0, 64) : null;
                $gscToken = ($entityType === 'global') ? mb_substr(trim((string) ($_POST['gsc_verification'] ?? '')), 0, 255) : null;
                $pixelId  = ($entityType === 'global') ? mb_substr(trim((string) ($_POST['meta_pixel_id'] ?? '')), 0, 64) : null;

                $stmt = $pdo->prepare(
                    "INSERT INTO seo_settings
                        (entity_type, entity_id, meta_title, meta_description, meta_keywords, canonical_url, robots_directive, schema_json, ga4_id, gsc_verification, meta_pixel_id, updated_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        meta_title = VALUES(meta_title),
                        meta_description = VALUES(meta_description),
                        meta_keywords = VALUES(meta_keywords),
                        canonical_url = VALUES(canonical_url),
                        robots_directive = VALUES(robots_directive),
                        schema_json = VALUES(schema_json),
                        ga4_id = COALESCE(VALUES(ga4_id), ga4_id),
                        gsc_verification = COALESCE(VALUES(gsc_verification), gsc_verification),
                        meta_pixel_id = COALESCE(VALUES(meta_pixel_id), meta_pixel_id),
                        updated_by = VALUES(updated_by)"
                );
                $stmt->execute([
                    $entityType,
                    $entityId,
                    $metaTitle !== '' ? $metaTitle : null,
                    $metaDesc !== '' ? $metaDesc : null,
                    $metaKeywords !== '' ? $metaKeywords : null,
                    $canonical !== '' ? $canonical : null,
                    $robots,
                    $schemaRaw !== '' ? $schemaRaw : null,
                    $ga4Id !== '' ? $ga4Id : null,
                    $gscToken !== '' ? $gscToken : null,
                    $pixelId !== '' ? $pixelId : null,
                    (int) $adminUser['id'],
                ]);

                AuditService::logActivity(
                    $pdo,
                    (int) $adminUser['id'],
                    (string) ($adminUser['role_slug'] ?? 'admin'),
                    'seo.updated',
                    "Updated SEO metadata for {$entityType}" . ($entityId !== '' ? " ({$entityId})" : '')
                );
                $flashSuccess = 'SEO metadata saved successfully.';
            } elseif ($action === 'save_robots') {
                $tab = 'sitemap';
                $robotsTxt = str_replace("\0", '', trim((string) ($_POST['robots_txt'] ?? '')));
                if (strlen($robotsTxt) > 20000) {
                    throw new RuntimeException('robots.txt exceeds maximum allowed size (20 KB).');
                }
                if (preg_match('/<\?php|<script/i', $robotsTxt)) {
                    throw new RuntimeException('Invalid script/PHP tags detected in robots.txt.');
                }
                if (@file_put_contents($robotsPath, $robotsTxt . "\n") === false) {
                    throw new RuntimeException('Could not write robots.txt on disk.');
                }
                AuditService::logActivity($pdo, (int) $adminUser['id'], (string) ($adminUser['role_slug'] ?? 'admin'), 'seo.robots_updated', 'Updated robots.txt');
                $flashSuccess = 'robots.txt saved successfully.';
            } elseif ($action === 'regenerate_sitemap') {
                $tab = 'sitemap';
                $xml = generateSitemapXml($pdo, true);
                $urlCount = substr_count($xml, '<url>');
                AuditService::logActivity($pdo, (int) $adminUser['id'], (string) ($adminUser['role_slug'] ?? 'admin'), 'seo.sitemap_regenerated', "Regenerated sitemap.xml ({$urlCount} URLs)");
                $flashSuccess = "sitemap.xml regenerated successfully with {$urlCount} URLs.";
            }
        } catch (Throwable $e) {
            $flashError = $e->getMessage();
        }
    }
}

// Resolve selected entity for current tab
$selType = 'global';
$selId = '';
if ($tab === 'pages') {
    $selType = 'page';
    $selId = (string) ($_REQUEST['entity_id'] ?? 'index');
    if (!isset($staticPages[$selId])) {
        $selId = 'index';
    }
} elseif ($tab === 'exams') {
    $rawSel = (string) ($_REQUEST['entity_key'] ?? '');
    if (preg_match('/^(exam|sub_exam):(\d+)$/', $rawSel, $m)) {
        $selType = $m[1];
        $selId = $m[2];
    } elseif (!empty($exams)) {
        $selType = 'exam';
        $selId = (string) $exams[0]['id'];
    }
} elseif ($tab === 'papers') {
    $selType = 'paper';
    $selId = (string) ($_REQUEST['entity_id'] ?? ($papers[0]['id'] ?? ''));
}

$rowStmt = $pdo->prepare("SELECT * FROM seo_settings WHERE entity_type = ? AND entity_id = ? LIMIT 1");
$rowStmt->execute([$selType, $selId]);
$currentSeo = $rowStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$globalRow = $pdo->query("SELECT * FROM seo_settings WHERE entity_type = 'global' AND entity_id = '' LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];

$robotsContent = file_exists($robotsPath)
    ? (string) file_get_contents($robotsPath)
    : "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /api/\nSitemap: " . rtrim((string) BASE_URL, '/') . "/sitemap.xml.php\n";

$sitemapFileExists = file_exists(dirname(__DIR__) . '/sitemap.xml');
$sitemapMtime = $sitemapFileExists ? date('d M Y, h:i A', (int) filemtime(dirname(__DIR__) . '/sitemap.xml')) : 'Not generated yet';

require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <div class="text-xs font-extrabold uppercase tracking-wider text-saffron">Search Engine Optimization</div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-navy">SEO Manager</h1>
      <p class="text-xs text-slate-600 mt-1">Manage meta tags, canonical URLs, JSON-LD schema, analytics tags, robots.txt, and XML sitemaps.</p>
    </div>
    <a href="smo-manager.php" class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-navy text-xs font-bold text-navy shadow-xs">
      Open SMO Manager &rarr;
    </a>
  </div>

  <?php if ($flashSuccess !== ''): ?>
    <div class="rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-xs font-bold">
      <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>
  <?php if ($flashError !== ''): ?>
    <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 text-xs font-bold">
      <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <!-- Tabs -->
  <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3 text-xs font-bold">
    <?php
      $tabs = [
        'global'  => 'Global Defaults',
        'pages'   => 'Pages',
        'exams'   => 'Exams & Sub-Exams',
        'papers'  => 'Papers',
        'sitemap' => 'Sitemap & Robots',
      ];
      foreach ($tabs as $tKey => $tLabel):
        $active = ($tab === $tKey);
    ?>
      <a href="?tab=<?= urlencode($tKey) ?>"
         class="px-4 py-2 rounded-xl transition <?= $active ? 'bg-navy text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' ?>">
        <?= htmlspecialchars($tLabel, ENT_QUOTES, 'UTF-8') ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($tab === 'sitemap'): ?>
    <div class="grid lg:grid-cols-2 gap-6">
      <!-- Sitemap Card -->
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-lg font-extrabold text-navy">XML Sitemap Generator</h2>
            <p class="text-xs text-slate-500">Includes all static pages, active exams, sub-exams, and published papers.</p>
          </div>
          <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">Live</span>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 text-xs space-y-1.5">
          <div><span class="font-bold text-slate-700">Dynamic Endpoint:</span> <a href="<?= htmlspecialchars(BASE_URL . '/sitemap.xml.php', ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="text-sky-700 underline font-mono"><?= htmlspecialchars(BASE_URL . '/sitemap.xml.php', ENT_QUOTES, 'UTF-8') ?></a></div>
          <div><span class="font-bold text-slate-700">Static File (`sitemap.xml`):</span> <?= htmlspecialchars($sitemapMtime, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <form method="POST" class="flex flex-wrap gap-3">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="regenerate_sitemap">
          <button type="submit" class="px-5 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white text-xs font-extrabold shadow-xs transition">
            Regenerate sitemap.xml Now
          </button>
          <a href="<?= htmlspecialchars(BASE_URL . '/sitemap.xml.php', ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
            View Dynamic XML &nearr;
          </a>
        </form>
      </div>

      <!-- Robots.txt Card -->
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div>
          <h2 class="text-lg font-extrabold text-navy">robots.txt Editor</h2>
          <p class="text-xs text-slate-500">Controls search engine crawler access for PYQLAB.</p>
        </div>
        <form method="POST" class="space-y-3">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="save_robots">
          <textarea name="robots_txt" rows="8" class="w-full rounded-xl border border-slate-300 p-3 font-mono text-xs bg-slate-50 focus:bg-white outline-none focus:border-navy"><?= htmlspecialchars($robotsContent, ENT_QUOTES, 'UTF-8') ?></textarea>
          <button type="submit" class="px-5 py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white text-xs font-extrabold transition">
            Save robots.txt
          </button>
        </form>
      </div>
    </div>

  <?php else: ?>
    <!-- Entity Selector for Pages / Exams / Papers -->
    <?php if ($tab === 'pages'): ?>
      <form method="GET" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center gap-3">
        <input type="hidden" name="tab" value="pages">
        <label class="text-xs font-extrabold text-navy">Select Page:</label>
        <select name="entity_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold bg-slate-50 min-w-[260px]">
          <?php foreach ($staticPages as $slug => $meta): ?>
            <option value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>" <?= $selId === $slug ? 'selected' : '' ?>>
              <?= htmlspecialchars($meta['label'] . ' (' . $meta['path'] . ')', ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    <?php elseif ($tab === 'exams'): ?>
      <form method="GET" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center gap-3">
        <input type="hidden" name="tab" value="exams">
        <label class="text-xs font-extrabold text-navy">Select Exam or Sub-Exam:</label>
        <select name="entity_key" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold bg-slate-50 min-w-[320px]">
          <optgroup label="Exam Categories">
            <?php foreach ($exams as $ex): $val = 'exam:' . $ex['id']; ?>
              <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>" <?= ($selType === 'exam' && $selId === (string) $ex['id']) ? 'selected' : '' ?>>
                [Exam] <?= htmlspecialchars($ex['exam_name'] . ' (' . $ex['exam_code'] . ')', ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
          <optgroup label="Sub-Exams">
            <?php foreach ($subExams as $se): $val = 'sub_exam:' . $se['id']; ?>
              <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>" <?= ($selType === 'sub_exam' && $selId === (string) $se['id']) ? 'selected' : '' ?>>
                [Sub-Exam] <?= htmlspecialchars($se['exam_code'] . ' — ' . $se['sub_exam_full_name'], ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
        </select>
      </form>
    <?php elseif ($tab === 'papers'): ?>
      <form method="GET" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center gap-3">
        <input type="hidden" name="tab" value="papers">
        <label class="text-xs font-extrabold text-navy">Select Year-Wise Paper:</label>
        <select name="entity_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold bg-slate-50 min-w-[360px]">
          <?php foreach ($papers as $yp): ?>
            <option value="<?= (int) $yp['id'] ?>" <?= $selId === (string) $yp['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($yp['exam_code'] . ' ' . $yp['sub_exam_code'] . ' — ' . $yp['paper_title'] . ' (' . $yp['paper_year'] . ')', ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    <?php endif; ?>

    <div class="grid lg:grid-cols-12 gap-6 items-start">
      <!-- SEO Form -->
      <form method="POST" class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="save_seo">
        <input type="hidden" name="entity_type" value="<?= htmlspecialchars($selType, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="entity_id" value="<?= htmlspecialchars($selId, ENT_QUOTES, 'UTF-8') ?>">

        <div>
          <div class="flex justify-between items-center mb-1">
            <label class="text-xs font-extrabold text-navy">Meta Title</label>
            <span id="seoTitleCount" class="text-[11px] font-bold text-slate-500">0 / 60 chars</span>
          </div>
          <input type="text" id="seoMetaTitle" name="meta_title" maxlength="160" oninput="updateSerpPreview()"
                 value="<?= htmlspecialchars((string) ($currentSeo['meta_title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="<?= htmlspecialchars((string) ($globalRow['meta_title'] ?? 'Leave empty to inherit parent/global title'), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs outline-none focus:border-navy">
        </div>

        <div>
          <div class="flex justify-between items-center mb-1">
            <label class="text-xs font-extrabold text-navy">Meta Description</label>
            <span id="seoDescCount" class="text-[11px] font-bold text-slate-500">0 / 160 chars</span>
          </div>
          <textarea id="seoMetaDesc" name="meta_description" rows="3" maxlength="320" oninput="updateSerpPreview()"
                    placeholder="<?= htmlspecialchars((string) ($globalRow['meta_description'] ?? 'Leave empty to inherit parent/global description'), ENT_QUOTES, 'UTF-8') ?>"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs outline-none focus:border-navy"><?= htmlspecialchars((string) ($currentSeo['meta_description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-extrabold text-navy mb-1">Meta Keywords</label>
            <input type="text" name="meta_keywords" maxlength="500"
                   value="<?= htmlspecialchars((string) ($currentSeo['meta_keywords'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs outline-none focus:border-navy">
          </div>
          <div>
            <label class="block text-xs font-extrabold text-navy mb-1">Robots Directive</label>
            <?php $curRob = (string) ($currentSeo['robots_directive'] ?? 'index,follow'); ?>
            <select name="robots_directive" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold bg-slate-50">
              <?php foreach (['index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow'] as $robOpt): ?>
                <option value="<?= $robOpt ?>" <?= $curRob === $robOpt ? 'selected' : '' ?>><?= $robOpt ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div>
          <label class="block text-xs font-extrabold text-navy mb-1">Canonical URL (Optional)</label>
          <input type="url" id="seoCanonical" name="canonical_url" maxlength="500" oninput="updateSerpPreview()"
                 value="<?= htmlspecialchars((string) ($currentSeo['canonical_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="<?= htmlspecialchars(rtrim((string) BASE_URL, '/') . '/', ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs outline-none focus:border-navy">
        </div>

        <div>
          <label class="block text-xs font-extrabold text-navy mb-1">Custom JSON-LD Schema Override (Optional)</label>
          <textarea name="schema_json" rows="4" placeholder='{"@context":"https://schema.org","@type":"Course","name":"..."}'
                    class="w-full rounded-xl border border-slate-300 p-3 font-mono text-xs bg-slate-50 focus:bg-white outline-none focus:border-navy"><?= htmlspecialchars((string) ($currentSeo['schema_json'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <?php if ($tab === 'global'): ?>
          <div class="pt-3 border-t border-slate-200 grid sm:grid-cols-3 gap-3">
            <div>
              <label class="block text-[11px] font-extrabold text-navy mb-1">GA4 Measurement ID</label>
              <input type="text" name="ga4_id" placeholder="G-XXXXXXXXXX" maxlength="64"
                     value="<?= htmlspecialchars((string) ($currentSeo['ga4_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
            </div>
            <div>
              <label class="block text-[11px] font-extrabold text-navy mb-1">Google Search Console Token</label>
              <input type="text" name="gsc_verification" placeholder="google-site-verification content" maxlength="255"
                     value="<?= htmlspecialchars((string) ($currentSeo['gsc_verification'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
            </div>
            <div>
              <label class="block text-[11px] font-extrabold text-navy mb-1">Meta / FB Pixel ID</label>
              <input type="text" name="meta_pixel_id" placeholder="123456789012345" maxlength="64"
                     value="<?= htmlspecialchars((string) ($currentSeo['meta_pixel_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
            </div>
          </div>
        <?php endif; ?>

        <div class="pt-2">
          <button type="submit" class="px-6 py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white text-xs font-extrabold shadow-xs transition">
            Save SEO Settings
          </button>
        </div>
      </form>

      <!-- Live Google SERP Preview -->
      <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div>
          <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Live Preview</div>
          <h2 class="text-base font-extrabold text-navy">Google Search Result (SERP)</h2>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-1.5 shadow-2xs">
          <div id="serpUrl" class="text-xs text-emerald-800 truncate"><?= htmlspecialchars(rtrim((string) BASE_URL, '/') . '/', ENT_QUOTES, 'UTF-8') ?></div>
          <div id="serpTitle" class="text-lg font-medium text-[#1a0dab] leading-snug break-words">PYQLAB</div>
          <div id="serpDesc" class="text-xs text-[#4d5156] leading-relaxed break-words">Practice authentic bilingual PYQs on PYQLAB.</div>
        </div>
        <?php if (!empty($currentSeo['updated_at'])): ?>
          <div class="text-[11px] text-slate-500">
            Last updated: <strong><?= htmlspecialchars((string) $currentSeo['updated_at'], ENT_QUOTES, 'UTF-8') ?></strong>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
const fallbackTitle = <?= json_encode((string) ($globalRow['meta_title'] ?? 'PYQLAB — Bilingual PYQ Practice'), JSON_UNESCAPED_UNICODE) ?>;
const fallbackDesc  = <?= json_encode((string) ($globalRow['meta_description'] ?? 'Practice authentic bilingual PYQs with CBT mock tests and AIR analytics.'), JSON_UNESCAPED_UNICODE) ?>;
const fallbackUrl   = <?= json_encode(rtrim((string) BASE_URL, '/') . '/', JSON_UNESCAPED_UNICODE) ?>;

function updateSerpPreview() {
  const tEl = document.getElementById('seoMetaTitle');
  const dEl = document.getElementById('seoMetaDesc');
  const cEl = document.getElementById('seoCanonical');
  if (!tEl || !dEl) return;

  const tVal = tEl.value.trim();
  const dVal = dEl.value.trim();
  const cVal = cEl ? cEl.value.trim() : '';

  const tCnt = document.getElementById('seoTitleCount');
  const dCnt = document.getElementById('seoDescCount');
  if (tCnt) {
    tCnt.textContent = `${tVal.length} / 60 chars`;
    tCnt.className = 'text-[11px] font-bold ' + (tVal.length > 60 ? 'text-rose-600' : 'text-emerald-700');
  }
  if (dCnt) {
    dCnt.textContent = `${dVal.length} / 160 chars`;
    dCnt.className = 'text-[11px] font-bold ' + (dVal.length > 160 ? 'text-rose-600' : 'text-emerald-700');
  }

  document.getElementById('serpTitle').textContent = tVal || fallbackTitle;
  document.getElementById('serpDesc').textContent = dVal || fallbackDesc;
  document.getElementById('serpUrl').textContent = cVal || fallbackUrl;
}
updateSerpPreview();
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
