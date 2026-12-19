<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

$rawTab = strtolower(trim((string) ($_GET['tab'] ?? 'overview')));
$activeTab = in_array($rawTab, ['overview', 'taxonomy', 'questions', 'tests'], true) ? $rawTab : 'overview';

$permMap = [
    'overview' => 'taxonomy.view',
    'taxonomy' => 'taxonomy.view',
    'questions' => 'questions.view',
    'tests' => 'tests.view',
];
$adminUser = require_admin_page($permMap[$activeTab]);

$pageTitle = 'Exam & Content Studio — PYQLAB Admin';
$activeNav = 'exam-studio.php';
require_once __DIR__ . '/includes/admin_header.php';

// Live count badges for the 3 Studio tabs
$taxCount = 0;
$qCount = 0;
$tCount = 0;
try {
    $taxCount = (int) $pdo->query('SELECT COUNT(*) FROM exam_categories WHERE is_active = 1')->fetchColumn();
} catch (Throwable) {}
try {
    $qCount = (int) $pdo->query('SELECT COUNT(*) FROM pyq_questions')->fetchColumn();
} catch (Throwable) {}
try {
    $tCount = (int) $pdo->query('SELECT COUNT(*) FROM year_wise_papers')->fetchColumn();
} catch (Throwable) {}

$studioTabs = [
    'overview' => ['label' => 'Studio Overview', 'count' => $taxCount, 'perm' => 'taxonomy.view'],
    'taxonomy' => ['label' => 'Steps 1 & 2: Exam & Sub-Exam Fee', 'count' => $taxCount, 'perm' => 'taxonomy.view'],
    'tests' => ['label' => 'Step 3: Year-Wise Papers', 'count' => $tCount, 'perm' => 'tests.view'],
    'questions' => ['label' => 'Step 4: Upload Questions', 'count' => $qCount, 'perm' => 'questions.view'],
];
?>

<!-- Sticky Studio Header & Pill Tab Bar -->
<div class="sticky top-0 z-30 -mx-5 sm:-mx-8 px-5 sm:px-8 py-3.5 mb-6 bg-[#F8FAFC]/95 backdrop-blur-md border-b border-slate-200 flex flex-wrap items-center justify-between gap-4">
  <div class="min-w-0 max-w-full">
    <div class="text-[10px] font-extrabold uppercase tracking-wider text-saffron">Unified Workflow</div>
    <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A3D2E] tracking-tight leading-tight">Exam &amp; Content Studio</h1>
  </div>

  <nav class="flex flex-wrap items-center gap-1.5 bg-white p-1.5 rounded-2xl border border-slate-200 shadow-2xs text-xs max-w-full">
    <?php foreach ($studioTabs as $tabKey => $tabInfo):
      if (!hasAdminPerm($sessionUser, $tabInfo['perm'])) {
          continue;
      }
      $isCur = ($activeTab === $tabKey);
    ?>
      <a href="exam-studio.php?tab=<?= $tabKey ?>"
         class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl font-extrabold transition <?= $isCur ? 'bg-[#0A3D2E] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-[#0A3D2E]' ?>">
        <span><?= htmlspecialchars($tabInfo['label'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $isCur ? 'bg-[#F97316] text-white' : 'bg-slate-100 text-slate-600' ?>">
          <?= $tabInfo['count'] ?>
        </span>
      </a>
    <?php endforeach; ?>
  </nav>
</div>

<?php
if ($activeTab === 'questions') {
    require_once __DIR__ . '/includes/studio_questions.php';
} elseif ($activeTab === 'tests') {
    require_once __DIR__ . '/includes/studio_tests.php';
} elseif ($activeTab === 'taxonomy') {
    require_once __DIR__ . '/includes/studio_taxonomy.php';
} else {
    require_once __DIR__ . '/includes/studio_overview.php';
}

require_once __DIR__ . '/includes/admin_footer.php';
