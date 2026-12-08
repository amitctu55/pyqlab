<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CBT Exam Simulator — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="assets/css/theme.css">
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', parchment: '#F0FDF4', saffron: '#F97316' } } } }
  </script>
</head>
<body class="bg-lab-grid text-navy font-sans antialiased select-none">
<div class="page-watermark" aria-hidden="true"><img src="assets/images/pyqlab-logo.png" alt=""></div>

<!-- Top CBT Header -->
<header class="bg-navy text-white h-14 px-4 sm:px-6 flex items-center justify-between shadow sticky top-0 z-30">
  <div class="flex items-center gap-3 min-w-0">
    <span class="px-2 py-0.5 rounded bg-saffron text-white text-xs font-bold shrink-0" id="cbtExamBadge">EXAM</span>
    <h1 class="font-semibold text-sm sm:text-base truncate" id="cbtTestTitle">Loading Test...</h1>
  </div>

  <div class="flex items-center gap-3 shrink-0">
    <!-- Bilingual Switcher -->
    <div class="flex items-center bg-slate-800 rounded-lg p-0.5 border border-slate-700 text-xs">
      <button onclick="setLang('en')" id="btnLangEn" class="px-2.5 py-1 rounded-md font-semibold bg-saffron text-white">EN</button>
      <button onclick="setLang('hi')" id="btnLangHi" class="px-2.5 py-1 rounded-md font-semibold text-slate-300">हिंदी</button>
    </div>

    <!-- Live Countdown Timer + Pause Test Button -->
    <div class="flex items-center gap-2">
      <div class="bg-slate-900 border border-slate-700 px-3 py-1 rounded-lg font-mono text-sm font-bold text-amber-400" id="cbtTimer">
        00:00
      </div>
      <button type="button" id="pauseBtn" onclick="pauseTest()" class="hidden px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-extrabold transition">
        Pause Test
      </button>
    </div>
  </div>
</header>

<!-- Main CBT Split Layout -->
<div class="max-w-7xl mx-auto p-4 grid lg:grid-cols-12 gap-5 min-h-[calc(100vh-3.5rem)]">
  <!-- Left: Question Display Area -->
  <div id="questionPanel" class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between p-5 sm:p-7 transition-all">
    <div>
      <!-- Question Meta Bar -->
      <div class="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-slate-200 text-xs">
        <div class="flex items-center gap-2">
          <span class="font-bold text-navy text-sm" id="qNumberLabel">Question 1</span>
          <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold" id="qMetaTag">History • 2022</span>
          <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold uppercase" id="qTypeTag">MCQ</span>
        </div>
        <div class="flex items-center gap-3">
          <span class="text-emerald-700 font-semibold" id="qMarksLabel">+2.0 / -0.66</span>
          <button onclick="openReportModal()" class="text-red-600 hover:underline font-semibold flex items-center gap-1">
            Report Question
          </button>
        </div>
      </div>

      <!-- Question Body -->
      <div class="py-5">
        <div id="qText" class="text-base sm:text-[17px] leading-relaxed text-slate-900 font-medium whitespace-pre-line mb-6"></div>
        <div id="qOptions" class="space-y-3"></div>
      </div>
    </div>

    <!-- Bottom Action Bar -->
    <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-2">
        <button onclick="clearResponse()" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-xs sm:text-sm font-semibold hover:bg-slate-50">
          Clear Response
        </button>
        <button onclick="markForReviewAndNext()" class="px-4 py-2 rounded-lg bg-purple-600 hover:bg-purple-700 text-white text-xs sm:text-sm font-semibold">
          Mark for Review &amp; Next
        </button>
      </div>
      <div class="flex gap-2">
        <button onclick="prevQuestion()" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-xs sm:text-sm font-semibold hover:bg-slate-50">
          &larr; Prev
        </button>
        <button onclick="saveAndNext()" class="px-5 py-2 rounded-lg bg-navy hover:bg-slate-800 text-white text-xs sm:text-sm font-semibold">
          Save &amp; Next &rarr;
        </button>
      </div>
    </div>
  </div>

  <!-- Right: Color-Coded Question Palette OR Sequential Progress Summary -->
  <aside class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col justify-between">
    <div id="paletteFullBox">
      <h3 class="font-bold text-navy text-sm mb-3">Question Palette</h3>

      <!-- Legend -->
      <div class="grid grid-cols-2 gap-2 text-[11px] text-slate-600 mb-4 pb-4 border-b border-slate-200">
        <div class="flex items-center gap-1.5"><span class="w-4 h-4 rounded bg-slate-200 border border-slate-300 inline-block"></span> Not Visited</div>
        <div class="flex items-center gap-1.5"><span class="w-4 h-4 rounded bg-red-500 inline-block"></span> Not Answered</div>
        <div class="flex items-center gap-1.5"><span class="w-4 h-4 rounded bg-emerald-500 inline-block"></span> Answered</div>
        <div class="flex items-center gap-1.5"><span class="w-4 h-4 rounded bg-purple-600 inline-block"></span> Marked Review</div>
        <div class="col-span-2 flex items-center gap-1.5">
          <span class="w-4 h-4 rounded bg-purple-600 relative inline-block"><span class="w-2 h-2 bg-emerald-400 rounded-full absolute -top-0.5 -right-0.5"></span></span>
          Answered &amp; Marked for Review
        </div>
      </div>

      <!-- Palette Buttons -->
      <div id="paletteGrid" class="grid grid-cols-5 sm:grid-cols-6 gap-2"></div>
    </div>

    <div id="sequentialSummaryBox" class="hidden space-y-4">
      <div>
        <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold uppercase">Sequential Mode</span>
        <h3 class="font-bold text-navy text-sm mt-2">Progress Summary</h3>
        <p class="text-xs text-slate-500 mt-0.5">Question Palette jumping is disabled by the admin for this test.</p>
      </div>
      <div class="grid grid-cols-2 gap-3 text-xs">
        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
          <div class="text-slate-500 font-semibold">Current</div>
          <div id="seqCurrentLabel" class="text-lg font-black text-navy mt-0.5">1 / 0</div>
        </div>
        <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
          <div class="text-emerald-700 font-semibold">Answered</div>
          <div id="seqAnsweredLabel" class="text-lg font-black text-emerald-800 mt-0.5">0</div>
        </div>
      </div>
    </div>

    <div class="pt-5 border-t border-slate-200 mt-6">
      <button onclick="submitTest(false)" class="w-full py-3 rounded-xl bg-saffron hover:bg-amber-600 text-white font-bold text-sm shadow transition">
        Submit Test &amp; View AIR
      </button>
    </div>
  </aside>
</div>

<!-- Test Paused Overlay -->
<div id="pauseOverlay" class="hidden fixed inset-0 z-40 bg-slate-900/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl max-w-md w-full p-7 text-center shadow-2xl border border-slate-200 space-y-4">
    <div class="w-14 h-14 rounded-2xl bg-amber-100 text-amber-700 font-black text-2xl flex items-center justify-center mx-auto">⏸</div>
    <div>
      <h2 class="text-xl font-extrabold text-navy">Test Paused</h2>
      <p class="text-xs text-slate-500 mt-1">Questions are hidden while your timer is frozen in the database.</p>
    </div>
    <div class="grid grid-cols-2 gap-3 text-xs bg-slate-50 p-3.5 rounded-2xl border border-slate-200">
      <div>
        <div class="text-slate-500 font-semibold">Remaining Time</div>
        <div id="pauseRemainingLabel" class="text-lg font-black text-navy font-mono mt-0.5">00:00</div>
      </div>
      <div>
        <div class="text-slate-500 font-semibold">Pauses Used</div>
        <div id="pauseCountLabel" class="text-lg font-black text-saffron mt-0.5">0</div>
      </div>
    </div>
    <button type="button" id="resumeBtn" onclick="resumeTest()" class="w-full py-3 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow transition">
      Resume Test &rarr;
    </button>
  </div>
</div>

<!-- Report Question Modal -->
<div id="reportModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6">
    <div class="flex justify-between items-center mb-3">
      <h3 class="font-bold text-navy">Report Question Issue</h3>
      <button onclick="document.getElementById('reportModal').classList.add('hidden')" class="text-slate-400 text-xl">&times;</button>
    </div>
    <form id="reportForm" class="space-y-3 text-sm">
      <select id="repReason" class="w-full border rounded-lg p-2">
        <option value="wrong_answer_key">Wrong Answer Key</option>
        <option value="translation_error">Hindi Translation Error</option>
        <option value="typo_formatting">Typo / Formatting Issue</option>
        <option value="out_of_syllabus">Out of Syllabus</option>
      </select>
      <textarea id="repDetails" rows="3" class="w-full border rounded-lg p-2.5" placeholder="Describe the issue for our SME team..."></textarea>
      <button type="submit" class="w-full py-2.5 rounded-lg bg-red-600 text-white font-semibold">Submit Report</button>
    </form>
  </div>
</div>

<script src="assets/js/api.js"></script>
<script>
  if (!Auth.getToken()) window.location.href = 'login.php';
  const params = new URLSearchParams(window.location.search);
  const paperId = Number(params.get('paper_id') || 0);
  let testId = paperId > 0 ? Number(params.get('test_id') || 0) : Number(params.get('test_id') || 1);

  let testMeta = null;
  let attemptId = null;
  let questions = [];
  let currentIdx = 0;
  let lang = 'en';
  let secondsRemaining = 900;
  let timerInterval = null;
  let heartbeatInterval = null;
  let isPaused = false;
  let pauseCount = 0;
  let questionStartTs = Date.now();

  function renderEmptyState(message = 'No questions available for this test') {
    document.getElementById('qNumberLabel').textContent = '0 Questions';
    document.getElementById('qMetaTag').textContent = testMeta?.exam_code || 'PYQLAB';
    document.getElementById('qTypeTag').textContent = 'EMPTY';
    document.getElementById('qMarksLabel').textContent = '--';
    document.getElementById('qText').innerHTML = `
      <div class="p-8 rounded-2xl bg-slate-50 border border-slate-200 text-center space-y-3">
        <div class="text-lg font-extrabold text-navy">${escapeHtml(message)}</div>
        <p class="text-sm text-slate-600">This test or paper does not have any published questions attached yet.</p>
        <div class="pt-2 flex justify-center gap-3">
          <a href="student.php" class="px-4 py-2 rounded-lg bg-navy text-white text-xs font-bold hover:bg-slate-800">Back to Dashboard</a>
          <a href="index.php#courses" class="px-4 py-2 rounded-lg border border-slate-300 text-navy text-xs font-bold hover:bg-slate-100">Browse Courses</a>
        </div>
      </div>
    `;
    document.getElementById('qOptions').innerHTML = '';
    document.getElementById('paletteGrid').innerHTML = '';
  }

  async function initCbt() {
    try {
      const res = await apiFetch('cbt/start', {
        method: 'POST',
        body: { test_id: testId, paper_id: paperId }
      });
      testMeta = res.test || {};
      if (testMeta.id) testId = Number(testMeta.id);
      attemptId = res.attempt?.id || null;
      lang = res.attempt?.language || 'en';
      secondsRemaining = Number(res.attempt?.time_remaining_seconds || (Number(testMeta.duration_minutes || 60) * 60));
      questions = Array.isArray(res.questions) ? res.questions : [];

      document.getElementById('cbtExamBadge').textContent = testMeta.exam_code || 'PYQ';
      document.getElementById('cbtTestTitle').textContent = testMeta.title || 'Mock Test';

      // Configure Question Palette visibility
      const paletteDisabled = Number(testMeta.disable_question_palette || 0) === 1;
      document.getElementById('paletteFullBox').classList.toggle('hidden', paletteDisabled);
      document.getElementById('sequentialSummaryBox').classList.toggle('hidden', !paletteDisabled);

      // Configure Pause button visibility
      const allowPause = Number(testMeta.allow_test_pause ?? 1) === 1;
      document.getElementById('pauseBtn').classList.toggle('hidden', !allowPause);
      pauseCount = Number(res.attempt?.pause_count || 0);

      setLang(lang, false);

      if (!questions || questions.length === 0) {
        renderEmptyState('No questions available for this test');
        return;
      }

      if (secondsRemaining <= 0) {
        await submitTest(true);
        return;
      }

      if (questions[0]?.palette_state === 'not_visited') {
        questions[0].palette_state = 'not_answered';
      }
      renderQuestion();

      if (res.attempt?.timer_status === 'paused') {
        showPauseOverlay(true);
      } else {
        startTimer();
      }
    } catch (err) {
      renderEmptyState(err.message || 'No questions available for this test');
      showToast(err.message, 'error');
    }
  }

  async function timerAction(action) {
    if (!attemptId) return null;
    const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const res = await fetch(`api/attempt_timer.php?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      headers,
      body: JSON.stringify({ attempt_id: attemptId })
    });
    const raw = await res.text();
    const data = JSON.parse(raw);
    if (!res.ok || !data.success) throw new Error(data.error || 'Timer sync failed');
    secondsRemaining = Number(data.remaining_seconds ?? secondsRemaining);
    pauseCount = Number(data.pause_count ?? pauseCount);
    updateTimerDisplay();
    if (data.auto_submit) {
      clearTimers();
      submitTest(true);
    }
    return data;
  }

  function clearTimers() {
    if (timerInterval) { clearInterval(timerInterval); timerInterval = null; }
    if (heartbeatInterval) { clearInterval(heartbeatInterval); heartbeatInterval = null; }
  }

  function startTimer() {
    clearTimers();
    isPaused = false;
    updateTimerDisplay();
    timerInterval = setInterval(() => {
      if (isPaused) return;
      secondsRemaining--;
      updateTimerDisplay();
      if (secondsRemaining <= 0) {
        clearTimers();
        submitTest(true);
      }
    }, 1000);
    heartbeatInterval = setInterval(() => {
      if (!isPaused && attemptId) timerAction('sync').catch(() => {});
    }, 20000);
  }

  function showPauseOverlay(paused) {
    isPaused = paused;
    document.getElementById('questionPanel').classList.toggle('blur-md', paused);
    document.getElementById('questionPanel').classList.toggle('pointer-events-none', paused);
    document.getElementById('pauseOverlay').classList.toggle('hidden', !paused);
    if (paused) {
      clearTimers();
      document.getElementById('pauseRemainingLabel').textContent = document.getElementById('cbtTimer').textContent;
      const maxP = Number(testMeta?.max_pauses || 0);
      document.getElementById('pauseCountLabel').textContent = maxP > 0 ? `${pauseCount} / ${maxP}` : String(pauseCount);
    }
  }

  async function pauseTest() {
    try {
      await timerAction('pause');
      showPauseOverlay(true);
    } catch (err) {
      showToast(err.message || 'Cannot pause test', 'error');
    }
  }

  async function resumeTest() {
    const btn = document.getElementById('resumeBtn');
    btn.disabled = true;
    try {
      await timerAction('resume');
      showPauseOverlay(false);
      startTimer();
    } catch (err) {
      showToast(err.message || 'Cannot resume test', 'error');
    } finally {
      btn.disabled = false;
    }
  }

  window.addEventListener('beforeunload', () => {
    if (!isPaused && attemptId && navigator.sendBeacon) {
      navigator.sendBeacon('api/attempt_timer.php?action=sync', new Blob([JSON.stringify({ attempt_id: attemptId })], { type: 'application/json' }));
    }
  });

  function updateTimerDisplay() {
    const mins = Math.floor(Math.max(0, secondsRemaining) / 60);
    const secs = Math.max(0, secondsRemaining) % 60;
    document.getElementById('cbtTimer').textContent =
      `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
  }

  function setLang(newLang, sync = true) {
    lang = newLang;
    document.getElementById('btnLangEn').className = lang === 'en' ? 'px-2.5 py-1 rounded-md font-semibold bg-saffron text-white' : 'px-2.5 py-1 rounded-md font-semibold text-slate-300';
    document.getElementById('btnLangHi').className = lang === 'hi' ? 'px-2.5 py-1 rounded-md font-semibold bg-saffron text-white' : 'px-2.5 py-1 rounded-md font-semibold text-slate-300';
    if (questions.length) renderQuestion();
    if (sync && questions.length) autoSaveCurrent();
  }

  function renderQuestion() {
    if (!Array.isArray(questions) || questions.length === 0 || !questions[currentIdx]) {
      renderEmptyState('No questions available for this test');
      return;
    }
    const q = questions[currentIdx];
    questionStartTs = Date.now();
    document.getElementById('qNumberLabel').textContent = `Question ${currentIdx + 1} of ${questions.length}`;
    const subjectLabel = q?.subject_name || 'General';
    const examLabel = q?.exam_code || testMeta?.exam_code || '';
    const yearLabel = q?.exam_year || testMeta?.exam_year || '';
    document.getElementById('qMetaTag').textContent = `${subjectLabel} • ${examLabel} ${yearLabel}`.trim();
    document.getElementById('qTypeTag').textContent = (q?.question_type || 'mcq').replace('_', ' ');

    const neg = Number(testMeta?.negative_marking_ratio) > 0 ? (Number(q?.marks || 2) * Number(testMeta.negative_marking_ratio)).toFixed(2) : '0.00';
    document.getElementById('qMarksLabel').textContent = `+${q?.marks ?? 2} / -${neg}`;

    const qText = (lang === 'hi' && q?.question_hi) ? q.question_hi : (q?.question_en || '');
    document.getElementById('qText').textContent = qText;

    const opts = ((lang === 'hi' && q?.options_hi) ? q.options_hi : q?.options_en) || {};
    document.getElementById('qOptions').innerHTML = ['A', 'B', 'C', 'D'].map(key => {
      const checked = q.selected_option === key;
      return `
        <label onclick="selectOption('${key}')"
          class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition ${checked
            ? 'border-saffron bg-amber-50/70 ring-1 ring-saffron'
            : 'border-slate-200 hover:border-slate-400 bg-white'}">
          <span class="w-6 h-6 rounded-full border flex items-center justify-center text-xs font-bold shrink-0 ${checked
            ? 'bg-saffron text-white border-saffron'
            : 'border-slate-300 text-slate-600'}">${key}</span>
          <span class="text-sm sm:text-base text-slate-800">${escapeHtml(opts[key] || '')}</span>
        </label>
      `;
    }).join('');

    renderPalette();
    if (Number(testMeta?.disable_question_palette || 0) === 1) {
      document.getElementById('seqCurrentLabel').textContent = `${currentIdx + 1} / ${questions.length}`;
      const ansCount = questions.filter(x => x.selected_option).length;
      document.getElementById('seqAnsweredLabel').textContent = String(ansCount);
    }
  }

  function renderPalette() {
    document.getElementById('paletteGrid').innerHTML = questions.map((q, idx) => {
      let cls = 'bg-slate-200 text-slate-700 border-slate-300';
      if (q.palette_state === 'not_answered') cls = 'bg-red-500 text-white border-red-600';
      if (q.palette_state === 'answered') cls = 'bg-emerald-500 text-white border-emerald-600';
      if (q.palette_state === 'marked_review') cls = 'bg-purple-600 text-white border-purple-700';
      if (q.palette_state === 'answered_marked') cls = 'bg-purple-600 text-white border-purple-700';
      const activeRing = idx === currentIdx ? 'ring-2 ring-offset-2 ring-navy' : '';
      const badge = q.palette_state === 'answered_marked'
        ? '<span class="w-2.5 h-2.5 bg-emerald-400 border border-white rounded-full absolute -top-1 -right-1"></span>' : '';

      return `
        <button onclick="jumpTo(${idx})" class="relative h-9 rounded-lg border font-bold text-xs ${cls} ${activeRing}">
          ${idx + 1}
          ${badge}
        </button>
      `;
    }).join('');
  }

  function recordTimeSpent() {
    const elapsed = Math.round((Date.now() - questionStartTs) / 1000);
    questions[currentIdx].time_spent_seconds = (questions[currentIdx].time_spent_seconds || 0) + elapsed;
    questionStartTs = Date.now();
  }

  function selectOption(opt) {
    const q = questions[currentIdx];
    q.selected_option = opt;
    q.palette_state = (q.palette_state === 'marked_review' || q.palette_state === 'answered_marked')
      ? 'answered_marked' : 'answered';
    renderQuestion();
    autoSaveCurrent();
  }

  function clearResponse() {
    const q = questions[currentIdx];
    q.selected_option = null;
    q.palette_state = 'not_answered';
    renderQuestion();
    autoSaveCurrent();
  }

  function markForReviewAndNext() {
    const q = questions[currentIdx];
    q.palette_state = q.selected_option ? 'answered_marked' : 'marked_review';
    autoSaveCurrent();
    if (currentIdx < questions.length - 1) jumpTo(currentIdx + 1);
    else renderPalette();
  }

  function saveAndNext() {
    const q = questions[currentIdx];
    if (!q.selected_option && q.palette_state === 'not_visited') q.palette_state = 'not_answered';
    autoSaveCurrent();
    if (currentIdx < questions.length - 1) jumpTo(currentIdx + 1);
    else renderPalette();
  }

  function prevQuestion() {
    if (currentIdx > 0) jumpTo(currentIdx - 1);
  }

  function jumpTo(idx) {
    recordTimeSpent();
    currentIdx = idx;
    if (questions[currentIdx].palette_state === 'not_visited') {
      questions[currentIdx].palette_state = 'not_answered';
    }
    renderQuestion();
  }

  function autoSaveCurrent() {
    recordTimeSpent();
    const q = questions[currentIdx];
    localStorage.setItem(`cbt_backup_${attemptId}`, JSON.stringify(questions.map(x => ({
      id: x.id, selected_option: x.selected_option, palette_state: x.palette_state, time_spent_seconds: x.time_spent_seconds
    }))));

    apiFetch('cbt/save-answer', {
      method: 'POST',
      body: {
        attempt_id: attemptId,
        question_id: q.id,
        selected_option: q.selected_option,
        palette_state: q.palette_state,
        time_spent_seconds: q.time_spent_seconds,
        time_remaining_seconds: secondsRemaining,
        language: lang,
      }
    }).catch(() => {});
  }

  async function submitTest(autoSubmitted) {
    if (!autoSubmitted && !confirm('Are you sure you want to submit this test?')) return;
    clearInterval(timerInterval);
    recordTimeSpent();

    const answersMap = {};
    questions.forEach(q => {
      answersMap[q.id] = {
        selected_option: q.selected_option,
        palette_state: q.palette_state,
        time_spent_seconds: q.time_spent_seconds,
      };
    });

    try {
      const res = await apiFetch('cbt/submit', {
        method: 'POST',
        body: { attempt_id: attemptId, auto_submitted: autoSubmitted, answers: answersMap }
      });
      localStorage.removeItem(`cbt_backup_${attemptId}`);
      window.location.href = `results.php?attempt_id=${res.attempt_id}`;
    } catch (err) {
      showToast(err.message, 'error');
    }
  }

  function openReportModal() {
    document.getElementById('reportModal').classList.remove('hidden');
  }

  document.getElementById('reportForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      await apiFetch('student/report-question', {
        method: 'POST',
        body: {
          question_id: questions[currentIdx].id,
          attempt_id: attemptId,
          reason: document.getElementById('repReason').value,
          details: document.getElementById('repDetails').value,
        }
      });
      document.getElementById('reportModal').classList.add('hidden');
      document.getElementById('repDetails').value = '';
      showToast('Question flagged for Moderator review. Thank you!');
    } catch (err) { showToast(err.message, 'error'); }
  });

  initCbt();
</script>
</body>
</html>
