<?php
declare(strict_types=1);

$pageTitle = 'Our Stories, Achievers & Gallery — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';

$achievements = [];
$achievers = [];
$gallery = [];
try {
    $achievements = $pdo->query('SELECT * FROM achievements WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    $achievers = $pdo->query('SELECT * FROM achievers WHERE is_featured = 1 ORDER BY sort_order ASC, id DESC')->fetchAll();
    $gallery = $pdo->query('SELECT * FROM gallery_items WHERE is_visible = 1 ORDER BY sort_order ASC, id DESC')->fetchAll();
} catch (Throwable) {}
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-10">

  <div>
    <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">RESULTS &amp; COMMUNITY</div>
    <h1 class="text-3xl sm:text-4xl font-extrabold text-[#0F172A] mt-1">Our Stories, Toppers &amp; Gallery</h1>
    <p class="text-sm sm:text-base text-[#475569] mt-1">Celebrating PYQLAB aspirants who turned structured PYQ mastery into top ranks.</p>
  </div>

  <?php if ($cmsEnabled('show_achievements_section') && !empty($achievements)): ?>
  <!-- Platform Milestones -->
  <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
    <div class="mb-6">
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">MILESTONES</div>
      <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Platform Achievements</h2>
    </div>
    <div class="grid sm:grid-cols-3 gap-5">
      <?php foreach ($achievements as $a): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-6 text-center">
          <div class="text-3xl font-extrabold accent-text"><?= htmlspecialchars((string) $a['stat_number'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="font-bold text-[#0F172A] text-sm mt-1"><?= htmlspecialchars((string) $a['title_en'], ENT_QUOTES, 'UTF-8') ?></div>
          <?php if (!empty($a['description'])): ?>
            <div class="text-xs text-[#475569] mt-1"><?= htmlspecialchars((string) $a['description'], ENT_QUOTES, 'UTF-8') ?></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($cmsEnabled('show_achievers_section')): ?>
  <!-- Our Achievers / Toppers -->
  <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
    <div class="mb-6">
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">TOPPERS SHOWCASE</div>
      <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Our Achievers</h2>
    </div>
    <?php if (empty($achievers)): ?>
      <div class="rounded-2xl border border-dashed border-[#CBD5E1] p-10 text-center text-sm text-[#64748B]">
        Topper stories added in Admin &rarr; Gallery &amp; Achievers will appear here.
      </div>
    <?php else: ?>
      <div class="grid md:grid-cols-3 gap-5">
        <?php foreach ($achievers as $ac): ?>
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 accent-border-hover">
            <div class="flex items-center gap-3 mb-3">
              <img src="<?= htmlspecialchars($ac['photo_url'] ?: 'assets/images/favicon.png', ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($ac['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                class="w-12 h-12 rounded-full object-cover border border-[#E2E8F0]">
              <div>
                <div class="font-extrabold text-[#0F172A] text-sm"><?= htmlspecialchars($ac['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-xs font-bold accent-text"><?= htmlspecialchars($ac['rank_badge'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($ac['exam_year'], ENT_QUOTES, 'UTF-8') ?></div>
              </div>
            </div>
            <?php if (!empty($ac['quote_en'])): ?>
              <p class="text-xs text-[#475569] italic leading-relaxed">"<?= htmlspecialchars($ac['quote_en'], ENT_QUOTES, 'UTF-8') ?>"</p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($cmsEnabled('show_gallery_section')): ?>
  <!-- Media Gallery -->
  <section id="gallerySection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
    <div class="mb-6">
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">SEMINARS &amp; EVENTS</div>
      <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Photo Gallery</h2>
    </div>
    <?php if (empty($gallery)): ?>
      <div class="rounded-2xl border border-dashed border-[#CBD5E1] p-10 text-center text-sm text-[#64748B]">
        Event and seminar photos uploaded in Admin &rarr; Gallery &amp; Achievers will appear here.
      </div>
    <?php else: ?>
      <div class="grid sm:grid-cols-2 md:grid-cols-3 gap-5">
        <?php foreach ($gallery as $g): ?>
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] overflow-hidden cursor-pointer accent-border-hover"
               onclick="openGalleryLightbox('<?= htmlspecialchars($g['image_url'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($g['title_en'], ENT_QUOTES, 'UTF-8') ?>')">
            <img src="<?= htmlspecialchars($g['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($g['title_en'], ENT_QUOTES, 'UTF-8') ?>" class="w-full h-44 object-cover bg-[#F1F5F9]">
            <div class="p-4">
              <div class="font-bold text-[#0F172A] text-sm"><?= htmlspecialchars($g['title_en'], ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-[11px] font-bold accent-text uppercase mt-0.5"><?= htmlspecialchars($g['category'] ?? 'Events', ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</main>

<div id="galleryLightbox" class="hidden fixed inset-0 z-50 bg-slate-900/75 flex items-center justify-center p-4" onclick="this.classList.add('hidden')">
  <div class="max-w-2xl w-full bg-white rounded-2xl overflow-hidden shadow-2xl" onclick="event.stopPropagation()">
    <img id="lbImg" src="" alt="" class="w-full max-h-[75vh] object-contain bg-slate-900">
    <div class="px-4 py-3 flex items-center justify-between text-xs">
      <span id="lbTitle" class="font-bold text-[#0F172A]"></span>
      <button type="button" onclick="document.getElementById('galleryLightbox').classList.add('hidden')" class="px-3 py-1 rounded-lg bg-slate-100 font-bold">Close</button>
    </div>
  </div>
</div>
<script>
  function openGalleryLightbox(url, title) {
    document.getElementById('lbImg').src = url;
    document.getElementById('lbTitle').textContent = title;
    document.getElementById('galleryLightbox').classList.remove('hidden');
  }
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
