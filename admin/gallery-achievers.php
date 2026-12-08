<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Gallery & Achievers — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  let showcaseSubTab = 'achievers';
  async function loadShowcasePage() {
    const res = await adminFetch('showcase');
    document.getElementById('pageRoot').innerHTML = `
      <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <h1 class="text-2xl font-extrabold text-navy">Gallery, Achievements &amp; Our Achievers</h1>
        <div class="flex gap-2 text-xs">
          <button onclick="showcaseSubTab='achievers'; loadShowcasePage()" class="px-3.5 py-2 rounded-lg font-bold ${showcaseSubTab==='achievers'?'bg-saffron text-white':'bg-white border'}">Our Achievers (${res.achievers.length})</button>
          <button onclick="showcaseSubTab='achievements'; loadShowcasePage()" class="px-3.5 py-2 rounded-lg font-bold ${showcaseSubTab==='achievements'?'bg-saffron text-white':'bg-white border'}">Achievements (${res.achievements.length})</button>
          <button onclick="showcaseSubTab='gallery'; loadShowcasePage()" class="px-3.5 py-2 rounded-lg font-bold ${showcaseSubTab==='gallery'?'bg-saffron text-white':'bg-white border'}">Photo Gallery (${res.gallery.length})</button>
        </div>
      </div>
      <div id="showcaseBody"></div>
    `;

    if (showcaseSubTab === 'achievers') {
      showcaseBody.innerHTML = `
        <div class="grid lg:grid-cols-12 gap-6">
          <form id="achForm" class="lg:col-span-4 bg-white p-5 rounded-2xl border space-y-3 text-sm">
            <h3 class="font-bold text-navy">Add Topper / Achiever</h3>
            <input id="acName" required class="w-full border rounded-lg p-2" placeholder="Student Full Name">
            <input id="acExam" required class="w-full border rounded-lg p-2" placeholder="Exam & Year (e.g. UPSC CSE 2024)">
            <input id="acRank" required class="w-full border rounded-lg p-2" placeholder="Rank / Percentile (e.g. AIR 42)">
            <input id="acOpt" class="w-full border rounded-lg p-2" placeholder="Optional Subject">
            <textarea id="acQuote" rows="2" class="w-full border rounded-lg p-2" placeholder="Topper Quote"></textarea>
            <div class="text-xs"><label class="font-bold">Photo Upload:</label><input type="file" id="acPhotoFile" accept="image/*" class="block mt-1"></div>
            <input type="hidden" id="acPhotoUrl" value="assets/images/favicon.png">
            <button class="w-full py-2.5 rounded-lg bg-saffron text-white font-bold">Save Achiever</button>
          </form>
          <div class="lg:col-span-8 grid sm:grid-cols-2 gap-4">
            ${res.achievers.map(a => `
              <div class="bg-white p-4 rounded-2xl border flex flex-col justify-between">
                <div>
                  <div class="flex items-center gap-3 mb-2">
                    <img src="${escapeHtml(resolveAssetUrl(a.photo_url || 'assets/images/favicon.png'))}" class="w-12 h-12 rounded-full object-cover border">
                    <div><div class="font-bold text-navy">${escapeHtml(a.full_name)}</div><div class="text-xs text-saffron font-bold">${escapeHtml(a.rank_badge)} • ${escapeHtml(a.exam_year)}</div></div>
                  </div>
                  <p class="text-xs text-slate-600">"${escapeHtml(a.quote_en || '')}"</p>
                </div>
                <button onclick="delShowcase('achievers', ${a.id})" class="mt-3 text-xs text-red-600 font-bold self-end">Delete</button>
              </div>
            `).join('')}
          </div>
        </div>
      `;
      acPhotoFile.addEventListener('change', async () => { acPhotoUrl.value = await uploadImgFile(acPhotoFile.files[0]); showToast('Photo uploaded!'); });
      achForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        await adminFetch('achievers/save', { method: 'POST', body: { full_name: acName.value, exam_year: acExam.value, rank_badge: acRank.value, optional_subject: acOpt.value, quote_en: acQuote.value, photo_url: acPhotoUrl.value } });
        showToast('Achiever saved!'); loadShowcasePage();
      });
    } else if (showcaseSubTab === 'achievements') {
      showcaseBody.innerHTML = `
        <div class="grid lg:grid-cols-12 gap-6">
          <form id="msForm" class="lg:col-span-4 bg-white p-5 rounded-2xl border space-y-3 text-sm">
            <h3 class="font-bold text-navy">Add Milestone</h3>
            <input id="msStat" required class="w-full border rounded-lg p-2" placeholder="Stat (e.g. 500+)">
            <input id="msTitle" required class="w-full border rounded-lg p-2" placeholder="Title (EN)">
            <textarea id="msDesc" rows="2" class="w-full border rounded-lg p-2" placeholder="Description"></textarea>
            <button class="w-full py-2.5 rounded-lg bg-saffron text-white font-bold">Save Milestone</button>
          </form>
          <div class="lg:col-span-8 grid sm:grid-cols-2 gap-4">
            ${res.achievements.map(m => `
              <div class="bg-white p-4 rounded-2xl border flex justify-between items-start">
                <div><div class="text-2xl font-black text-navy">${escapeHtml(m.stat_number)}</div><div class="font-bold text-sm">${escapeHtml(m.title_en)}</div><div class="text-xs text-slate-500">${escapeHtml(m.description || '')}</div></div>
                <button onclick="delShowcase('achievements', ${m.id})" class="text-xs text-red-600 font-bold">Delete</button>
              </div>
            `).join('')}
          </div>
        </div>
      `;
      msForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        await adminFetch('achievements/save', { method: 'POST', body: { stat_number: msStat.value, title_en: msTitle.value, description: msDesc.value } });
        showToast('Achievement saved!'); loadShowcasePage();
      });
    } else {
      showcaseBody.innerHTML = `
        <div class="grid lg:grid-cols-12 gap-6">
          <form id="galForm" class="lg:col-span-4 bg-white p-5 rounded-2xl border space-y-3 text-sm">
            <h3 class="font-bold text-navy">Upload Gallery Photo</h3>
            <input id="galTitle" required class="w-full border rounded-lg p-2" placeholder="Photo Title">
            <input id="galCat" value="Events" class="w-full border rounded-lg p-2" placeholder="Category (Events, Workshops)">
            <div class="text-xs"><label class="font-bold">Image File:</label><input type="file" id="galFile" accept="image/*" class="block mt-1"></div>
            <input type="hidden" id="galUrl" value="assets/images/pyqlab-logo.png">
            <button class="w-full py-2.5 rounded-lg bg-saffron text-white font-bold">Save Photo</button>
          </form>
          <div class="lg:col-span-8 grid sm:grid-cols-3 gap-4">
            ${res.gallery.map(g => `
              <div class="bg-white rounded-2xl border overflow-hidden">
                <img src="${escapeHtml(resolveAssetUrl(g.image_url))}" class="w-full h-32 object-cover bg-slate-100">
                <div class="p-3 flex items-center justify-between text-xs">
                  <div><div class="font-bold text-navy">${escapeHtml(g.title_en)}</div><div class="text-slate-400">${escapeHtml(g.category)}</div></div>
                  <button onclick="delShowcase('gallery', ${g.id})" class="text-red-600 font-bold">Delete</button>
                </div>
              </div>
            `).join('')}
          </div>
        </div>
      `;
      galFile.addEventListener('change', async () => { galUrl.value = await uploadImgFile(galFile.files[0]); showToast('Image uploaded!'); });
      galForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        await adminFetch('gallery/save', { method: 'POST', body: { title_en: galTitle.value, category: galCat.value, image_url: galUrl.value } });
        showToast('Gallery item saved!'); loadShowcasePage();
      });
    }
  }
  async function uploadImgFile(file) {
    const fd = new FormData(); fd.append('image', file);
    const res = await fetch('../api/admin_actions.php?action=upload', {
      method: 'POST',
      headers: { Authorization: `Bearer ${Auth.getToken()}`, 'X-CSRF-Token': CSRF_TOKEN },
      body: fd
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || 'Upload failed');
    return data.url;
  }
  async function delShowcase(kind, id) {
    await adminFetch(`${kind}/delete`, { method: 'POST', body: { id } });
    showToast('Item deleted'); loadShowcasePage();
  }
  loadShowcasePage();
</script>
