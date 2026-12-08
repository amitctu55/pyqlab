<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('cms.view');
$pageTitle = 'Gallery & Achievers — PYQLAB Admin';
$activeNav = 'gallery-achievers.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Gallery &amp; Achievers</h1>
    <p class="mt-0.5 text-sm text-slate-600">Manage topper testimonials featured on the homepage and organize media gallery photos.</p>
  </div>
  <button id="add-achiever-btn" type="button" onclick="openAchieverModal()" class="rounded-xl bg-saffron px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-orange-600">
    + Add Achiever
  </button>
</div>

<!-- Tabs -->
<div class="mb-5 flex items-center gap-2 border-b border-slate-200 pb-3">
  <button id="tab-achievers" type="button" onclick="switchShowcaseTab('achievers')" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white">Achievers / Toppers</button>
  <button id="tab-gallery" type="button" onclick="switchShowcaseTab('gallery')" class="rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200 hover:text-navy">Media Gallery</button>
</div>

<!-- Tab 1: Achievers / Toppers -->
<section id="panel-achievers">
  <div id="achievers-grid" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"></div>
</section>

<!-- Tab 2: Media Gallery -->
<section id="panel-gallery" class="hidden grid-cols-1 gap-6 lg:grid-cols-12">
  <form id="gallery-form" class="space-y-3 rounded-2xl border border-emerald-950/10 bg-white p-5 text-xs shadow-sm lg:col-span-4">
    <h2 class="text-base font-extrabold text-navy">Upload Media Photo</h2>
    <div id="gal-dropzone" onclick="document.getElementById('gal-file').click()"
      class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 bg-slate-50 p-6 text-center transition hover:border-navy hover:bg-emerald-50/40">
      <svg class="mb-2 h-8 w-8 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
      </svg>
      <div class="font-bold text-navy">Drag &amp; drop image or click to browse</div>
      <div id="gal-file-status" class="mt-1 text-[11px] text-slate-500">PNG, JPG, WEBP up to 5MB</div>
      <input id="gal-file" type="file" accept="image/*" class="hidden" />
      <input id="gal-url" type="hidden" value="assets/images/pyqlab-logo.png" />
    </div>
    <div>
      <label class="mb-1 block font-bold text-slate-700">Title / Caption *</label>
      <input id="gal-title" required placeholder="e.g. UPSC Toppers Felicitation 2025" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
    </div>
    <div class="grid grid-cols-2 gap-3">
      <div>
        <label class="mb-1 block font-bold text-slate-700">Category</label>
        <select id="gal-cat" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
          <option value="Events">Events</option>
          <option value="Seminars">Seminars</option>
          <option value="Results">Results</option>
        </select>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Display Order</label>
        <input id="gal-order" type="number" min="0" value="1" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" />
      </div>
    </div>
    <button type="submit" class="w-full rounded-xl bg-saffron py-2.5 font-bold text-white hover:bg-orange-600">Save to Gallery</button>
  </form>

  <div id="gallery-grid" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 lg:col-span-8"></div>
</section>

<!-- Add / Edit Achiever Modal -->
<div id="achiever-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="ach-modal-title" class="text-lg font-extrabold text-navy">Add Achiever</h3>
      <button type="button" onclick="closeAchieverModal()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
    </div>
    <form id="ach-form" class="space-y-3 text-xs">
      <input type="hidden" id="ach-id" value="0" />
      <div>
        <label class="mb-1 block font-bold text-slate-700">Student Full Name *</label>
        <input id="ach-name" required placeholder="e.g. Ananya Mishra" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Exam &amp; Year *</label>
          <input id="ach-exam" required placeholder="e.g. UPSC 2024" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Rank / AIR *</label>
          <input id="ach-rank" required placeholder="e.g. AIR 19" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Optional / Subject</label>
        <input id="ach-opt" placeholder="e.g. History / PSIR" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Short Testimonial</label>
        <textarea id="ach-quote" rows="2" placeholder="How PYQLAB helped..." class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy"></textarea>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Photo Upload</label>
        <input id="ach-file" type="file" accept="image/*" class="block w-full text-xs" />
        <input id="ach-photo-url" type="hidden" value="assets/images/favicon.png" />
      </div>
      <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
        <input id="ach-featured" type="checkbox" checked class="h-4 w-4 rounded border-slate-300 text-navy" />
        <span class="font-bold text-slate-700">Featured on Home</span>
      </label>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeAchieverModal()" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">Cancel</button>
        <button type="submit" class="rounded-xl bg-saffron px-5 py-2 font-bold text-white hover:bg-orange-600">Save Achiever</button>
      </div>
    </form>
  </div>
</div>

<!-- Image Preview Lightbox -->
<div id="preview-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/75 p-4" onclick="closePreview()">
  <div class="max-w-2xl overflow-hidden rounded-2xl bg-white shadow-2xl" onclick="event.stopPropagation()">
    <img id="preview-img" src="" alt="" class="max-h-[75vh] w-full object-contain bg-slate-900" />
    <div class="flex items-center justify-between px-4 py-3 text-xs">
      <span id="preview-caption" class="font-bold text-navy"></span>
      <button type="button" onclick="closePreview()" class="rounded-lg bg-slate-100 px-3 py-1 font-bold text-slate-700">Close</button>
    </div>
  </div>
</div>

<script>
let showcaseState = { achievers: [], gallery: [], tab: 'achievers' };

function switchShowcaseTab(tab) {
  showcaseState.tab = tab;
  document.getElementById('panel-achievers').classList.toggle('hidden', tab !== 'achievers');
  document.getElementById('panel-gallery').classList.toggle('hidden', tab !== 'gallery');
  document.getElementById('panel-gallery').classList.toggle('grid', tab === 'gallery');
  document.getElementById('add-achiever-btn').classList.toggle('hidden', tab !== 'achievers');
  document.getElementById('tab-achievers').className = tab === 'achievers'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200';
  document.getElementById('tab-gallery').className = tab === 'gallery'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200';
}

async function loadShowcase() {
  const res = await adminFetch('showcase');
  showcaseState.achievers = res.achievers || [];
  showcaseState.gallery = res.gallery || [];
  renderAchievers();
  renderGallery();
}

function renderAchievers() {
  const grid = document.getElementById('achievers-grid');
  if (!showcaseState.achievers.length) {
    grid.innerHTML = '<div class="col-span-full rounded-2xl border border-slate-200 bg-white p-10 text-center text-xs text-slate-400">No achievers added yet. Click + Add Achiever to highlight toppers.</div>';
    return;
  }
  grid.innerHTML = showcaseState.achievers.map(a => {
    const featured = Number(a.is_featured ?? 1) === 1;
    return `
      <div class="flex flex-col justify-between rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs">
        <div>
          <div class="flex items-start justify-between gap-2">
            <div class="flex items-center gap-3">
              <img src="${escapeHtml(resolveAssetUrl(a.photo_url || 'assets/images/favicon.png'))}" class="h-12 w-12 rounded-full border object-cover" />
              <div>
                <h3 class="text-sm font-extrabold text-navy">${escapeHtml(a.full_name)}</h3>
                <div class="text-xs font-bold text-saffron">${escapeHtml(a.rank_badge)} &bull; ${escapeHtml(a.exam_year)}</div>
              </div>
            </div>
            <span class="rounded-full px-2 py-0.5 text-[10px] font-extrabold ${featured ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'}">${featured ? 'Featured' : 'Hidden'}</span>
          </div>
          ${a.quote_en ? `<p class="mt-3 text-xs italic text-slate-600">"${escapeHtml(a.quote_en)}"</p>` : ''}
        </div>
        <div class="mt-4 flex items-center justify-end gap-2 border-t border-slate-100 pt-3 text-xs">
          <button type="button" onclick="openAchieverModal(${Number(a.id)})" class="rounded-lg bg-slate-100 px-3 py-1 font-bold text-navy hover:bg-emerald-50">Edit</button>
          <button type="button" onclick="deleteShowcase('achievers', ${Number(a.id)})" class="rounded-lg bg-red-50 px-3 py-1 font-bold text-red-600 hover:bg-red-100">Delete</button>
        </div>
      </div>`;
  }).join('');
}

function renderGallery() {
  const grid = document.getElementById('gallery-grid');
  if (!showcaseState.gallery.length) {
    grid.innerHTML = '<div class="col-span-full rounded-2xl border border-slate-200 bg-white p-10 text-center text-xs text-slate-400">No media gallery photos uploaded yet.</div>';
    return;
  }
  grid.innerHTML = showcaseState.gallery.map(g => `
    <div class="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-xs">
      <img src="${escapeHtml(resolveAssetUrl(g.image_url))}" class="h-40 w-full cursor-pointer bg-slate-100 object-cover" onclick="openPreview('${escapeHtml(resolveAssetUrl(g.image_url))}', '${escapeHtml(g.title_en)}')" />
      <div class="p-3.5 text-xs">
        <div class="font-extrabold text-navy">${escapeHtml(g.title_en)}</div>
        <div class="mt-0.5 text-[11px] text-slate-500">${escapeHtml(g.category || 'Events')}</div>
        <div class="mt-3 flex justify-end gap-2">
          <button type="button" onclick="openPreview('${escapeHtml(resolveAssetUrl(g.image_url))}', '${escapeHtml(g.title_en)}')" class="rounded-lg bg-slate-100 px-2.5 py-1 font-bold text-navy">Preview</button>
          <button type="button" onclick="deleteShowcase('gallery', ${Number(g.id)})" class="rounded-lg bg-red-50 px-2.5 py-1 font-bold text-red-600">Delete</button>
        </div>
      </div>
    </div>
  `).join('');
}

async function uploadImage(file, folder = 'gallery') {
  const fd = new FormData();
  fd.append('image', file);
  fd.append('folder', folder);
  const res = await fetch('../api/admin_actions.php?action=upload', {
    method: 'POST',
    headers: { Authorization: `Bearer ${Auth.getToken()}`, 'X-CSRF-Token': CSRF_TOKEN },
    body: fd,
  });
  const data = await res.json();
  if (!data.success) throw new Error(data.error || 'Upload failed');
  return data.url;
}

function openAchieverModal(id = 0) {
  const a = id ? showcaseState.achievers.find(x => Number(x.id) === Number(id)) : null;
  document.getElementById('ach-modal-title').textContent = a ? 'Edit Achiever' : 'Add Achiever';
  document.getElementById('ach-id').value = a ? a.id : 0;
  document.getElementById('ach-name').value = a ? a.full_name : '';
  document.getElementById('ach-exam').value = a ? a.exam_year : '';
  document.getElementById('ach-rank').value = a ? a.rank_badge : '';
  document.getElementById('ach-opt').value = a ? (a.optional_subject || '') : '';
  document.getElementById('ach-quote').value = a ? (a.quote_en || '') : '';
  document.getElementById('ach-photo-url').value = a ? (a.photo_url || 'assets/images/favicon.png') : 'assets/images/favicon.png';
  document.getElementById('ach-featured').checked = a ? Number(a.is_featured ?? 1) === 1 : true;
  const m = document.getElementById('achiever-modal');
  m.classList.remove('hidden');
  m.classList.add('flex');
}

function closeAchieverModal() {
  const m = document.getElementById('achiever-modal');
  m.classList.add('hidden');
  m.classList.remove('flex');
}

function openPreview(url, caption) {
  document.getElementById('preview-img').src = url;
  document.getElementById('preview-caption').textContent = caption;
  const m = document.getElementById('preview-modal');
  m.classList.remove('hidden');
  m.classList.add('flex');
}

function closePreview() {
  const m = document.getElementById('preview-modal');
  m.classList.add('hidden');
  m.classList.remove('flex');
}

document.getElementById('ach-file').addEventListener('change', async (e) => {
  if (!e.target.files[0]) return;
  try {
    document.getElementById('ach-photo-url').value = await uploadImage(e.target.files[0], 'achievers');
    showToast('Photo uploaded');
  } catch (err) { showToast(err.message, true); }
});

document.getElementById('ach-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    await adminFetch('achievers/save', {
      method: 'POST',
      body: JSON.stringify({
        id: Number(document.getElementById('ach-id').value || 0),
        full_name: document.getElementById('ach-name').value.trim(),
        exam_year: document.getElementById('ach-exam').value.trim(),
        rank_badge: document.getElementById('ach-rank').value.trim(),
        optional_subject: document.getElementById('ach-opt').value.trim(),
        quote_en: document.getElementById('ach-quote').value.trim(),
        photo_url: document.getElementById('ach-photo-url').value,
        is_featured: document.getElementById('ach-featured').checked ? 1 : 0,
      }),
    });
    closeAchieverModal();
    showToast('Achiever saved');
    await loadShowcase();
  } catch (err) { showToast(err.message, true); }
});

const galDrop = document.getElementById('gal-dropzone');
galDrop.addEventListener('dragover', (e) => { e.preventDefault(); galDrop.classList.add('border-navy'); });
galDrop.addEventListener('dragleave', () => galDrop.classList.remove('border-navy'));
galDrop.addEventListener('drop', async (e) => {
  e.preventDefault();
  galDrop.classList.remove('border-navy');
  const file = e.dataTransfer.files[0];
  if (file) await handleGalleryUpload(file);
});
document.getElementById('gal-file').addEventListener('change', async (e) => {
  if (e.target.files[0]) await handleGalleryUpload(e.target.files[0]);
});

async function handleGalleryUpload(file) {
  try {
    document.getElementById('gal-file-status').textContent = 'Uploading...';
    const url = await uploadImage(file, 'gallery');
    document.getElementById('gal-url').value = url;
    document.getElementById('gal-file-status').textContent = `Uploaded: ${file.name}`;
    showToast('Image uploaded');
  } catch (err) {
    document.getElementById('gal-file-status').textContent = 'Upload failed';
    showToast(err.message, true);
  }
}

document.getElementById('gallery-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    await adminFetch('gallery/save', {
      method: 'POST',
      body: JSON.stringify({
        title_en: document.getElementById('gal-title').value.trim(),
        category: document.getElementById('gal-cat').value,
        sort_order: Number(document.getElementById('gal-order').value || 1),
        image_url: document.getElementById('gal-url').value,
      }),
    });
    document.getElementById('gal-title').value = '';
    showToast('Gallery photo saved');
    await loadShowcase();
  } catch (err) { showToast(err.message, true); }
});

async function deleteShowcase(kind, id) {
  if (!confirm('Delete this item?')) return;
  await adminFetch(`${kind}/delete`, { method: 'POST', body: JSON.stringify({ id }) });
  showToast('Deleted');
  await loadShowcase();
}

document.addEventListener('DOMContentLoaded', loadShowcase);
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
