<?php
declare(strict_types=1);

$pageTitle = 'Subject Strength Radar — PYQLAB';
$pageBreadcrumb = 'Subject Strength Radar';
$pageHeading = 'Strength Radar & Weak-Area Diagnostics';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';

// 1. Accuracy & Speed by Exam / Subject Zone
$zoneStmt = $pdo->prepare(
    'SELECT COALESCE(s.name, e.code) AS zone_name,
            COUNT(sa.id) AS attempted,
            SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) AS correct_cnt,
            SUM(CASE WHEN sa.is_correct = 0 THEN 1 ELSE 0 END) AS wrong_cnt,
            COALESCE(AVG(sa.time_spent_seconds), 0) AS avg_sec
     FROM student_answers sa
     JOIN test_attempts ta ON ta.id = sa.attempt_id
     JOIN questions q ON q.id = sa.question_id
     JOIN exams e ON e.id = q.exam_id
     LEFT JOIN subjects s ON s.id = q.subject_id
     WHERE ta.user_id = ? AND ta.status IN ("submitted", "auto_submitted") AND sa.selected_option IS NOT NULL
     GROUP BY zone_name
     ORDER BY attempted DESC'
);
$zoneStmt->execute([$userId]);
$zones = $zoneStmt->fetchAll();

// 2. Accuracy by Difficulty (Easy / Medium / Hard)
$diffStmt = $pdo->prepare(
    'SELECT q.difficulty,
            COUNT(sa.id) AS attempted,
            SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) AS correct_cnt,
            SUM(CASE WHEN sa.is_correct = 0 THEN 1 ELSE 0 END) AS wrong_cnt
     FROM student_answers sa
     JOIN test_attempts ta ON ta.id = sa.attempt_id
     JOIN questions q ON q.id = sa.question_id
     WHERE ta.user_id = ? AND ta.status IN ("submitted", "auto_submitted") AND sa.selected_option IS NOT NULL
     GROUP BY q.difficulty'
);
$diffStmt->execute([$userId]);
$diffRows = $diffStmt->fetchAll();
$diffMap = ['easy' => ['attempted' => 0, 'correct' => 0], 'medium' => ['attempted' => 0, 'correct' => 0], 'hard' => ['attempted' => 0, 'correct' => 0]];
foreach ($diffRows as $dr) {
    $k = strtolower((string) $dr['difficulty']);
    if (isset($diffMap[$k])) {
        $diffMap[$k] = ['attempted' => (int) $dr['attempted'], 'correct' => (int) $dr['correct_cnt']];
    }
}

// 3. Negative Marking Impact Analyzer
$negStmt = $pdo->prepare(
    'SELECT COALESCE(SUM(CASE WHEN sa.marks_awarded > 0 THEN sa.marks_awarded ELSE 0 END), 0) AS positive_marks,
            COALESCE(SUM(CASE WHEN sa.marks_awarded < 0 THEN ABS(sa.marks_awarded) ELSE 0 END), 0) AS negative_lost,
            SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) AS total_correct,
            SUM(CASE WHEN sa.is_correct = 0 THEN 1 ELSE 0 END) AS total_wrong
     FROM student_answers sa
     JOIN test_attempts ta ON ta.id = sa.attempt_id
     WHERE ta.user_id = ? AND ta.status IN ("submitted", "auto_submitted") AND sa.selected_option IS NOT NULL'
);
$negStmt->execute([$userId]);
$negRow = $negStmt->fetch() ?: [];
$posMarks = (float) ($negRow['positive_marks'] ?? 0);
$negLost = (float) ($negRow['negative_lost'] ?? 0);
$netScore = $posMarks - $negLost;
$totCorrect = (int) ($negRow['total_correct'] ?? 0);
$totWrong = (int) ($negRow['total_wrong'] ?? 0);
$overallAcc = ($totCorrect + $totWrong) > 0 ? round(($totCorrect / ($totCorrect + $totWrong)) * 100, 1) : 0.0;

$strongZones = [];
$moderateZones = [];
$weakZones = [];
foreach ($zones as $z) {
    $att = (int) $z['attempted'];
    $acc = $att > 0 ? round(((int) $z['correct_cnt'] / $att) * 100, 1) : 0.0;
    $z['acc'] = $acc;
    if ($acc >= 70) {
        $strongZones[] = $z;
    } elseif ($acc >= 45) {
        $moderateZones[] = $z;
    } else {
        $weakZones[] = $z;
    }
}
?>

<!-- Top Diagnostic Banner -->
<section class="bg-gradient-to-r from-[#0F3D2E] to-[#14533D] text-white rounded-3xl p-6 shadow-md flex flex-wrap items-center justify-between gap-4">
  <div class="space-y-1">
    <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-300">Performance Diagnostics</span>
    <h2 class="text-xl sm:text-2xl font-extrabold">Subject Strength Radar &amp; Negative Marking Impact</h2>
    <p class="text-xs text-emerald-100/85">Identify high-yield zones, eliminate negative marking leaks, and target weak areas.</p>
  </div>
  <a href="student.php" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold shadow transition">
    Practice Weak Area PYQs &rarr;
  </a>
</section>

<!-- 2-Column Radar + Negative Marking Impact Analyzer -->
<section class="grid lg:grid-cols-12 gap-6 items-start">
  <!-- Left: Interactive Radar Chart -->
  <div class="lg:col-span-6 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
    <div class="flex items-center justify-between mb-1">
      <h3 class="font-extrabold text-[#0F3D2E] text-base">Accuracy % Radar</h3>
      <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-[#14533D] text-[10px] font-bold uppercase">Live Data</span>
    </div>
    <p class="text-xs text-slate-500 mb-4">Exam/Subject accuracy paired with Easy, Medium &amp; Hard difficulty performance</p>
    <div class="relative h-72 flex items-center justify-center">
      <canvas id="diagRadarChart"></canvas>
      <?php if (empty($zones)): ?>
        <div class="absolute inset-0 bg-white/90 rounded-xl flex flex-col items-center justify-center p-6 text-center space-y-2">
          <div class="text-sm font-extrabold text-[#0F3D2E]">No Completed Tests Yet</div>
          <p class="text-xs text-slate-500 max-w-xs">Submit your first timed PYQ paper to populate your Strength Radar and Negative Marking diagnostics.</p>
          <a href="student.php" class="px-4 py-2 rounded-xl bg-[#F97316] text-white text-xs font-bold">Start 1st Free Test &rarr;</a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Right: Negative Marking Impact Analyzer & Difficulty Breakdown -->
  <div class="lg:col-span-6 space-y-5">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="font-extrabold text-[#0F3D2E] text-base">Negative Marking Impact Analyzer</h3>
        <span class="text-xs font-bold text-slate-500">Overall Acc: <?= $overallAcc ?>%</span>
      </div>
      <div class="grid grid-cols-3 gap-3 text-center">
        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200">
          <div class="text-[10px] font-bold uppercase text-emerald-700">Marks Gained</div>
          <div class="text-xl font-black text-emerald-800 mt-1">+<?= number_format($posMarks, 2) ?></div>
          <div class="text-[11px] text-emerald-700"><?= $totCorrect ?> correct</div>
        </div>
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200">
          <div class="text-[10px] font-bold uppercase text-rose-700">Lost to Negative</div>
          <div class="text-xl font-black text-rose-700 mt-1">-<?= number_format($negLost, 2) ?></div>
          <div class="text-[11px] text-rose-700"><?= $totWrong ?> wrong</div>
        </div>
        <div class="p-3.5 rounded-xl bg-[#F4F8F6] border border-slate-200">
          <div class="text-[10px] font-bold uppercase text-slate-500">Net Score</div>
          <div class="text-xl font-black text-[#0F3D2E] mt-1"><?= number_format($netScore, 2) ?></div>
          <div class="text-[11px] text-slate-500">Cumulative</div>
        </div>
      </div>
      <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
        <strong>Strategy Recommendation:</strong>
        <?php if ($totWrong > $totCorrect && ($totCorrect + $totWrong) > 0): ?>
          You lost <strong><?= number_format($negLost, 2) ?> marks</strong> to guesswork. Skip 50-50 blind guesses and aim for &ge; 65% accuracy per paper.
        <?php elseif (($totCorrect + $totWrong) > 0): ?>
          Solid attempt discipline! Eliminating just half of your wrong attempts would recover <strong>+<?= number_format($negLost / 2, 2) ?> marks</strong>.
        <?php else: ?>
          Complete a timed PYQ test to unlock personalized negative-marking strategy tips.
        <?php endif; ?>
      </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-3">
      <h3 class="font-extrabold text-[#0F3D2E] text-base">Difficulty-Level Accuracy</h3>
      <div class="grid grid-cols-3 gap-3 text-xs">
        <?php foreach (['easy' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'medium' => 'bg-amber-50 border-amber-200 text-amber-800', 'hard' => 'bg-rose-50 border-rose-200 text-rose-800'] as $dk => $cls):
          $d = $diffMap[$dk];
          $dAcc = $d['attempted'] > 0 ? round(($d['correct'] / $d['attempted']) * 100) : 0;
        ?>
          <div class="p-3.5 rounded-xl border <?= $cls ?>">
            <div class="font-extrabold uppercase text-[10px]"><?= $dk ?></div>
            <div class="text-xl font-black mt-1"><?= $dAcc ?>%</div>
            <div class="text-[11px] opacity-80"><?= $d['correct'] ?>/<?= $d['attempted'] ?> correct</div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- 3-Tier Strength vs. Weak-Area Breakdown -->
<section class="grid md:grid-cols-3 gap-5">
  <!-- Strong Zones -->
  <div class="bg-white rounded-2xl border border-emerald-200 p-5 shadow-xs space-y-3">
    <div class="flex items-center justify-between">
      <h3 class="font-extrabold text-emerald-800 text-sm">Strong Zones (&ge; 70%)</h3>
      <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold"><?= count($strongZones) ?></span>
    </div>
    <?php if (empty($strongZones)): ?>
      <p class="text-xs text-slate-400">No topics &ge; 70% accuracy yet.</p>
    <?php else: foreach ($strongZones as $z): ?>
      <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 flex items-center justify-between text-xs">
        <div>
          <div class="font-bold text-emerald-950"><?= htmlspecialchars((string) $z['zone_name'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="text-[11px] text-emerald-700"><?= (int) $z['correct_cnt'] ?>/<?= (int) $z['attempted'] ?> • <?= round((float) $z['avg_sec'], 1) ?>s/Q</div>
        </div>
        <span class="font-black text-emerald-700"><?= $z['acc'] ?>%</span>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <!-- Moderate Zones -->
  <div class="bg-white rounded-2xl border border-amber-200 p-5 shadow-xs space-y-3">
    <div class="flex items-center justify-between">
      <h3 class="font-extrabold text-amber-800 text-sm">Moderate Zones (45%–69%)</h3>
      <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold"><?= count($moderateZones) ?></span>
    </div>
    <?php if (empty($moderateZones)): ?>
      <p class="text-xs text-slate-400">No moderate zones recorded yet.</p>
    <?php else: foreach ($moderateZones as $z): ?>
      <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200 flex items-center justify-between text-xs">
        <div>
          <div class="font-bold text-amber-950"><?= htmlspecialchars((string) $z['zone_name'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="text-[11px] text-amber-700">Revise wrong PYQs to cross 70%</div>
        </div>
        <span class="font-black text-amber-700"><?= $z['acc'] ?>%</span>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <!-- Critical Weak Zones -->
  <div class="bg-white rounded-2xl border border-rose-200 p-5 shadow-xs space-y-3">
    <div class="flex items-center justify-between">
      <h3 class="font-extrabold text-rose-800 text-sm">Critical Weak Zones (&lt; 45%)</h3>
      <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[11px] font-bold"><?= count($weakZones) ?></span>
    </div>
    <?php if (empty($weakZones)): ?>
      <p class="text-xs text-slate-400">No critical weak zones detected.</p>
    <?php else: foreach ($weakZones as $z): ?>
      <div class="p-3 rounded-xl bg-rose-50/70 border border-rose-200 space-y-2 text-xs">
        <div class="flex items-center justify-between">
          <div class="font-bold text-rose-950"><?= htmlspecialchars((string) $z['zone_name'], ENT_QUOTES, 'UTF-8') ?></div>
          <span class="font-black text-rose-700"><?= $z['acc'] ?>%</span>
        </div>
        <a href="student.php" class="inline-block text-[11px] font-bold text-[#F97316] hover:underline">Practice Weak Area PYQs &rarr;</a>
      </div>
    <?php endforeach; endif; ?>
  </div>
</section>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  const zoneLabels = <?= json_encode(
      !empty($zones) ? array_column($zones, 'zone_name') : ['UPSC', 'UPPSC', 'BPSC', 'UGC NET', 'General'],
      JSON_UNESCAPED_UNICODE
  ) ?>;
  const zoneValues = <?= json_encode(
      !empty($zones)
          ? array_map(static fn ($z) => (int) $z['attempted'] > 0 ? round(((int) $z['correct_cnt'] / (int) $z['attempted']) * 100, 1) : 0, $zones)
          : [0, 0, 0, 0, 0]
  ) ?>;

  new Chart(document.getElementById('diagRadarChart'), {
    type: 'radar',
    data: {
      labels: zoneLabels,
      datasets: [{
        label: 'Accuracy %',
        data: zoneValues,
        backgroundColor: 'rgba(249, 115, 22, 0.2)',
        borderColor: '#F97316',
        pointBackgroundColor: '#0F3D2E',
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: { r: { min: 0, max: 100 } },
      plugins: { legend: { display: false } }
    }
  });
</script>
