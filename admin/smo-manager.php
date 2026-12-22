<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
$adminUser = require_permission('manage_smo');

require_once __DIR__ . '/../includes/seo_smo_head.php';
require_once __DIR__ . '/../includes/AuditService.php';
ensureSeoSmoSchema($pdo);

$pageTitle = 'SMO Manager — PYQLAB Admin';
$activeNav = 'smo-manager.php';

$tab = (string) ($_GET['tab'] ?? 'global');
if (!in_array($tab, ['global', 'pages', 'exams', 'papers'], true)) {
    $tab = 'global';
}

$flashSuccess = '';
$flashWarning = '';
$flashError   = '';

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } else {
        try {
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

            $ogTitle = mb_substr(trim((string) ($_POST['og_title'] ?? '')), 0, 160);
            $ogDesc  = mb_substr(trim((string) ($_POST['og_description'] ?? '')), 0, 320);
            $ogImage = mb_substr(trim((string) ($_POST['og_image'] ?? '')), 0, 500);
            $ogType  = trim((string) ($_POST['og_type'] ?? 'website'));
            if (!in_array($ogType, ['website', 'article', 'product'], true)) {
                $ogType = 'website';
            }

            $twCard  = trim((string) ($_POST['twitter_card'] ?? 'summary_large_image'));
            if (!in_array($twCard, ['summary', 'summary_large_image'], true)) {
                $twCard = 'summary_large_image';
            }
            $twTitle = mb_substr(trim((string) ($_POST['twitter_title'] ?? '')), 0, 160);
            $twDesc  = mb_substr(trim((string) ($_POST['twitter_description'] ?? '')), 0, 320);
            $twImage = mb_substr(trim((string) ($_POST['twitter_image'] ?? '')), 0, 500);
            $twSite  = mb_substr(trim((string) ($_POST['twitter_site'] ?? '')), 0, 80);

            // Handle optional OG image upload with MIME, size, and 1200x630 aspect validation
            if (!empty($_FILES['og_image_file']['name']) && (int) ($_FILES['og_image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $f = $_FILES['og_image_file'];
                if ((int) $f['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Image upload failed (error code ' . (int) $f['error'] . ').');
                }
                if ((int) $f['size'] > 2 * 1024 * 1024) {
                    throw new RuntimeException('OG image must be 2 MB or smaller.');
                }
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = (string) $finfo->file($f['tmp_name']);
                $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!isset($extMap[$mime])) {
                    throw new RuntimeException('Invalid image type. Allowed: JPG, PNG, WEBP.');
                }
                $imgInfo = @getimagesize($f['tmp_name']);
                if (!$imgInfo || (int) $imgInfo[0] < 200 || (int) $imgInfo[1] < 200) {
                    throw new RuntimeException('Uploaded image is invalid or smaller than 200x200px.');
                }
                $ratio = $imgInfo[0] / max(1, $imgInfo[1]);
                if (abs($ratio - (1200 / 630)) > 0.35) {
                    $flashWarning = "Image uploaded ({$imgInfo[0]}x{$imgInfo[1]}px), but recommended Open Graph aspect ratio is 1200x630 (1.91:1).";
                }

                $uploadDir = dirname(__DIR__) . '/uploads/smo';
                if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
                    throw new RuntimeException('Could not create uploads/smo directory.');
                }
                $fileName = 'og_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
                $dest = $uploadDir . '/' . $fileName;
                if (!move_uploaded_file($f['tmp_name'], $dest)) {
                    throw new RuntimeException('Failed to save uploaded OG image.');
                }
                $ogImage = 'uploads/smo/' . $fileName;
                if ($twImage === '') {
                    $twImage = $ogImage;
                }
            }

            $socialFields = ['social_youtube', 'social_telegram', 'social_instagram', 'social_twitter', 'social_linkedin', 'social_facebook', 'social_whatsapp'];
            $socialVals = [];
            foreach ($socialFields as $sf) {
                if ($entityType === 'global') {
                    $val = trim((string) ($_POST[$sf] ?? ''));
                    if ($val !== '' && !preg_match('#^https?://#i', $val)) {
                        throw new RuntimeException("Social URL for {$sf} must start with http:// or https://");
                    }
                    $socialVals[$sf] = $val !== '' ? mb_substr($val, 0, 255) : null;
                } else {
                    $socialVals[$sf] = null;
                }
            }

            $stmt = $pdo->prepare(
                "INSERT INTO smo_settings
                    (entity_type, entity_id, og_title, og_description, og_image, og_type,
                     twitter_card, twitter_title, twitter_description, twitter_image, twitter_site,
                     social_youtube, social_telegram, social_instagram, social_twitter, social_linkedin, social_facebook, social_whatsapp, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    og_title = VALUES(og_title),
                    og_description = VALUES(og_description),
                    og_image = VALUES(og_image),
                    og_type = VALUES(og_type),
                    twitter_card = VALUES(twitter_card),
                    twitter_title = VALUES(twitter_title),
                    twitter_description = VALUES(twitter_description),
                    twitter_image = VALUES(twitter_image),
                    twitter_site = VALUES(twitter_site),
                    social_youtube = IF(VALUES(entity_type)='global', VALUES(social_youtube), social_youtube),
                    social_telegram = IF(VALUES(entity_type)='global', VALUES(social_telegram), social_telegram),
                    social_instagram = IF(VALUES(entity_type)='global', VALUES(social_instagram), social_instagram),
                    social_twitter = IF(VALUES(entity_type)='global', VALUES(social_twitter), social_twitter),
                    social_linkedin = IF(VALUES(entity_type)='global', VALUES(social_linkedin), social_linkedin),
                    social_facebook = IF(VALUES(entity_type)='global', VALUES(social_facebook), social_facebook),
                    social_whatsapp = IF(VALUES(entity_type)='global', VALUES(social_whatsapp), social_whatsapp),
                    updated_by = VALUES(updated_by)"
            );
            $stmt->execute([
                $entityType,
                $entityId,
                $ogTitle !== '' ? $ogTitle : null,
                $ogDesc !== '' ? $ogDesc : null,
                $ogImage !== '' ? $ogImage : null,
                $ogType,
                $twCard,
                $twTitle !== '' ? $twTitle : null,
                $twDesc !== '' ? $twDesc : null,
                $twImage !== '' ? $twImage : null,
                $twSite !== '' ? $twSite : null,
                $socialVals['social_youtube'],
                $socialVals['social_telegram'],
                $socialVals['social_instagram'],
                $socialVals['social_twitter'],
                $socialVals['social_linkedin'],
                $socialVals['social_facebook'],
                $socialVals['social_whatsapp'],
                (int) $adminUser['id'],
            ]);

            AuditService::logActivity(
                $pdo,
                (int) $adminUser['id'],
                (string) ($adminUser['role_slug'] ?? 'admin'),
                'smo.updated',
                "Updated SMO settings for {$entityType}" . ($entityId !== '' ? " ({$entityId})" : '')
            );
            $flashSuccess = 'SMO settings saved successfully.';
        } catch (Throwable $e) {
            $flashError = $e->getMessage();
        }
    }
}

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

$rowStmt = $pdo->prepare("SELECT * FROM smo_settings WHERE entity_type = ? AND entity_id = ? LIMIT 1");
$rowStmt->execute([$selType, $selId]);
$currentSmo = $rowStmt->fetch(PDO::FETCH_ASSOC) ?: [];
$globalSmo = $pdo->query("SELECT * FROM smo_settings WHERE entity_type = 'global' AND entity_id = '' LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];

$previewImg = seoSmoAbsUrl((string) ($currentSmo['og_image'] ?? ($globalSmo['og_image'] ?? 'assets/images/logo.png')));

require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <div class="text-xs font-extrabold uppercase tracking-wider text-saffron">Social Media Optimization</div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-navy">SMO Manager</h1>
      <p class="text-xs text-slate-600 mt-1">Configure Open Graph, Twitter/X cards, share thumbnails (1200x630), and official social links.</p>
    </div>
    <a href="seo-manager.php" class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-navy text-xs font-bold text-navy shadow-xs">
      Open SEO Manager &rarr;
    </a>
  </div>

  <?php if ($flashSuccess !== ''): ?>
    <div class="rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-xs font-bold">
      <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>
  <?php if ($flashWarning !== ''): ?>
    <div class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-xs font-bold">
      <?= htmlspecialchars($flashWarning, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>
  <?php if ($flashError !== ''): ?>
    <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 text-xs font-bold">
      <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3 text-xs font-bold">
    <?php
      $tabs = ['global' => 'Global & Social Profiles', 'pages' => 'Pages', 'exams' => 'Exams & Sub-Exams', 'papers' => 'Papers'];
      foreach ($tabs as $tKey => $tLabel):
        $active = ($tab === $tKey);
    ?>
      <a href="?tab=<?= urlencode($tKey) ?>"
         class="px-4 py-2 rounded-xl transition <?= $active ? 'bg-navy text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' ?>">
        <?= htmlspecialchars($tLabel, ENT_QUOTES, 'UTF-8') ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($tab === 'pages'): ?>
    <form method="GET" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center gap-3">
      <input type="hidden" name="tab" value="pages">
      <label class="text-xs font-extrabold text-navy">Select Page:</label>
      <select name="entity_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold bg-slate-50 min-w-[260px]">
        <?php foreach ($staticPages as $slug => $meta): ?>
          <option value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>" <?= $selId === $slug ? 'selected' : '' ?>>
            <?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?>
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
              [Exam] <?= htmlspecialchars($ex['exam_name'], ENT_QUOTES, 'UTF-8') ?>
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
      <label class="text-xs font-extrabold text-navy">Select Paper:</label>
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
    <form method="POST" enctype="multipart/form-data" class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="entity_type" value="<?= htmlspecialchars($selType, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="entity_id" value="<?= htmlspecialchars($selId, ENT_QUOTES, 'UTF-8') ?>">

      <div class="grid sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-extrabold text-navy mb-1">Open Graph Title (`og:title`)</label>
          <input type="text" id="smoOgTitle" name="og_title" maxlength="160" oninput="updateSocialPreview()"
                 value="<?= htmlspecialchars((string) ($currentSmo['og_title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="<?= htmlspecialchars((string) ($globalSmo['og_title'] ?? 'PYQLAB'), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
        </div>
        <div>
          <label class="block text-xs font-extrabold text-navy mb-1">OG Type (`og:type`)</label>
          <?php $curOgType = (string) ($currentSmo['og_type'] ?? 'website'); ?>
          <select name="og_type" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold bg-slate-50">
            <?php foreach (['website', 'article', 'product'] as $ot): ?>
              <option value="<?= $ot ?>" <?= $curOgType === $ot ? 'selected' : '' ?>><?= $ot ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-xs font-extrabold text-navy mb-1">Open Graph Description (`og:description`)</label>
        <textarea id="smoOgDesc" name="og_description" rows="2" maxlength="320" oninput="updateSocialPreview()"
                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"><?= htmlspecialchars((string) ($currentSmo['og_description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
      </div>

      <div class="grid sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-extrabold text-navy mb-1">OG Image Path / URL</label>
          <input type="text" id="smoOgImage" name="og_image" maxlength="500" oninput="updateSocialPreview()"
                 value="<?= htmlspecialchars((string) ($currentSmo['og_image'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="uploads/smo/banner.jpg"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
        </div>
        <div>
          <label class="block text-xs font-extrabold text-navy mb-1">Upload OG Image (1200x630 JPG/PNG/WEBP, max 2MB)</label>
          <input type="file" name="og_image_file" accept=".jpg,.jpeg,.png,.webp"
                 class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
        </div>
      </div>

      <div class="pt-3 border-t border-slate-200 grid sm:grid-cols-3 gap-3">
        <div>
          <label class="block text-[11px] font-extrabold text-navy mb-1">Twitter Card</label>
          <?php $curTwCard = (string) ($currentSmo['twitter_card'] ?? 'summary_large_image'); ?>
          <select name="twitter_card" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold bg-slate-50">
            <option value="summary_large_image" <?= $curTwCard === 'summary_large_image' ? 'selected' : '' ?>>summary_large_image</option>
            <option value="summary" <?= $curTwCard === 'summary' ? 'selected' : '' ?>>summary</option>
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-extrabold text-navy mb-1">Twitter @handle</label>
          <input type="text" name="twitter_site" placeholder="@pyqlab" maxlength="80"
                 value="<?= htmlspecialchars((string) ($currentSmo['twitter_site'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
        </div>
        <div>
          <label class="block text-[11px] font-extrabold text-navy mb-1">Twitter Title Override</label>
          <input type="text" name="twitter_title" maxlength="160"
                 value="<?= htmlspecialchars((string) ($currentSmo['twitter_title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
        </div>
      </div>

      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-extrabold text-navy mb-1">Twitter Description Override</label>
          <input type="text" name="twitter_description" maxlength="320"
                 value="<?= htmlspecialchars((string) ($currentSmo['twitter_description'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
        </div>
        <div>
          <label class="block text-[11px] font-extrabold text-navy mb-1">Twitter Image URL Override</label>
          <input type="text" name="twitter_image" maxlength="500"
                 value="<?= htmlspecialchars((string) ($currentSmo['twitter_image'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
        </div>
      </div>

      <?php if ($tab === 'global'): ?>
        <div class="pt-4 border-t border-slate-200 space-y-3">
          <div class="text-xs font-extrabold text-navy">Official Social Profile URLs (Footer &amp; JSON-LD `sameAs`)</div>
          <div class="grid sm:grid-cols-2 gap-3">
            <?php
              $socials = [
                'social_youtube'   => 'YouTube URL',
                'social_telegram'  => 'Telegram Channel URL',
                'social_instagram' => 'Instagram URL',
                'social_twitter'   => 'X / Twitter URL',
                'social_linkedin'  => 'LinkedIn URL',
                'social_facebook'  => 'Facebook URL',
                'social_whatsapp'  => 'WhatsApp Channel URL',
              ];
              foreach ($socials as $sKey => $sLabel):
            ?>
              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1"><?= htmlspecialchars($sLabel, ENT_QUOTES, 'UTF-8') ?></label>
                <input type="url" name="<?= $sKey ?>" placeholder="https://..." maxlength="255"
                       value="<?= htmlspecialchars((string) ($currentSmo[$sKey] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="pt-2">
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white text-xs font-extrabold shadow-xs transition">
          Save SMO Settings
        </button>
      </div>
    </form>

    <!-- Live Social Card Preview -->
    <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
      <div>
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Live Social Card Preview</div>
        <h2 class="text-base font-extrabold text-navy">WhatsApp / Facebook / LinkedIn / X</h2>
      </div>
      <div class="rounded-2xl border border-slate-200 overflow-hidden bg-slate-50 shadow-2xs">
        <div class="aspect-[1200/630] bg-slate-200 overflow-hidden flex items-center justify-center">
          <img id="smoPreviewImg" src="<?= htmlspecialchars($previewImg, ENT_QUOTES, 'UTF-8') ?>" alt="OG Preview" class="w-full h-full object-cover">
        </div>
        <div class="p-4 space-y-1 bg-white border-t border-slate-200">
          <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">pyqlab.in</div>
          <div id="smoPreviewTitle" class="text-sm font-extrabold text-slate-900 line-clamp-2">
            <?= htmlspecialchars((string) ($currentSmo['og_title'] ?: ($globalSmo['og_title'] ?? 'PYQLAB')), ENT_QUOTES, 'UTF-8') ?>
          </div>
          <div id="smoPreviewDesc" class="text-xs text-slate-600 line-clamp-2">
            <?= htmlspecialchars((string) ($currentSmo['og_description'] ?: ($globalSmo['og_description'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const smoFbTitle = <?= json_encode((string) ($globalSmo['og_title'] ?? 'PYQLAB'), JSON_UNESCAPED_UNICODE) ?>;
const smoFbDesc  = <?= json_encode((string) ($globalSmo['og_description'] ?? ''), JSON_UNESCAPED_UNICODE) ?>;
const smoBaseUrl = <?= json_encode(rtrim((string) BASE_URL, '/') . '/', JSON_UNESCAPED_UNICODE) ?>;

function updateSocialPreview() {
  const t = document.getElementById('smoOgTitle')?.value.trim() || smoFbTitle;
  const d = document.getElementById('smoOgDesc')?.value.trim() || smoFbDesc;
  const i = document.getElementById('smoOgImage')?.value.trim() || '';
  document.getElementById('smoPreviewTitle').textContent = t;
  document.getElementById('smoPreviewDesc').textContent = d;
  if (i) {
    document.getElementById('smoPreviewImg').src = /^https?:\/\//i.test(i) ? i : (smoBaseUrl + i.replace(/^\/+/, ''));
  }
}
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
