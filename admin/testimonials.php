<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('cms.view');

$flash = $_SESSION['tm_flash'] ?? null;
$flashErr = $_SESSION['tm_err'] ?? null;
unset($_SESSION['tm_flash'], $_SESSION['tm_err']);

// Handle POST Actions (Create / Update / Toggle Active / Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf()) {
        $_SESSION['tm_err'] = 'Invalid security token. Please refresh and try again.';
        header('Location: testimonials.php');
        exit;
    }
    if (!hasAdminPerm($adminUser, 'cms.edit') && ($adminUser['role_slug'] ?? '') !== 'super_admin') {
        $_SESSION['tm_err'] = 'You do not have permission to modify testimonials.';
        header('Location: testimonials.php');
        exit;
    }
    $action = (string) ($_POST['action'] ?? 'save');

    try {
        if ($action === 'toggle_active') {
            $id = (int) ($_POST['id'] ?? 0);
            $nextActive = !empty($_POST['is_active']) ? 1 : 0;
            if ($id > 0) {
                $pdo->prepare('UPDATE testimonials SET is_active = ? WHERE id = ?')->execute([$nextActive, $id]);
                $_SESSION['tm_flash'] = $nextActive ? 'Testimonial activated.' : 'Testimonial hidden from landing page.';
            }
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $oldStmt = $pdo->prepare('SELECT photo FROM testimonials WHERE id = ? LIMIT 1');
                $oldStmt->execute([$id]);
                $oldPhoto = (string) ($oldStmt->fetchColumn() ?: '');
                if ($oldPhoto !== '' && str_starts_with($oldPhoto, 'uploads/testimonials/')) {
                    $abs = dirname(__DIR__) . '/' . $oldPhoto;
                    if (is_file($abs)) {
                        @unlink($abs);
                    }
                }
                $pdo->prepare('DELETE FROM testimonials WHERE id = ?')->execute([$id]);
                $_SESSION['tm_flash'] = 'Testimonial deleted.';
            }
        } elseif ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $category = ($_POST['category'] ?? 'student') === 'officer' ? 'officer' : 'student';
            $designation = trim((string) ($_POST['designation_or_exam'] ?? ''));
            $quote = trim((string) ($_POST['quote'] ?? ''));
            $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
            $displayOrder = (int) ($_POST['display_order'] ?? 0);
            $isActive = !empty($_POST['is_active']) ? 1 : 0;
            $removePhoto = !empty($_POST['remove_photo']);

            if ($name === '' || $designation === '' || $quote === '') {
                throw new RuntimeException('Name, Designation/Exam, and Quote are required.');
            }

            $oldPhoto = null;
            if ($id > 0) {
                $oStmt = $pdo->prepare('SELECT photo FROM testimonials WHERE id = ? LIMIT 1');
                $oStmt->execute([$id]);
                $oldPhoto = $oStmt->fetchColumn() ?: null;
            }
            $newPhoto = $removePhoto ? null : $oldPhoto;

            if (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['photo'];
                if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Photo upload failed (code ' . (int) $file['error'] . ').');
                }
                if ((int) $file['size'] > 2 * 1024 * 1024) {
                    throw new RuntimeException('Profile photo must be 2 MB or smaller.');
                }
                $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                    throw new RuntimeException('Invalid photo format. Allowed: PNG, JPG, JPEG, WEBP.');
                }
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $finfo ? (string) finfo_file($finfo, (string) $file['tmp_name']) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }
                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                    throw new RuntimeException('Invalid image MIME type.');
                }

                $uploadDir = dirname(__DIR__) . '/uploads/testimonials';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    throw new RuntimeException('Could not create uploads/testimonials directory.');
                }
                $filename = 'tm_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (!move_uploaded_file((string) $file['tmp_name'], $uploadDir . '/' . $filename)) {
                    throw new RuntimeException('Could not save uploaded photo.');
                }
                $newPhoto = 'uploads/testimonials/' . $filename;
            }

            if (($removePhoto || ($newPhoto !== $oldPhoto)) && $oldPhoto && str_starts_with((string) $oldPhoto, 'uploads/testimonials/')) {
                $oldAbs = dirname(__DIR__) . '/' . $oldPhoto;
                if (is_file($oldAbs)) {
                    @unlink($oldAbs);
                }
            }

            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE testimonials
                     SET name = ?, category = ?, designation_or_exam = ?, photo = ?, quote = ?, rating = ?, is_active = ?, display_order = ?
                     WHERE id = ?'
                )->execute([$name, $category, $designation, $newPhoto, $quote, $rating, $isActive, $displayOrder, $id]);
                $_SESSION['tm_flash'] = 'Testimonial updated successfully.';
            } else {
                $pdo->prepare(
                    'INSERT INTO testimonials (name, category, designation_or_exam, photo, quote, rating, is_active, display_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$name, $category, $designation, $newPhoto, $quote, $rating, $isActive, $displayOrder]);
                $_SESSION['tm_flash'] = 'Testimonial added successfully.';
            }
        }
    } catch (Throwable $e) {
        $_SESSION['tm_err'] = $e->getMessage();
    }

    header('Location: testimonials.php');
    exit;
}

$pageTitle = 'Testimonials Manager — PYQLAB Admin';
$activeNav = 'testimonials.php';
require_once __DIR__ . '/includes/admin_header.php';

$editId = (int) ($_GET['edit'] ?? 0);
$editRow = null;
if ($editId > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM testimonials WHERE id = ? LIMIT 1');
    $eStmt->execute([$editId]);
    $editRow = $eStmt->fetch() ?: null;
}

$rows = [];
try {
    $rows = $pdo->query('SELECT * FROM testimonials ORDER BY display_order ASC, id DESC')->fetchAll();
} catch (Throwable) {}
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Testimonials Manager</h1>
    <p class="mt-0.5 text-sm text-slate-600">Manage Selected Officer &amp; Student reviews displayed on the landing page.</p>
  </div>
  <div class="flex items-center gap-2">
    <a href="landing-page-cms.php" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-navy hover:bg-slate-50">
      &larr; Landing Page CMS
    </a>
    <a href="../index.php#testimonialsSection" target="_blank" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white hover:bg-emerald-900">
      Preview Live Section &nearr;
    </a>
  </div>
</div>

<?php if ($flash): ?>
  <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">
    <?= htmlspecialchars((string) $flash, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>
<?php if ($flashErr): ?>
  <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800">
    <?= htmlspecialchars((string) $flashErr, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
  <!-- Add / Edit Form -->
  <section class="lg:col-span-4 rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm h-fit">
    <h2 class="text-base font-extrabold text-navy mb-4">
      <?= $editRow ? 'Edit Testimonial #' . (int) $editRow['id'] : 'Add New Testimonial' ?>
    </h2>
    <form method="POST" enctype="multipart/form-data" data-lock-form="<?= $editRow ? 'true' : 'false' ?>" data-lock-label="✎ Edit Testimonial" class="space-y-3 text-xs">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editRow ? (int) $editRow['id'] : 0 ?>">

      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Full Name *</label>
        <input name="name" required value="<?= htmlspecialchars((string) ($editRow['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
               placeholder="e.g. Aarav Verma" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
      </div>

      <div class="grid grid-cols-2 gap-2.5">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Category *</label>
          <select name="category" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 bg-white font-bold">
            <option value="officer" <?= ($editRow['category'] ?? '') === 'officer' ? 'selected' : '' ?>>Selected Officer</option>
            <option value="student" <?= ($editRow['category'] ?? 'student') === 'student' ? 'selected' : '' ?>>Student / Aspirant</option>
          </select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Rating (1–5)</label>
          <select name="rating" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 bg-white font-bold">
            <?php for ($r = 5; $r >= 1; $r--): ?>
              <option value="<?= $r ?>" <?= (int) ($editRow['rating'] ?? 5) === $r ? 'selected' : '' ?>><?= $r ?> Star<?= $r > 1 ? 's' : '' ?></option>
            <?php endfor; ?>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Designation / Rank or Target Exam *</label>
        <input name="designation_or_exam" required
               value="<?= htmlspecialchars((string) ($editRow['designation_or_exam'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
               placeholder="e.g. IAS, AIR 42 (UPSC CSE) or UPSC CSE Aspirant"
               class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Testimonial Quote *</label>
        <textarea name="quote" rows="4" required placeholder="Write their review or success story..."
                  class="w-full rounded-xl border border-slate-200 px-3 py-2"><?= htmlspecialchars((string) ($editRow['quote'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Profile Photo (PNG/JPG/WEBP, Max 2MB)</label>
        <input type="file" name="photo" accept=".png,.jpg,.jpeg,.webp"
               class="w-full rounded-xl border border-slate-200 px-3 py-1.5 bg-slate-50 text-[11px]">
        <?php if (!empty($editRow['photo'])): ?>
          <div class="mt-2 flex items-center justify-between rounded-xl bg-slate-50 border border-slate-200 p-2">
            <img src="../<?= htmlspecialchars((string) $editRow['photo'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-10 h-10 rounded-full object-cover">
            <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-rose-600 cursor-pointer">
              <input type="checkbox" name="remove_photo" value="1"> Remove Photo
            </label>
          </div>
        <?php endif; ?>
      </div>

      <div class="grid grid-cols-2 gap-2.5 items-center pt-1">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Display Order</label>
          <input type="number" name="display_order" value="<?= (int) ($editRow['display_order'] ?? 0) ?>"
                 class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
        </div>
        <label class="inline-flex items-center gap-2 font-bold text-navy pt-4 cursor-pointer">
          <input type="checkbox" name="is_active" value="1" <?= !isset($editRow['is_active']) || (int) $editRow['is_active'] === 1 ? 'checked' : '' ?> class="w-4 h-4 accent-navy">
          <span>Active (Visible)</span>
        </label>
      </div>

      <div class="flex items-center gap-2 pt-2">
        <?php if ($editRow): ?>
          <a href="testimonials.php" class="px-4 py-2.5 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</a>
        <?php endif; ?>
        <button type="submit" class="flex-1 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold">
          <?= $editRow ? 'Update Testimonial' : 'Add Testimonial' ?>
        </button>
      </div>
    </form>
  </section>

  <!-- Testimonials List -->
  <section class="lg:col-span-8 rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h2 class="text-base font-extrabold text-navy">All Testimonials (<?= count($rows) ?>)</h2>
      <span class="text-xs text-slate-500">Ordered by Display Order ascending</span>
    </div>

    <?php if (empty($rows)): ?>
      <div class="py-10 text-center text-xs text-slate-400">No testimonials added yet.</div>
    <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($rows as $row):
          $isOff = ($row['category'] === 'officer');
          $isAct = (int) $row['is_active'] === 1;
        ?>
        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div class="flex items-start gap-3 min-w-0">
            <?php if (!empty($row['photo'])): ?>
              <img src="../<?= htmlspecialchars((string) $row['photo'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-11 h-11 rounded-full object-cover border border-slate-200 shrink-0">
            <?php else: ?>
              <div class="w-11 h-11 rounded-full bg-navy text-white flex items-center justify-center text-xs font-extrabold shrink-0">
                <?= htmlspecialchars(strtoupper(substr((string) $row['name'], 0, 2)), ENT_QUOTES, 'UTF-8') ?>
              </div>
            <?php endif; ?>
            <div class="min-w-0 space-y-1">
              <div class="flex flex-wrap items-center gap-1.5 text-[10px]">
                <span class="px-2 py-0.5 rounded-full font-extrabold uppercase <?= $isOff ? 'bg-navy text-white' : 'bg-sky-100 text-sky-800' ?>">
                  <?= $isOff ? 'Selected Officer' : 'Student' ?>
                </span>
                <span class="px-2 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">Order: <?= (int) $row['display_order'] ?></span>
                <span class="text-amber-500 font-bold"><?= str_repeat('★', (int) $row['rating']) ?></span>
              </div>
              <div class="text-sm font-extrabold text-navy">
                <?= htmlspecialchars((string) $row['name'], ENT_QUOTES, 'UTF-8') ?>
                <span class="text-xs font-semibold text-slate-500">&bull; <?= htmlspecialchars((string) $row['designation_or_exam'], ENT_QUOTES, 'UTF-8') ?></span>
              </div>
              <p class="text-xs text-slate-600 line-clamp-2">&ldquo;<?= htmlspecialchars((string) $row['quote'], ENT_QUOTES, 'UTF-8') ?>&rdquo;</p>
            </div>
          </div>

          <div class="flex items-center gap-1.5 shrink-0 text-xs">
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="action" value="toggle_active">
              <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
              <input type="hidden" name="is_active" value="<?= $isAct ? 0 : 1 ?>">
              <button type="submit" class="px-2.5 py-1.5 rounded-lg font-bold border <?= $isAct ? 'bg-emerald-100 border-emerald-300 text-emerald-800' : 'bg-slate-100 border-slate-300 text-slate-600' ?>">
                <?= $isAct ? 'Active' : 'Hidden' ?>
              </button>
            </form>
            <a href="testimonials.php?edit=<?= (int) $row['id'] ?>" class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 font-bold text-navy hover:bg-slate-100">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete this testimonial?');">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
              <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 font-bold text-rose-700 hover:bg-rose-100">Del</button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
