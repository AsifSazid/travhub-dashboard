<?php
include_once('./authenticate.php');

$ip_port = @file_get_contents('../ippath.txt');
if (empty($ip_port)) {
    $ip_port = "http://103.104.219.3:898";
}
// Same three endpoints create-traveler.php already uses — this page is a
// bulk front-end over the exact same backend contract, not a new API.
$storeTravelerApi    = $ip_port . "api/travelers/store.php";
$extractApi           = $ip_port . "api/travelers/extract-document.php";
$checkDuplicateApi     = $ip_port . "api/travelers/check-duplicate.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Multiple Travelers - Bulk Extraction</title>
    <link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                        }
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-gray-50 font-sans">
    <?php include '../elements/header.php'; ?>
    <?php include '../elements/aside.php'; ?>

    <main id="mainContent" class="pt-16 pl-64 lg:mt-16 transition-all duration-300">
        <div class="p-6">
            <div class="max-w-6xl mx-auto">

                <!-- Header -->
                <div class="mb-6 flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-800">Create Multiple Travelers</h1>
                        <p class="text-gray-600 mt-1">একসাথে একাধিক Passport/NID আপলোড করুন — প্রতিটার জন্য একটা করে কার্ড, একটা একটা করে Create করুন</p>
                    </div>
                    <a href="create-traveler.php" class="text-sm text-blue-600 hover:text-blue-800 font-medium">
                        <i class="fas fa-user mr-1"></i>একটা Traveler বানাতে চান?
                    </a>
                </div>

                <!-- Bulk Upload Zone -->
                <div class="bg-white rounded-lg shadow mb-6 p-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Document Type (সবগুলো ফাইলের জন্য প্রযোজ্য — পরে প্রতিটা কার্ডে আলাদা করে বদলানো যাবে) *</label>
                    <div class="flex gap-4 mb-4">
                        <label class="flex items-center cursor-pointer">
                            <input type="radio" name="bulkDocType" value="passport" checked class="w-4 h-4 text-blue-600">
                            <span class="ml-2"><i class="fas fa-passport mr-1"></i>Passport</span>
                        </label>
                        <label class="flex items-center cursor-pointer">
                            <input type="radio" name="bulkDocType" value="nid" class="w-4 h-4 text-blue-600">
                            <span class="ml-2"><i class="fas fa-id-card mr-1"></i>NID</span>
                        </label>
                    </div>

                    <div id="bulkDropZone"
                        class="border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-blue-500 transition-colors cursor-pointer bg-gray-50">
                        <input type="file" id="bulkFileInput" accept=".jpg,.jpeg,.png,.pdf,.webp" class="hidden" multiple>
                        <i class="fas fa-cloud-upload-alt text-4xl text-gray-400 mb-3"></i>
                        <p class="text-sm text-gray-600">একসাথে কয়েকটা ফাইল drag & drop করুন বা ক্লিক করে বেছে নিন</p>
                        <p class="text-xs text-gray-400 mt-1">Supports JPG, PNG, PDF, WebP — একাধিক ফাইল একবারে</p>
                    </div>

                    <div class="flex items-center justify-between mt-4">
                        <p id="bulkFileCount" class="text-xs text-gray-400"></p>
                        <div class="flex items-center gap-3">
                            <button type="button" id="bulkExtractAllBtn" onclick="extractAllPending()"
                                class="hidden bg-blue-600 text-white px-5 py-2.5 rounded-lg font-medium hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">
                                <i class="fas fa-magic mr-2"></i>সবগুলো Extract করুন
                            </button>
                            <button type="button" id="bulkCreateAllBtn" onclick="createAllExtracted()"
                                class="hidden bg-emerald-600 text-white px-5 py-2.5 rounded-lg font-medium hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed">
                                <i class="fas fa-users mr-2"></i>সবগুলো Create করুন
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Cards grid -->
                <div id="cardsGrid" class="grid grid-cols-1 lg:grid-cols-2 gap-5"></div>

                <p id="noCardsMsg" class="text-sm text-gray-400 text-center py-10">এখনো কোনো ফাইল আপলোড করা হয়নি।</p>

            </div>
        </div>
    </main>

    <!-- Toast -->
    <div id="toast" class="hidden fixed bottom-6 right-6 z-50 max-w-sm px-4 py-3 rounded-lg shadow-lg text-sm font-medium"></div>

    <script>
        const EXTRACT_API         = "<?php echo $extractApi; ?>";
        const STORE_API           = "<?php echo $storeTravelerApi; ?>";
        const CHECK_DUPLICATE_API = "<?php echo $checkDuplicateApi; ?>";

        // One entry per uploaded file. Each is fully independent — its own
        // extraction state, its own editable fields, its own Create call —
        // same contract create-traveler.php uses, just run once per file
        // instead of once per page load.
        let CARDS = []; // { id, file, docType, status: 'pending'|'extracting'|'extracted'|'error'|'duplicate'|'created', data:{full_name,date_of_birth,document_number}, file_path, full_extracted_data, duplicates, created_traveler_id }
        let CARD_SEQ = 0;

        function showToast(msg, type) {
            const el = document.getElementById('toast');
            const colors = {
                success: 'bg-green-600 text-white', error: 'bg-red-600 text-white',
                warning: 'bg-yellow-500 text-white', info: 'bg-blue-600 text-white',
            };
            el.className = 'fixed bottom-6 right-6 z-50 max-w-sm px-4 py-3 rounded-lg shadow-lg text-sm font-medium ' + (colors[type] || colors.info);
            el.textContent = msg;
            el.classList.remove('hidden');
            clearTimeout(window.__toastTimer);
            window.__toastTimer = setTimeout(() => el.classList.add('hidden'), 3500);
        }

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
        }

        // ── Bulk upload zone: click / drag-drop, multiple files at once ──
        const bulkDropZone  = document.getElementById('bulkDropZone');
        const bulkFileInput = document.getElementById('bulkFileInput');
        const ALLOWED_TYPES = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'application/pdf'];

        bulkDropZone.addEventListener('click', () => bulkFileInput.click());
        bulkDropZone.addEventListener('dragover', (e) => { e.preventDefault(); bulkDropZone.classList.add('border-blue-500', 'bg-blue-50'); });
        bulkDropZone.addEventListener('dragleave', () => { bulkDropZone.classList.remove('border-blue-500', 'bg-blue-50'); });
        bulkDropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            bulkDropZone.classList.remove('border-blue-500', 'bg-blue-50');
            if (e.dataTransfer.files.length) addFiles(e.dataTransfer.files);
        });
        bulkFileInput.addEventListener('change', (e) => {
            if (e.target.files.length) addFiles(e.target.files);
            bulkFileInput.value = ''; // allow re-selecting the same file(s) later
        });

        function getBulkDocType() {
            return document.querySelector('input[name="bulkDocType"]:checked').value;
        }

        function addFiles(fileList) {
            const docType = getBulkDocType();
            let addedCount = 0;
            Array.from(fileList).forEach(function (file) {
                if (!ALLOWED_TYPES.includes(file.type)) {
                    showToast('Unsupported file: ' + file.name, 'error');
                    return;
                }
                const id = 'card' + (CARD_SEQ++);
                const previewUrl = file.type !== 'application/pdf' ? URL.createObjectURL(file) : null;
                CARDS.push({
                    id, file, docType, previewUrl, status: 'pending',
                    data: { full_name: '', date_of_birth: '', document_number: '' },
                    extra: { phone: '', email: '', present_address: '', father_name: '', mother_name: '', emergency_contact: '' },
                    file_path: null, full_extracted_data: null,
                    duplicates: null, crossCardDuplicates: null, force_create: false, created_traveler_id: null,
                    errorMsg: '', errorStage: null,
                });
                addedCount++;
            });
            if (addedCount) renderCards();
        }

        function removeCard(id) {
            CARDS = CARDS.filter(c => c.id !== id);
            renderCards();
        }

        function findCard(id) { return CARDS.find(c => c.id === id); }

        function renderCards() {
            const grid = document.getElementById('cardsGrid');
            const noMsg = document.getElementById('noCardsMsg');
            const countEl = document.getElementById('bulkFileCount');
            const extractAllBtn = document.getElementById('bulkExtractAllBtn');
            const createAllBtn = document.getElementById('bulkCreateAllBtn');

            noMsg.style.display = CARDS.length ? 'none' : '';
            const pendingCount   = CARDS.filter(c => c.status === 'pending').length;
            const extractedCount = CARDS.filter(c => c.status === 'extracted').length;
            countEl.textContent = CARDS.length ? (CARDS.length + 'টা ফাইল যোগ হয়েছে' + (pendingCount ? ' (' + pendingCount + 'টা এখনো extract করা হয়নি)' : '')) : '';
            extractAllBtn.classList.toggle('hidden', pendingCount === 0);
            createAllBtn.classList.toggle('hidden', extractedCount === 0);

            grid.innerHTML = CARDS.map(renderCardHtml).join('');
        }

        function statusBadge(c) {
            const map = {
                pending:   ['bg-gray-100 text-gray-500', 'Pending'],
                extracting:['bg-blue-100 text-blue-600', 'Extracting…'],
                extracted: ['bg-green-100 text-green-700', 'Extracted'],
                error:     ['bg-red-100 text-red-700', 'Error'],
                duplicate: ['bg-yellow-100 text-yellow-700', 'Possible Duplicate'],
                created:   ['bg-emerald-100 text-emerald-700', 'Created ✓'],
            };
            const [cls, label] = map[c.status] || map.pending;
            return '<span class="text-[11px] font-bold uppercase px-2 py-0.5 rounded-full ' + cls + '">' + label + '</span>';
        }

        function renderCardHtml(c) {
            const disabled = c.status === 'created';
            return `
            <div class="bg-white rounded-lg shadow p-5" data-card-id="${c.id}">
                <div class="flex items-start justify-between mb-3">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-file-${c.file.type === 'application/pdf' ? 'pdf' : 'image'} text-gray-400"></i>
                        <span class="text-xs text-gray-500 truncate max-w-[160px]" title="${esc(c.file.name)}">${esc(c.file.name)}</span>
                    </div>
                    ${statusBadge(c)}
                </div>

                ${c.previewUrl ? `<img src="${c.previewUrl}" class="max-h-32 mx-auto rounded-lg shadow mb-3" alt="preview">` : ''}

                <div class="mb-3">
                    <div class="flex gap-3 mb-2">
                        <label class="flex items-center cursor-pointer text-xs">
                            <input type="radio" name="docType_${c.id}" value="passport" ${c.docType==='passport'?'checked':''} ${disabled?'disabled':''}
                                onchange="setCardDocType('${c.id}', 'passport')" class="w-3.5 h-3.5 text-blue-600 mr-1">Passport
                        </label>
                        <label class="flex items-center cursor-pointer text-xs">
                            <input type="radio" name="docType_${c.id}" value="nid" ${c.docType==='nid'?'checked':''} ${disabled?'disabled':''}
                                onchange="setCardDocType('${c.id}', 'nid')" class="w-3.5 h-3.5 text-blue-600 mr-1">NID
                        </label>
                    </div>

                    ${c.status === 'pending' ? `
                        <button type="button" onclick="extractCard('${c.id}')"
                            class="w-full bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700">
                            <i class="fas fa-magic mr-2"></i>Extract Information
                        </button>
                    ` : ''}

                    ${c.status === 'extracting' ? `
                        <div class="flex items-center gap-2 text-blue-600 text-sm py-2">
                            <div class="animate-spin rounded-full h-4 w-4 border-b-2 border-blue-600"></div>Extracting…
                        </div>
                    ` : ''}

                    ${c.status === 'error' ? `
                        <div class="bg-red-50 border border-red-200 text-red-700 px-3 py-2 rounded text-xs mb-2">
                            <i class="fas fa-exclamation-circle mr-1"></i>${esc(c.errorMsg || 'Extraction failed')}
                        </div>
                        ${c.errorStage === 'create' ? `
                            <!-- (Issue #37) create-failure retry — extraction data এখনো
                            আছে, তাই আবার extractCard() কল করে সেটা মুছে ফেলার দরকার নেই,
                            সরাসরি createCard() আবার চেষ্টা করে -->
                            <button type="button" onclick="createCard('${c.id}', ${c.force_create ? 'true' : 'false'})"
                                class="w-full bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-emerald-700">
                                <i class="fas fa-rotate mr-2"></i>আবার Create চেষ্টা করুন
                            </button>
                        ` : `
                            <button type="button" onclick="extractCard('${c.id}')"
                                class="w-full bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700">
                                <i class="fas fa-rotate mr-2"></i>আবার চেষ্টা করুন
                            </button>
                        `}
                    ` : ''}

                    ${['extracted','duplicate','created'].includes(c.status) ? `
                        <div class="space-y-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Full Name *</label>
                                <input type="text" value="${esc(c.data.full_name)}" ${disabled?'disabled':''}
                                    oninput="updateCardField('${c.id}','full_name',this.value)"
                                    class="w-full px-2.5 py-1.5 border border-gray-300 rounded text-sm disabled:bg-gray-50">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">DOB</label>
                                    <input type="text" value="${esc(c.data.date_of_birth)}" ${disabled?'disabled':''}
                                        oninput="updateCardField('${c.id}','date_of_birth',this.value)"
                                        class="w-full px-2.5 py-1.5 border border-gray-300 rounded text-sm disabled:bg-gray-50">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">${c.docType==='passport'?'Passport':'NID'} No</label>
                                    <input type="text" value="${esc(c.data.document_number)}" ${disabled?'disabled':''}
                                        oninput="updateCardField('${c.id}','document_number',this.value)"
                                        class="w-full px-2.5 py-1.5 border border-gray-300 rounded text-sm disabled:bg-gray-50">
                                </div>
                            </div>

                            ${c.status === 'duplicate' && c.crossCardDuplicates && c.crossCardDuplicates.length ? `
                                <div class="bg-orange-50 border border-orange-200 rounded p-2.5 text-xs text-orange-800">
                                    <i class="fas fa-copy mr-1"></i>এই batch-এরই অন্য card-এর সাথে মিলে গেছে (DB-তে এখনো save হয়নি):
                                    ${c.crossCardDuplicates.map(d => esc(d.name || '') + ' (' + esc(d.document_number || '') + ')').join(', ')}
                                </div>
                            ` : ''}

                            ${c.status === 'duplicate' && c.duplicates && c.duplicates.length ? `
                                <div class="bg-yellow-50 border border-yellow-200 rounded p-2.5 text-xs text-yellow-800">
                                    <i class="fas fa-triangle-exclamation mr-1"></i>সম্ভাব্য duplicate পাওয়া গেছে:
                                    ${c.duplicates.map(d => esc(d.name || '') + ' (' + esc(d.document_number || '') + ')').join(', ')}
                                </div>
                            ` : ''}

                            ${c.status === 'duplicate' ? `
                                <button type="button" onclick="createCard('${c.id}', true)"
                                    class="w-full bg-yellow-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-yellow-700">
                                    <i class="fas fa-triangle-exclamation mr-2"></i>তবুও Create করুন
                                </button>
                                <button type="button" onclick="removeCard('${c.id}')"
                                    class="w-full text-gray-400 hover:text-gray-600 text-xs py-1">বাদ দিন</button>
                            ` : ''}

                            ${c.status === 'extracted' ? `
                                <button type="button" onclick="createCard('${c.id}', false)" id="createBtn_${c.id}"
                                    class="w-full bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-emerald-700">
                                    <i class="fas fa-user-plus mr-2"></i>Create Traveler
                                </button>
                            ` : ''}

                            ${c.status === 'created' ? `
                                <a href="show-travelers.php${c.created_traveler_id ? '?traveler_id=' + encodeURIComponent(c.created_traveler_id) : ''}" target="_blank"
                                    class="block w-full text-center bg-emerald-50 text-emerald-700 px-4 py-2 rounded-lg text-sm font-semibold border border-emerald-200">
                                    <i class="fas fa-check mr-1"></i>তৈরি হয়ে গেছে — দেখতে ক্লিক করুন
                                </a>
                            ` : ''}
                        </div>
                    ` : ''}
                </div>

                ${!disabled ? `<button type="button" onclick="removeCard('${c.id}')" class="text-xs text-red-300 hover:text-red-500"><i class="fas fa-times mr-1"></i>এই কার্ড বাদ দিন</button>` : ''}
            </div>`;
        }

        function setCardDocType(id, docType) {
            const c = findCard(id);
            if (!c) return;
            c.docType = docType;
            renderCards();
        }

        function updateCardField(id, field, value) {
            const c = findCard(id);
            if (!c) return;
            c.data[field] = value;
            // Don't re-render on every keystroke (would steal focus) — just keep state in sync.
            // (Issue #36) নাম/document_number/DOB বদলালে cross-card duplicate
            // অবস্থা বদলে যেতে পারে (নতুন মিল তৈরি হতে পারে, বা পুরনো মিল আর
            // নাও থাকতে পারে) — কিন্তু re-render এখানে করা হচ্ছে না (focus হারাবে),
            // তাই createCard() submit-এর ঠিক আগে আবার taaja করে চেক করা হয়।
        }

        // ── Extract: one card ────────────────────────────────────────
        async function extractCard(id) {
            const c = findCard(id);
            if (!c) return;
            c.status = 'extracting';
            renderCards();

            const formData = new FormData();
            formData.append('file', c.file);
            formData.append('document_type', c.docType);

            try {
                const res = await fetch(EXTRACT_API, { method: 'POST', body: formData });
                const result = await res.json();

                if (result.success) {
                    c.data.full_name        = result.data.full_name || '';
                    c.data.date_of_birth    = result.data.date_of_birth || '';
                    c.data.document_number  = result.data.document_number || '';
                    c.file_path             = result.file_path || null;
                    c.full_extracted_data   = result.full_extracted_data || null;
                    c.status = 'extracted';
                    renderCards();
                    checkCardDuplicate(id); // fire-and-forget, same as create-traveler.php's auto-check
                } else {
                    c.status = 'error';
                    c.errorStage = 'extract';
                    c.errorMsg = result.message || 'Extraction failed';
                    renderCards();
                }
            } catch (e) {
                c.status = 'error';
                c.errorStage = 'extract';
                c.errorMsg = 'Network error: ' + e.message;
                renderCards();
            }
        }

        async function extractAllPending() {
            const pending = CARDS.filter(c => c.status === 'pending').map(c => c.id);
            for (const id of pending) {
                await extractCard(id); // sequential — avoids hammering the AI endpoint with a burst
            }
        }

        // "সবগুলো Create করুন" — only cards already in 'extracted' status
        // (clean, no duplicate flag) are included; a 'duplicate' card still
        // needs its own explicit override click, same as the single-card
        // flow, so bulk-create deliberately skips those.
        //
        // (2026-12-24, Issue #37 fix) এখানে কোনো আলাদা "bulk create" backend
        // endpoint নেই — প্রতিটা card independently store.php কল করে, এবং
        // store.php নিজেই atomic (Issue #3 fix)। তাই একটা card fail করলে
        // অন্য card-এর তৈরি হওয়া traveler rollback হওয়ার দরকার নেই (প্রতিটা
        // স্বতন্ত্র সফল সৃষ্টি)। আসল gap ছিল: loop শেষে কোনো summary না থাকায়
        // user বুঝতে পারতো না ঠিক কতগুলো সফল/ব্যর্থ হলো, বা কোনগুলো আবার retry
        // করতে হবে — "orphan" বলতে বোঝানো হচ্ছিল এটাই (কিছু তৈরি, কিছু না,
        // visibility ছাড়া)। এখন batch শেষে একটা স্পষ্ট succeeded/failed summary
        // toast দেখানো হয়, এবং fail হওয়া card-গুলো 'error' status-এ ফিরে গিয়ে
        // নিজের retry বাটন দেখায় (extractCard()-এর error-state মতোই)।
        async function createAllExtracted() {
            const ids = CARDS.filter(c => c.status === 'extracted').map(c => c.id);
            let succeeded = 0;
            let failed = 0;
            for (const id of ids) {
                const before = findCard(id);
                await createCard(id); // sequential — mirrors extractAllPending()
                const after = findCard(id);
                if (after && after.status === 'created') succeeded++;
                else failed++;
            }
            if (ids.length > 1 || failed > 0) {
                if (failed === 0) {
                    showToast(`সবগুলো (${succeeded}টা) traveler সফলভাবে তৈরি হয়েছে।`, 'success');
                } else {
                    showToast(`${succeeded}টা তৈরি হয়েছে, ${failed}টা ব্যর্থ হয়েছে — ব্যর্থ card-গুলোতে retry বাটন দেখুন।`, 'warning');
                }
            }
        }

        // (2026-12-24, Issue #36 fix) আগে প্রতিটা card শুধু DB-র বিপরীতে
        // duplicate check করতো — একই batch-এর অন্য card (যেগুলো এখনো DB-তে
        // save হয়নি) একে অপরের duplicate ধরতে পারতো না। একই ব্যক্তির
        // passport + NID দুইটা আলাদা card-এ upload করলে কোনোটাতেই duplicate
        // flag উঠতো না, কারণ create মুহূর্তেই দুটো card আলাদা traveler হয়ে
        // সেভ হয়ে যেত। এখন DB-check এর আগে/পাশাপাশি in-memory CARDS array-এর
        // অন্য card-গুলোর সাথেও (নিজেকে বাদ দিয়ে) নাম+document_number অথবা
        // নাম+DOB মিলিয়ে দেখা হয় — মিললে ওই card-কেও 'duplicate' status আর
        // একটা স্পষ্ট ব্যাচ-লেভেল cross-match ব্যাজ দেখানো হয়।
        function findCrossCardDuplicates(id) {
            const c = findCard(id);
            if (!c) return [];
            const fullName = (c.data.full_name || '').trim().toUpperCase();
            const documentNumber = (c.data.document_number || '').trim();
            const dateOfBirth = (c.data.date_of_birth || '').trim();
            if (!fullName) return [];

            return CARDS.filter(other => {
                if (other.id === id) return false;
                if (!['extracted', 'duplicate', 'created'].includes(other.status)) return false;
                const otherName = (other.data.full_name || '').trim().toUpperCase();
                if (!otherName || otherName !== fullName) return false;
                const otherDoc = (other.data.document_number || '').trim();
                const otherDob = (other.data.date_of_birth || '').trim();
                // নাম মিললে, সাথে document_number অথবা date_of_birth-ও মিলতে হবে
                // (শুধু নাম মেলা অনেক সময় false-positive দেয়, একই নামের দুইজন মানুষ হতে পারে)
                return (documentNumber && otherDoc && documentNumber === otherDoc)
                    || (dateOfBirth && otherDob && dateOfBirth === otherDob);
            });
        }

        // ── Duplicate check: one card (simplified — a compact warning
        // badge rather than create-traveler.php's full renewal workflow,
        // since this bulk page is for fast first-pass creation) ────────
        async function checkCardDuplicate(id) {
            const c = findCard(id);
            if (!c || c.status !== 'extracted') return;
            const fullName = (c.data.full_name || '').trim();
            const documentNumber = (c.data.document_number || '').trim();
            const dateOfBirth = (c.data.date_of_birth || '').trim();

            // Cross-card check (Issue #36) — একই batch-এর অন্য card-এর
            // বিপরীতে, এখনো DB-তে save হয়নি এমন duplicate-ও ধরা পড়বে।
            const crossDupes = findCrossCardDuplicates(id);
            if (crossDupes.length) {
                c.crossCardDuplicates = crossDupes.map(d => ({ id: d.id, name: d.data.full_name, document_number: d.data.document_number }));
                c.status = 'duplicate';
                renderCards();
            }

            if (!fullName && !documentNumber && !dateOfBirth) return;

            try {
                const res = await fetch(CHECK_DUPLICATE_API, {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        full_name: fullName, document_number: documentNumber,
                        document_type: c.docType, date_of_birth: dateOfBirth,
                        previous_passport_no: '',
                    }),
                });
                const result = await res.json();
                if (result.has_duplicates) {
                    c.duplicates = result.duplicates;
                    c.status = 'duplicate';
                    renderCards();
                }
            } catch (e) {
                console.error(e); // duplicate check failing silently shouldn't block extraction review
            }
        }

        // ── Create: one card ─────────────────────────────────────────
        async function createCard(id, forceCreate) {
            const c = findCard(id);
            if (!c) return;

            // Pull the latest typed values straight from the DOM (oninput
            // only updates state, doesn't re-render, so this is the
            // authoritative read at submit time).
            const cardEl = document.querySelector('[data-card-id="' + id + '"]');
            if (cardEl) {
                const inputs = cardEl.querySelectorAll('input[type="text"]');
                // Order in the markup: full_name, date_of_birth, document_number
                if (inputs[0]) c.data.full_name = inputs[0].value.trim();
                if (inputs[1]) c.data.date_of_birth = inputs[1].value.trim();
                if (inputs[2]) c.data.document_number = inputs[2].value.trim();
            }

            if (!c.data.full_name) { showToast('Full name লাগবে।', 'error'); return; }

            // (2026-12-24, Issue #36 fix) submit-এর ঠিক আগে একবার আরো taaja
            // cross-card check — field edit হওয়ার পর নতুন মিল তৈরি হয়ে থাকতে
            // পারে যা শেষ render-এর সময় ধরা পড়েনি। forceCreate না থাকলে এখানেই
            // আটকে দেওয়া হয়, ব্যবহারকারীকে স্পষ্ট দেখিয়ে।
            const freshCrossDupes = findCrossCardDuplicates(id);
            if (freshCrossDupes.length && !forceCreate) {
                c.crossCardDuplicates = freshCrossDupes.map(d => ({ id: d.id, name: d.data.full_name, document_number: d.data.document_number }));
                c.status = 'duplicate';
                renderCards();
                showToast('এই batch-এরই অন্য card-এর সাথে মিলে গেছে — "তবুও Create করুন" চাপুন বা তথ্য ঠিক করুন।', 'warning');
                return;
            }

            const btn = document.getElementById('createBtn_' + id);
            if (btn) { btn.disabled = true; btn.innerHTML = '<div class="animate-spin rounded-full h-4 w-4 border-b-2 border-white inline-block mr-2"></div>Creating…'; }

            const travelerData = {
                full_name: c.data.full_name.toUpperCase(),
                date_of_birth: c.data.date_of_birth || null,
                document_type: c.docType,
                document_number: c.data.document_number || null,
                file_path: c.file_path,
                extracted_data: c.full_extracted_data,
                force_create: !!forceCreate,
                phone: null, email: null, address: null, personal_info: null, family_info: null,
            };

            try {
                const res = await fetch(STORE_API, {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(travelerData),
                });
                const result = await res.json();
                if (result.success) {
                    c.status = 'created';
                    c.created_traveler_id = result.traveler_id || null;
                    showToast((c.data.full_name) + ' তৈরি হয়ে গেছে।', 'success');
                    renderCards();
                } else {
                    // (2026-12-24, Issue #37 fix) আগে শুধু button re-enable হতো,
                    // card-এর status 'extracted'-ই থেকে যেত — bulk run-এর পর কোন
                    // card আসলে fail করেছে বোঝার কোনো visible marker ছিল না।
                    // এখন 'error' status-এ যায়, retry বাটন দেখায় (extractCard()-এর
                    // error-state-এর মতোই), আর errorMsg-ও সংরক্ষিত থাকে।
                    c.status = 'error';
                    c.errorStage = 'create';
                    c.force_create = !!forceCreate;
                    c.errorMsg = result.message || 'Create failed';
                    showToast((c.data.full_name || 'Traveler') + ': ' + c.errorMsg, 'error');
                    renderCards();
                }
            } catch (e) {
                c.status = 'error';
                c.errorStage = 'create';
                c.force_create = !!forceCreate;
                c.errorMsg = 'Network error: ' + e.message;
                showToast((c.data.full_name || 'Traveler') + ': ' + c.errorMsg, 'error');
                renderCards();
            }
        }

        renderCards();
    </script>
</body>
</html>
