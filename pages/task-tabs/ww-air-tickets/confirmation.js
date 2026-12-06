/**
 * FILE PATH: /pages/task-tabs/ww-air-tickets/confirmation.js
 * Tab: Confirmation
 */

// ═══════════════════════════════════════════════════════════════
// TAB 4 — CONFIRMATION
// ═══════════════════════════════════════════════════════════════
window._renderConfirmation = function _renderConfirmation() {
    const panel         = document.getElementById('at-panel-confirmation');
    const confirmations = window._at.data?.at_confirmations ?? [];
    const bookings      = window._at.data?.at_bookings      ?? [];

    const activeConfIds = new Set(confirmations.filter(c=>c.status!=='failed'&&c.status!=='cancelled').map(c=>c.booking_sys_id));
    const availableB    = bookings.filter(b => !activeConfIds.has(b.sys_id) && b.status !== 'cancelled');

    panel.innerHTML = `
    <div class="flex gap-4">
        <!-- LEFT: confirmation list -->
        <div style="width:220px;flex-shrink:0;">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">Confirmations</span>
                ${availableB.length ? `<button onclick="atOpenAddConf()"
                    class="flex items-center gap-1 px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold transition">
                    <i class="fas fa-plus text-xs"></i>Add
                </button>` : ''}
            </div>
            <div id="at-conf-list" class="space-y-1.5">
                ${confirmations.length
                    ? confirmations.map(c => _confCard(c, bookings)).join('')
                    : `<div class="text-center py-6">
                        <i class="fas fa-check-circle text-3xl text-gray-200 mb-2 block"></i>
                        <p class="text-xs text-gray-300">No confirmations yet.</p>
                        <p class="text-[11px] text-gray-300 mt-1">Move a booking from Booking tab.</p>
                       </div>`}
            </div>
        </div>

        <!-- RIGHT: confirmation detail -->
        <div class="flex-1 min-w-0" id="at-conf-detail">
            <div class="flex items-center justify-center h-40 text-gray-300 text-sm">
                <div class="text-center"><i class="fas fa-check-circle text-3xl mb-2 block opacity-30"></i>Select a confirmation</div>
            </div>
        </div>
    </div>

    <!-- Add Confirmation Modal -->
    <div id="at-add-conf-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(0,0,0,.45);backdrop-filter:blur(3px);">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
            <div class="flex items-center justify-between p-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-check-circle mr-2 text-indigo-500"></i>Add to Confirmation</h3>
                <button onclick="document.getElementById('at-add-conf-modal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-4">
                <label class="text-xs font-bold text-gray-400 uppercase block mb-2">Select Booking</label>
                <select id="at-add-conf-select" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400 mb-4">
                    ${availableB.map(b=>`<option value="${_e(b.sys_id)}">${_e(b.sys_id)} — ${_e(b.airline??'')} ${b.pnr?'PNR:'+b.pnr:''} ৳${_fmt(b.total_payable)} [${(b.type??'gds').toUpperCase()}]</option>`).join('')}
                </select>
                <button onclick="atAddConfirmation()"
                    class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold transition">
                    <i class="fas fa-check mr-1.5"></i>Add to Confirmation
                </button>
            </div>
        </div>
    </div>`;

    _gdsInjectPanel(panel, '4');
}

window._confCard = function _confCard(c, bookings) {
    const b       = bookings.find(x => x.sys_id === c.booking_sys_id);
    const sMap    = { pending:'at-pill-tentative', confirmed:'at-pill-confirmed', failed:'at-pill-failed', cancelled:'at-pill-cancelled' };
    const sDot    = { pending:'bg-yellow-400', confirmed:'bg-green-500', failed:'bg-red-400', cancelled:'bg-gray-400' };
    const typePill = b?.type === 'soto'
        ? '<span class="at-pill at-pill-sent" style="font-size:.6rem">SOTO</span>'
        : '<span class="at-pill at-pill-draft" style="font-size:.6rem">GDS</span>';
    return `<div class="at-q-card ${c.sys_id===window._at.activeConfId?'active':''}" onclick="atSelectConf('${_e(c.sys_id)}')">
        <div class="flex items-center justify-between mb-1">
            <div class="flex items-center gap-1.5">
                <div class="w-2 h-2 rounded-full ${sDot[c.status??'pending']??'bg-gray-400'} flex-shrink-0"></div>
                <span class="font-mono text-[10px] text-indigo-500">${_e(c.sys_id)}</span>
            </div>
            ${typePill}
        </div>
        <div class="text-xs font-semibold text-gray-700">${_e(b?.airline??'—')}</div>
        ${b?.pnr ? `<div class="text-[11px] text-gray-400">PNR: ${_e(b.pnr)}</div>` : ''}
        <div class="flex items-center justify-between mt-1">
            <span class="text-[11px] font-bold text-green-600">৳ ${_fmt(b?.total_payable??0)}</span>
            <span class="at-pill ${sMap[c.status??'pending']}" style="font-size:.6rem">${c.status??'pending'}</span>
        </div>
        <div class="text-[10px] text-gray-400 mt-0.5">From: ${_e(c.booking_sys_id)}</div>
    </div>`;
}

window._at.activeConfId = null;

window.atOpenAddConf = function() {
    document.getElementById('at-add-conf-modal')?.classList.remove('hidden');
};

window.atAddConfirmation = async function() {
    const bSysId = document.getElementById('at-add-conf-select')?.value;
    if (!bSysId) return;
    document.getElementById('at-add-conf-modal')?.classList.add('hidden');
    try {
        const json = await window._atApi({ action:'add_to_confirmation', booking_sys_id: bSysId });
        if (json.status === 'success') { atT('success','Added to Confirmation!'); await window._atReload(); _renderConfirmation(); }
        else atT('error', json.message);
    } catch { atT('error','Network error'); }
};

window.atSelectConf = function(confId) {
    window._at.activeConfId = confId;
    const confirmations = window._at.data?.at_confirmations ?? [];
    const bookings      = window._at.data?.at_bookings      ?? [];
    const c = confirmations.find(x => x.sys_id === confId);
    if (!c) return;
    document.querySelectorAll('#at-conf-list .at-q-card').forEach(x => x.classList.remove('active'));
    event?.currentTarget?.classList.add('active');
    const b = bookings.find(x => x.sys_id === c.booking_sys_id);
    _renderConfDetail(c, b);
    _loadConfTravelers(c.sys_id);
};

window._renderConfDetail = function _renderConfDetail(c, b) {
    const detail = document.getElementById('at-conf-detail');
    if (!detail) return;
    const sMap = { pending:'at-pill-tentative', confirmed:'at-pill-confirmed', failed:'at-pill-failed', cancelled:'at-pill-cancelled' };
    const type = b?.type ?? 'gds';

    const hasTask = (window._at.data?.confirmed_tasks ?? []).some(t => t.confirmation_sys_id === c.sys_id);
    const isPending   = (c.status ?? 'pending') === 'pending';
    const isConfirmed = (c.status ?? 'pending') === 'confirmed';

    // ⚠️ booking.total_payable সবসময় BDT-তে সেভ থাকে (conversion আগেই হয়ে
    // যায় Quotation/Booking সেভ করার সময়) — কিন্তু মূল currency (যেমন EUR)
    // যদি BDT না হয়, সেটা booking.form_data.currency-তে থাকে। এখানে শুধু
    // reference হিসেবে সেটা পাশে দেখানো হচ্ছে, নতুন করে কোনো conversion
    // logic লাগছে না (সংখ্যাটা already সঠিকভাবে BDT-তে convert করা আছে)।
    // ⚠️ আগে শুধু "(orig. EUR)" দেখাত — শুধু currency নাম, আসল original
    // amount না। এখন form_data.prices[0].adult (Booking-এ যেটাই একমাত্র
    // বেঁচে থাকা baggage/price option হোক না কেন) সরাসরি দেখানো হচ্ছে,
    // reverse-calculate (total_payable/conversion_rate) না করে — কারণ
    // direct stored value-ই সবচেয়ে নির্ভুল, rounding error এড়ায়।
    const origCurrency = b?.form_data?.currency;
    const origAmount   = b?.form_data?.prices?.[0]?.adult;
    const currencyNote = (origCurrency && origCurrency !== 'BDT')
        ? ` <span style="color:#9CA3AF;font-weight:500;font-size:10px;">(orig. ${_e(origCurrency)}${origAmount ? ' ' + _fmt(origAmount) : ''})</span>`
        : '';

    // ⚠️ আগে Delete button শুধু 'failed'/'cancelled' status-এ দেখাত — কিন্তু
    // UI-তে confirmation-কে failed/cancelled করার কোনো উপায়ই নেই (শুধু
    // pending ↔ confirmed টগল হয়), তাই বাস্তবে delete button কখনোই দেখা
    // যেত না। এখন 'pending' status-এও delete করা যাবে, শুধু 'confirmed' +
    // task already তৈরি হয়ে গেলে block থাকবে (সেই লিংক ভাঙা data-integrity
    // ঝুঁকিপূর্ণ)।
    const canDeleteConf = !(isConfirmed && hasTask);

    detail.innerHTML = `
    <div class="flex items-center justify-between mb-4">
        <div>
            <div class="flex items-center gap-2">
                <h3 class="font-bold text-gray-800 text-sm">Confirmation</h3>
                <span class="at-pill ${type==='soto'?'at-pill-sent':'at-pill-draft'}" style="font-size:.6rem">${type.toUpperCase()}</span>
            </div>
            <div class="text-[11px] text-gray-400 mt-0.5">
                Conf: <span class="font-mono text-indigo-500">${_e(c.sys_id)}</span>
                · Booking: <span class="font-mono text-green-600">${_e(c.booking_sys_id)}</span>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="at-pill ${sMap[c.status??'pending']}" style="font-size:.6rem">${c.status??'pending'}</span>
            ${isPending ? `
                <button onclick="atUpdateConfStatus('${_e(c.sys_id)}','confirmed')"
                    class="px-3 py-1.5 bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-semibold rounded-lg transition">
                    ✓ Confirm
                </button>
                <button onclick="atConfirmAndCreateTask('${_e(c.sys_id)}')"
                    class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition whitespace-nowrap">
                    ✓ Confirm & Create Task
                </button>
            ` : hasTask ? `
                <span class="text-xs text-emerald-600 font-semibold bg-emerald-50 border border-emerald-200 px-2 py-1 rounded-lg whitespace-nowrap">
                    <i class="fas fa-check-double text-[9px] mr-1"></i>Confirmed · Task Created
                </span>
            ` : `
                <button onclick="atUpdateConfStatus('${_e(c.sys_id)}','pending')"
                    class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs font-semibold rounded-lg transition whitespace-nowrap">
                    ↩ Revert to Pending
                </button>
                <button onclick="atConfirmAndCreateTask('${_e(c.sys_id)}')"
                    class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition whitespace-nowrap">
                    + Create Task
                </button>
            `}
        </div>
    </div>

    ${b ? `<div class="bg-green-50 border border-green-100 rounded-xl p-3 mb-4 grid grid-cols-2 gap-3">
        <div><span class="text-[10px] text-gray-400 uppercase">Airline</span><div class="font-semibold text-gray-700 text-sm">${_e(b.airline??'—')}</div></div>
        <div><span class="text-[10px] text-gray-400 uppercase">PNR</span><div class="font-semibold text-gray-700 text-sm">${_e(b.pnr??'—')}</div></div>
        <div><span class="text-[10px] text-gray-400 uppercase">Total</span><div class="font-bold text-green-600 text-sm">৳ ${_fmt(b.total_payable)}${currencyNote}</div></div>
        <div><span class="text-[10px] text-gray-400 uppercase">Added At</span><div class="text-gray-500 text-xs">${_e(c.added_at??'—')}</div></div>
    </div>` : ''}

    <div class="mb-3">
        <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Ticket Numbers</label>
        <input id="at-conf-tickets-${_e(c.sys_id)}" value="${_e((c.ticket_nos??[]).join(', '))}"
            placeholder="123-4567890, 123-4567891"
            class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
    </div>

    <!-- Travelers table (per-traveler ticket number / seat) -->
    <div class="mb-4">
        <div class="flex items-center justify-between mb-2">
            <label class="text-xs font-bold text-gray-500 uppercase">Travelers — Ticket No. / Seat</label>
            <label class="text-[11px] text-indigo-500 font-semibold cursor-pointer hover:text-indigo-700">
                <i class="fas fa-magic mr-1"></i>Extract from file
                <input type="file" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.webp"
                    onchange="atConfExtractTickets(this,'${_e(c.sys_id)}')">
            </label>
        </div>
        <div id="at-conf-extract-prog-${_e(c.sys_id)}" class="hidden text-xs text-indigo-600 mb-1">
            <i class="fas fa-spinner fa-spin mr-1"></i>Extracting ticket numbers &amp; seats…
        </div>
        <div id="at-conf-travelers-${_e(c.sys_id)}" class="text-xs text-gray-300 text-center py-2">
            <i class="fas fa-spinner fa-spin"></i>
        </div>
        <button onclick="atSaveConfPassengers('${_e(c.sys_id)}')"
            class="mt-2 w-full py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 border border-indigo-200 rounded-lg text-xs font-semibold transition">
            <i class="fas fa-save mr-1.5"></i>Save Ticket No. / Seat
        </button>
    </div>

    <div class="mb-4">
        <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Note</label>
        <textarea id="at-conf-note-${_e(c.sys_id)}" rows="2"
            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm resize-none focus:outline-none focus:border-indigo-400">${_e(c.note??'')}</textarea>
    </div>

    <div class="mb-4">
        <label class="text-xs font-bold text-gray-500 uppercase block mb-2">Confirmation Files</label>

        <!-- Drop zone + paste area -->
        <div class="flex gap-2 mb-2">
            <!-- Drop / Browse -->
            <div id="at-conf-drop-${_e(c.sys_id)}"
                class="flex-1 border-2 border-dashed border-gray-200 rounded-xl p-4 text-center cursor-pointer hover:border-indigo-300 hover:bg-indigo-50 transition flex flex-col items-center justify-center gap-1"
                ondragover="event.preventDefault();this.classList.add('border-indigo-400','bg-indigo-50')"
                ondragleave="this.classList.remove('border-indigo-400','bg-indigo-50')"
                ondrop="event.preventDefault();this.classList.remove('border-indigo-400','bg-indigo-50');atConfDrop(event,'${_e(c.sys_id)}')"
                onclick="document.getElementById('at-conf-file-${_e(c.sys_id)}').click()">
                <input type="file" id="at-conf-file-${_e(c.sys_id)}" class="hidden" multiple accept=".pdf,.jpg,.jpeg,.png,.webp"
                    onchange="atConfBrowse(this,'${_e(c.sys_id)}')">
                <i class="fas fa-cloud-upload-alt text-2xl text-gray-300"></i>
                <span class="text-xs text-gray-400 font-medium">Drop or Browse</span>
            </div>
            <!-- Paste -->
            <div class="flex-1 border-2 border-dashed border-gray-200 rounded-xl p-3 relative"
                style="min-height:80px;">
                <textarea id="at-conf-paste-${_e(c.sys_id)}"
                    class="w-full h-full text-xs text-gray-400 resize-none outline-none bg-transparent"
                    placeholder="Paste image here (Ctrl+V)"
                    onpaste="atConfPaste(event,'${_e(c.sys_id)}')"></textarea>
            </div>
        </div>

        <!-- Pending preview chips -->
        <div id="at-conf-pending-${_e(c.sys_id)}" class="flex flex-wrap gap-1.5 mb-2"></div>

        <!-- Upload progress -->
        <div id="at-conf-uprog-${_e(c.sys_id)}" class="hidden text-xs text-indigo-600 mb-1">
            <i class="fas fa-spinner fa-spin mr-1"></i><span id="at-conf-uprog-text-${_e(c.sys_id)}">Uploading…</span>
        </div>

        <!-- Upload button — only shows when pending files exist -->
        <button id="at-conf-upload-btn-${_e(c.sys_id)}" onclick="atConfUploadPending('${_e(c.sys_id)}')"
            class="hidden w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold transition mb-3">
            <i class="fas fa-upload mr-1.5"></i>Upload Files
        </button>

        <!-- Existing files -->
        ${(c.files_json??[]).length ? `<div class="space-y-2">
            ${(c.files_json).map((f,fi) => {
                const isImg = /\.(jpg|jpeg|png|webp)$/i.test(f.name??f.file_name??'');
                const fileUrl = f.smb_token ?? '';
                return `<div class="border border-gray-100 rounded-xl overflow-hidden">
                    ${isImg ? `<img src="${_e(fileUrl)}" class="w-full max-h-40 object-contain bg-gray-50 cursor-pointer" onclick="atOpenImage('${_e(fileUrl)}')">` : ''}
                    <div class="flex items-center gap-2 px-3 py-2">
                        <i class="fas fa-${isImg?'image':'file-pdf'} text-gray-400 text-xs flex-shrink-0"></i>
                        <span class="text-xs text-gray-600 flex-1 truncate" title="${_e(f.name??f.file_name??'')}">${_e(f.name??f.file_name??'')}</span>
                        ${f.extracted_data ? `<button onclick="atShowExtracted('${fi}','${_e(c.sys_id)}')" class="text-indigo-400 hover:text-indigo-600 text-xs px-1" title="View extracted data"><i class="fas fa-eye"></i></button>` : ''}
                        <a href="${_e(fileUrl)}" target="_blank" class="text-gray-400 hover:text-indigo-500 text-xs px-1" title="Download"><i class="fas fa-download"></i></a>
                        <button onclick="atDeleteConfFile('${_e(c.sys_id)}',${fi},'${_e(f.name??f.file_name??'')}')" class="text-gray-300 hover:text-red-500 text-xs px-1" title="Delete"><i class="fas fa-trash"></i></button>
                    </div>
                    ${f.extracted_data ? `<div id="at-extracted-${fi}-${_e(c.sys_id)}" class="hidden px-3 pb-2">
                        <pre class="bg-gray-50 rounded-lg p-2 text-[10px] text-gray-600 max-h-32 overflow-auto font-mono whitespace-pre-wrap">${_e(JSON.stringify(f.extracted_data, null, 2))}</pre>
                    </div>` : ''}
                </div>`;
            }).join('')}
            ${(c.files_json??[]).length > 0 ? `
            <div class="flex gap-2 mt-2">
                <button onclick="atViewConfFiles('${_e(c.sys_id)}')"
                    class="flex-1 py-1.5 text-xs font-semibold bg-indigo-50 hover:bg-indigo-100 text-indigo-600 border border-indigo-200 rounded-lg transition">
                    <i class="fas fa-file-alt mr-1"></i>View All Formatted
                </button>
            </div>` : ''}
        </div>` : '<p class="text-[11px] text-gray-300 mt-1 text-center">No files uploaded yet</p>'}

    <div class="flex gap-2 mt-3">
        <button onclick="atSaveConfDetails('${_e(c.sys_id)}')"
            class="flex-1 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold transition">
            <i class="fas fa-save mr-1.5"></i>Save Details
        </button>
        <a href="../task-air.php?task_id=${encodeURIComponent(window._at.cfg.workSysId)}" target="_blank"
            class="px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-sm font-semibold transition flex items-center gap-1.5">
            <i class="fas fa-file-download text-xs"></i>
        </a>
        ${canDeleteConf ? `
        <button onclick="atRemoveConf('${_e(c.sys_id)}')"
            class="px-3 py-2.5 bg-red-50 hover:bg-red-100 text-red-500 border border-red-200 rounded-lg text-sm transition">
            <i class="fas fa-trash-alt text-xs"></i>
        </button>` : ''}
    </div>`;
}

window.atShowExtracted = function(fi, confSysId) {
    const url = `task-air.php?task_sys_id=${encodeURIComponent(window._at.cfg.workSysId)}&conf_sys_id=${encodeURIComponent(confSysId)}&file_index=${fi}`;
    window.open(url, '_blank');
};

window.atOpenImage = function(url) {
    const ov = document.createElement('div');
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:99999;display:flex;align-items:center;justify-content:center;cursor:zoom-out;';
    ov.innerHTML = `<img src="${url}" style="max-width:90vw;max-height:90vh;border-radius:8px;">`;
    ov.onclick = () => ov.remove();
    document.body.appendChild(ov);
};

// ── Confirmation travelers table (name/PP from Work travelers,
//    ticket_number/seat editable per-row, stored on the confirmation
//    itself as confirmation.passengers[]) ─────────────────────────
window._loadConfTravelers = async function _loadConfTravelers(confSysId) {
    const el = document.getElementById(`at-conf-travelers-${confSysId}`);
    if (!el || !window._at.cfg.workSysId) return;
    try {
        const res  = await fetch(`${window._at.cfg.api.workTravelers}?action=list&work_sys_id=${encodeURIComponent(window._at.cfg.workSysId)}`);
        const json = await res.json();
        const travelers = json.status === 'success' ? (json.data ?? []) : [];

        // confirmation.passengers[] (seeded server-side on add_to_confirmation
        // from works.traveler_sys_ids — see endpoints.php) is the source of
        // truth for ticket_number/seat. Join it to the live Work traveler
        // list by traveler_sys_id so Name/PP/etc. always reflect the latest
        // Traveler record, while ticket_number/seat stay whatever was typed
        // or extracted here. A traveler linked to the Work after the
        // confirmation was created (so missing from passengers[]) still gets
        // a blank row — it's picked up on next Save.
        const conf = (window._at.data?.at_confirmations ?? []).find(c => c.sys_id === confSysId);
        const existingPax = Array.isArray(conf?.passengers) ? conf.passengers : [];

        if (!travelers.length && !existingPax.length) {
            el.innerHTML = '<p class="text-gray-300 text-xs text-center py-1">No travelers linked</p>';
            return;
        }

        // Build rows: one per linked Work traveler (joined to any saved
        // ticket_number/seat), plus any passenger row that has no matching
        // Work traveler anymore (e.g. a manually-added name), kept so its
        // ticket_number/seat aren't silently dropped on next save.
        const byTravelerId = new Map(existingPax.filter(p => p.traveler_sys_id).map(p => [p.traveler_sys_id, p]));
        const rows = travelers.map(t => {
            const pi   = t.passport_info ?? '[]';
            const pArr = Array.isArray(pi) ? pi : (typeof pi === 'string' ? JSON.parse(pi || '[]') : []);
            const bio  = pArr.find?.(p => p.page_type === 'bio_page')?.bio_info ?? {};
            const pax  = byTravelerId.get(t.sys_id) ?? {};
            return {
                traveler_sys_id: t.sys_id,
                name:    t.name ?? '—',
                given:   bio.given_names ?? bio.given_name ?? '—',
                surname: bio.surname ?? '—',
                ppNo:    bio.passport_number ?? bio.passport_no ?? t.passport_no ?? '—',
                expiry:  bio.date_of_expiry ?? '—',
                dob:     bio.date_of_birth ?? t.date_of_birth ?? '—',
                ticket_number: pax.ticket_number ?? '',
                seat:          pax.seat ?? '',
            };
        });
        const linkedIds = new Set(travelers.map(t => t.sys_id));
        for (const p of existingPax) {
            if (p.traveler_sys_id && linkedIds.has(p.traveler_sys_id)) continue;
            rows.push({
                traveler_sys_id: p.traveler_sys_id ?? null,
                name: p.name || '—', given: '—', surname: '—', ppNo: '—', expiry: '—', dob: '—',
                ticket_number: p.ticket_number ?? '', seat: p.seat ?? '',
            });
        }

        el.innerHTML = `<div class="overflow-x-auto rounded-lg border border-gray-100">
            <table class="w-full text-xs">
                <thead>
                    <tr class="bg-gray-50 text-gray-600 text-[10px] uppercase">
                        <th class="px-2 py-1.5 text-left font-bold">Name</th>
                        <th class="px-2 py-1.5 text-center font-bold">Given</th>
                        <th class="px-2 py-1.5 text-center font-bold">Surname</th>
                        <th class="px-2 py-1.5 text-center font-bold">PP No</th>
                        <th class="px-2 py-1.5 text-center font-bold">Ticket No.</th>
                        <th class="px-2 py-1.5 text-center font-bold">Seat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    ${rows.map((r, i) => `<tr class="hover:bg-gray-50 text-gray-800">
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 font-medium" onclick="atBCopyCell('${_e(String(r.name))}')">${_e(String(r.name))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 text-center" onclick="atBCopyCell('${_e(String(r.given))}')">${_e(String(r.given))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 text-center" onclick="atBCopyCell('${_e(String(r.surname))}')">${_e(String(r.surname))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 text-center font-mono" onclick="atBCopyCell('${_e(String(r.ppNo))}')">${_e(String(r.ppNo))}</td>
                            <td class="px-1 py-1">
                                <input data-conf-pax-field="ticket_number" data-conf-pax-idx="${i}"
                                    data-conf-pax-traveler="${_e(r.traveler_sys_id ?? '')}" data-conf-pax-name="${_e(String(r.name))}"
                                    value="${_e(String(r.ticket_number))}" placeholder="—"
                                    class="w-full px-1.5 py-1 border border-gray-200 rounded text-[11px] font-mono text-center focus:outline-none focus:border-indigo-400">
                            </td>
                            <td class="px-1 py-1">
                                <input data-conf-pax-field="seat" data-conf-pax-idx="${i}"
                                    data-conf-pax-traveler="${_e(r.traveler_sys_id ?? '')}" data-conf-pax-name="${_e(String(r.name))}"
                                    value="${_e(String(r.seat))}" placeholder="—"
                                    class="w-full px-1.5 py-1 border border-gray-200 rounded text-[11px] font-mono text-center focus:outline-none focus:border-indigo-400">
                            </td>
                        </tr>`).join('')}
                </tbody>
            </table>
        </div>`;
        el.dataset.rows = JSON.stringify(rows.map(r => ({ traveler_sys_id: r.traveler_sys_id, name: r.name })));
    } catch(e) {
        el.innerHTML = '<p class="text-red-300 text-xs text-center">Load failed</p>';
    }
}

// Reads the current ticket_number/seat inputs in the travelers table back
// into a passengers[] array and saves it via update_confirmation.
window.atSaveConfPassengers = async function(confSysId) {
    const el = document.getElementById(`at-conf-travelers-${confSysId}`);
    if (!el) return;
    const inputs = Array.from(el.querySelectorAll('input[data-conf-pax-field]'));
    const byIdx = {};
    for (const inp of inputs) {
        const idx = inp.dataset.confPaxIdx;
        byIdx[idx] = byIdx[idx] || { traveler_sys_id: inp.dataset.confPaxTraveler || null, name: inp.dataset.confPaxName || '' };
        byIdx[idx][inp.dataset.confPaxField] = inp.value.trim();
    }
    const passengers = Object.keys(byIdx).sort((a,b)=>+a-+b).map(k => ({
        traveler_sys_id: byIdx[k].traveler_sys_id || null,
        name: byIdx[k].name,
        ticket_number: byIdx[k].ticket_number ?? '',
        seat: byIdx[k].seat ?? '',
    }));
    try {
        const json = await window._atApi({ action:'update_confirmation', conf_sys_id:confSysId, passengers });
        if (json.status === 'success') {
            atT('success', 'Ticket no. / seat saved');
            await window._atReload();
            const c = (window._at.data?.at_confirmations ?? []).find(x => x.sys_id === confSysId);
            if (c) _loadConfTravelers(confSysId);
        } else atT('error', json.message ?? 'Failed');
    } catch { atT('error', 'Network error'); }
};

// Uploads a confirm-file to the dedicated narrow extractor (extract_conf_tickets)
// which returns { passengers:[{name,ticket_number,seat}], ... } already matched
// against the confirmation's existing passengers[] server-side (see
// endpoints.php's matching rule: one ticket number for all vs 1:1 by order).
window.atConfExtractTickets = async function(input, confSysId) {
    const file = input.files?.[0];
    if (!file) return;
    const prog = document.getElementById(`at-conf-extract-prog-${confSysId}`);
    prog?.classList.remove('hidden');
    const fd = new FormData();
    fd.append('action', 'extract_conf_tickets');
    fd.append('conf_sys_id', confSysId);
    fd.append('work_sys_id', window._at.cfg.workSysId);
    fd.append('file', file);
    try {
        const res  = await fetch(window._at.cfg.api.airTickets, { method:'POST', body:fd });
        const json = await res.json();
        if (json.status === 'success') {
            atT('success', json.extracted ? 'Ticket no. / seat extracted' : 'Uploaded (nothing recognized)');
            await window._atReload();
            _loadConfTravelers(confSysId);
        } else atT('error', json.message ?? 'Extraction failed');
    } catch { atT('error', 'Upload failed'); }
    prog?.classList.add('hidden');
    input.value = '';
};

// ── Conf file pending state ────────────────────────────────────
window._at.confPending = {}; // confSysId → File[]

window._confAddFiles = function _confAddFiles(confSysId, files) {
    if (!window._at.confPending[confSysId]) window._at.confPending[confSysId] = [];
    for (const f of files) window._at.confPending[confSysId].push(f);
    _confRenderPending(confSysId);
}

window._confRenderPending = function _confRenderPending(confSysId) {
    const wrap = document.getElementById(`at-conf-pending-${confSysId}`);
    const btn  = document.getElementById(`at-conf-upload-btn-${confSysId}`);
    const files = window._at.confPending[confSysId] ?? [];
    if (!wrap) return;
    if (!files.length) {
        wrap.innerHTML = '';
        btn?.classList.add('hidden');
        return;
    }
    btn?.classList.remove('hidden');
    wrap.innerHTML = files.map((f, i) => {
        const icon = f.type.startsWith('image/') ? 'fa-image text-blue-400'
                   : f.type === 'application/pdf' ? 'fa-file-pdf text-red-400'
                   : 'fa-paperclip text-gray-400';
        const kb = (f.size / 1024).toFixed(0);
        return `<span class="inline-flex items-center gap-1 bg-indigo-50 text-indigo-700 rounded-full px-2 py-0.5 text-[11px] font-medium">
            <i class="fas ${icon} text-[10px]"></i>
            <span class="max-w-[100px] truncate" title="${_e(f.name)}">${_e(f.name)}</span>
            <span class="text-indigo-400">${kb}k</span>
            <button onclick="_confRemovePending('${confSysId}',${i})"
                class="text-red-400 hover:text-red-600 ml-0.5"><i class="fas fa-times text-[9px]"></i></button>
        </span>`;
    }).join('');
}

window._confRemovePending = function(confSysId, idx) {
    if (window._at.confPending[confSysId]) window._at.confPending[confSysId].splice(idx, 1);
    _confRenderPending(confSysId);
};

window.atConfBrowse = function(input, confSysId) {
    if (!input.files.length) return;
    _confAddFiles(confSysId, Array.from(input.files));
    input.value = '';
};

window.atConfDrop = function(e, confSysId) {
    if (!e.dataTransfer.files.length) return;
    _confAddFiles(confSysId, Array.from(e.dataTransfer.files));
};

window.atConfPaste = function(e, confSysId) {
    const items = e.clipboardData?.items ?? [];
    for (const item of items) {
        if (item.type.startsWith('image/')) {
            e.preventDefault();
            const file = item.getAsFile();
            _confAddFiles(confSysId, [file]);
            break;
        }
    }
};

window.atConfUploadPending = async function(confSysId) {
    const files = window._at.confPending[confSysId] ?? [];
    if (!files.length) return;

    const prog     = document.getElementById(`at-conf-uprog-${confSysId}`);
    const progText = document.getElementById(`at-conf-uprog-text-${confSysId}`);
    const btn      = document.getElementById(`at-conf-upload-btn-${confSysId}`);
    if (prog) prog.classList.remove('hidden');
    if (btn)  btn.disabled = true;

    let uploaded = 0;
    for (const file of files) {
        if (progText) progText.textContent = `Uploading ${file.name}… (${++uploaded}/${files.length})`;
        const fd = new FormData();
        fd.append('action', 'upload_conf_file');
        fd.append('conf_sys_id', confSysId);
        fd.append('work_sys_id', window._at.cfg.workSysId);
        fd.append('file', file);
        try {
            const res  = await fetch(window._at.cfg.api.airTickets, {method:'POST', body:fd});
            const json = await res.json();
            if (json.status !== 'success') {
                atT('error', `${file.name}: ${json.message ?? 'Failed'}`);
            } else if (json.ai_error) {
                console.warn('AI extract failed:', json.ai_error);
            }
        } catch { atT('error', `${file.name}: Upload failed`); }
    }

    window._at.confPending[confSysId] = [];
    if (prog) prog.classList.add('hidden');
    if (btn)  btn.disabled = false;
    atT('success', `${files.length} file${files.length>1?'s':''} uploaded`);
    await window._atReload();
    // conf re-render
    const updatedConf = (window._at.data?.at_confirmations ?? []).find(c => c.sys_id === confSysId);
    if (updatedConf) {
        const b = (window._at.data?.at_bookings ?? []).find(bk => bk.sys_id === updatedConf.booking_sys_id);
        _renderConfDetail(updatedConf, b ?? null);
        _loadConfTravelers(confSysId);
    }
};

// ── Drag & drop (old handler kept for compat) ──────────────────
window.atConfFileDrop = window.atConfDrop;

// ── Delete conf file ────────────────────────────────────────────
window.atDeleteConfFile = async function(confSysId, fileIndex, fileName) {
    if (!confirm(`Delete "${fileName}"?`)) return;
    try {
        const json = await window._atApi({ action:'delete_conf_file', conf_sys_id:confSysId, file_index:fileIndex });
        if (json.status === 'success') {
            atT('success', 'File deleted');
            await window._atReload();
            const c = (window._at.data?.at_confirmations ?? []).find(x => x.sys_id === confSysId);
            const b = (window._at.data?.at_bookings ?? []).find(bk => bk.sys_id === c?.booking_sys_id);
            if (c) { _renderConfDetail(c, b ?? null); _loadConfTravelers(confSysId); }
        } else { atT('error', json.message ?? 'Delete failed'); }
    } catch { atT('error', 'Network error'); }
};

// ── View conf files formatted (task-air.php style) ─────────────
window.atViewConfFiles = function(confSysId) {
    const c = (window._at.data?.at_confirmations ?? []).find(x => x.sys_id === confSysId);
    if (!c) return;
    const files = c.files_json ?? [];
    if (!files.length) return;
    // নতুন window এ open করি
    const url = `task-air.php?task_sys_id=${encodeURIComponent(window._at.cfg.workSysId)}&conf_sys_id=${encodeURIComponent(confSysId)}`;
    window.open(url, '_blank');
};

window.atConfirmFromBooking = async function(bSysId) {
    if (!confirm('Send this booking to Confirmation?')) return;
    try {
        const json = await window._atApi({ action:'add_to_confirmation', booking_sys_id: bSysId });
        if (json.status === 'success') {
            atT('success', 'Sent to Confirmation!');
            await window._atReload();
            const btn = document.querySelector('.at-tab[data-tab="confirmation"]');
            if (btn) window._atSwitchTab('confirmation', btn);
        } else atT('error', json.message ?? 'Failed');
    } catch { atT('error', 'Network error'); }
};

window.atUpdateConfStatus = async function(confId, status) {
    if (status === 'pending') {
        const hasTask = (window._at.data?.confirmed_tasks ?? []).some(t => t.confirmation_sys_id === confId);
        if (hasTask) {
            atT('error', 'Cannot revert — a task has already been created');
            return;
        }
    }
    try {
        const json = await window._atApi({ action:'update_confirmation_status', conf_sys_id: confId, status });
        if (json.status==='success') { atT('success','Status updated'); await window._atReload(); _renderConfirmation(); }
        else atT('error', json.message);
    } catch { atT('error','Network error'); }
};

window.atConfirmAndCreateTask = function(confId) {
    const c = (window._at.data?.at_confirmations??[]).find(x=>x.sys_id===confId);
    const bookings = window._at.data?.at_bookings ?? [];
    const b = bookings.find(x=>x.sys_id===c?.booking_sys_id);
    _openConfirmTaskModal(confId, b);
};

// ── Confirm & Create Task modal — collects vendor/own-account payment + note
// before creating the task, so the vendor payment financial entry is filled
// in at the exact moment the task is created (not left for later).
function _openConfirmTaskModal(confId, booking) {
    const old = document.getElementById('atConfirmTaskModal');
    if (old) old.remove();

    // Rich purpose: Client | Airline | Route | PNR | File summary
    // (Ticket numbers aren't included — they don't exist yet at Booking
    // stage; they only appear once Confirmation records actual issued
    // tickets.)
    const _clientName  = window._at.cfg?.clientName ?? '';
    const _airline     = booking?.airline ?? '';
    const _pnr         = booking?.pnr     ?? '';
    const _route       = (booking?.segments_json ?? []).map(s => s.route).filter(Boolean).join(' / ');
    const _filesSummary= (booking?.files_json ?? []).length
        ? `[${booking.files_json.length} file(s)]` : '';

    const purposeParts = [
        _airline                    && `Airline: ${_airline}`,
        _clientName                 && `Client: ${_clientName}`,
        _route                      && `Route: ${_route}`,
        _pnr                        && `PNR: ${_pnr}`,
        _filesSummary,
    ].filter(Boolean);

    const suggestedPurpose = purposeParts.length
        ? `Air Ticket — ${purposeParts.join(' | ')}`
        : 'Air Ticket Payment';
    // Vendor payment must be the Net fare (vendor's cost), never the client
    // Payable/total_payable — total_payable already carries the client's
    // sale-side amount (and markup on top of it in the Client Pricing
    // section below). Using it here was double-counting the same money
    // as both the vendor payment AND the client sale entry.
    // GDS bookings store a dedicated net_fare (gross - commission + govt tax
    // + IATA charge). SOTO bookings have no separate net/payable split —
    // their total_payable already IS the vendor cost, with markup applied
    // only in the Client Pricing section — so total_payable stays correct
    // there.
    const suggestedAmount = booking?.type === 'soto'
        ? (booking?.total_payable ?? '')
        : (booking?.net_fare ?? booking?.total_payable ?? '');

    // ── Client pricing rows (vendor payable + markup = client sale price)
    // Accounting: Sale entry → type='debit', client_id (store.php handles Sales + AR)
    // No transaction_mode needed for client — it's a receivable, not a cash movement
    const bookingType = booking?.type ?? 'gds';
    const markupPct   = +(booking?.markup_pct ?? 0);
    const applyMarkup = (v) => markupPct > 0 ? Math.round(+(v||0) * (1 + markupPct / 100)) : +(v||0);

    let clientRows = [];
    if (bookingType === 'gds' && booking?.pricing_json?.length) {
        booking.pricing_json.forEach(f => {
            const typeLabel = f.type === 'ADT' ? 'Adult' : f.type === 'CHD' ? 'Child' : f.type === 'INF' ? 'Infant' : (f.type ?? '');
            const pax       = +(f.pax ?? 1);
            const payable   = +(f.payable ?? 0);
            const clientAmt = applyMarkup(payable);
            if (pax > 0 && clientAmt > 0) clientRows.push({ label: typeLabel, pax, perPax: clientAmt, total: clientAmt * pax });
        });
    } else if (bookingType === 'soto' && booking?.form_data) {
        const fd = booking.form_data;
        const firstP    = (fd.prices ?? [])[0] ?? {};
        const convRate  = +(fd.conversion_rate ?? 1) || 1;
        const toBdt     = (v) => fd.currency === 'BDT' ? +(v||0) : Math.round(+(v||0) * convRate);
        const paxAdult  = +(fd.pax_adult  ?? 0);
        const paxChild  = +(fd.pax_child  ?? 0);
        const paxInfant = +(fd.pax_infant ?? 0);
        const pa = applyMarkup(toBdt(firstP.adult));
        const pc = applyMarkup(toBdt(firstP.child));
        const pi = applyMarkup(toBdt(firstP.infant));
        if (paxAdult  > 0 && pa > 0) clientRows.push({ label: 'Adult',  pax: paxAdult,  perPax: pa, total: pa * paxAdult  });
        if (paxChild  > 0 && pc > 0) clientRows.push({ label: 'Child',  pax: paxChild,  perPax: pc, total: pc * paxChild  });
        if (paxInfant > 0 && pi > 0) clientRows.push({ label: 'Infant', pax: paxInfant, perPax: pi, total: pi * paxInfant });
    }
    const clientTotal = clientRows.reduce((s, r) => s + r.total, 0);

    const clientRowsHtml = clientRows.length ? `
    <div class="border border-emerald-100 rounded-xl p-3 bg-emerald-50">
        <div class="flex items-center justify-between mb-2">
            <label class="text-xs font-bold text-emerald-700 uppercase">Client Pricing (Sale Entry)</label>
            ${markupPct > 0
                ? `<span class="text-[10px] text-emerald-600 bg-emerald-100 px-2 py-0.5 rounded-full font-semibold">+${markupPct}% markup</span>`
                : `<span class="text-[10px] text-gray-400">Markup not set — same as vendor payable</span>`}
        </div>
        <table class="w-full text-xs mb-2">
            <thead><tr class="text-[10px] text-emerald-600 uppercase">
                <th class="text-left pb-1">Type</th>
                <th class="text-center pb-1">Pax</th>
                <th class="text-right pb-1">Per Pax</th>
                <th class="text-right pb-1">Total</th>
            </tr></thead>
            <tbody>
                ${clientRows.map(r => `<tr class="border-t border-emerald-100">
                    <td class="py-1 font-medium text-gray-700">${_e(r.label)}</td>
                    <td class="py-1 text-center text-gray-500">${r.pax}</td>
                    <td class="py-1 text-right text-gray-600">৳ ${_fmtN(r.perPax)}</td>
                    <td class="py-1 text-right font-bold text-emerald-700">৳ ${_fmtN(r.total)}</td>
                </tr>`).join('')}
            </tbody>
            <tfoot><tr class="border-t-2 border-emerald-200">
                <td colspan="3" class="pt-1 text-right font-bold text-emerald-700 text-xs">Client Total:</td>
                <td class="pt-1 text-right font-bold text-emerald-700">৳ ${_fmtN(clientTotal)}</td>
            </tr></tfoot>
        </table>
        <p class="text-[10px] text-emerald-600 mb-1.5">Task create হলে এই amounts Sale entry হিসেবে client-এর Accounts Receivable-এ যাবে।</p>
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" id="atctIncludeClientEntry" checked class="w-3.5 h-3.5 accent-emerald-600">
            <span class="text-xs font-semibold text-emerald-700">Include Client Sale Entry (৳ ${_fmtN(clientTotal)})</span>
        </label>
    </div>` : '';

    window._atctClientRows  = clientRows;
    window._atctClientTotal = clientTotal;

    const modal = document.createElement('div');
    modal.id = 'atConfirmTaskModal';
    modal.className = 'fixed inset-0 z-[80] flex items-center justify-center p-4';
    modal.style.background = 'rgba(0,0,0,.45)';
    modal.innerHTML = `
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between p-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-check-circle mr-2 text-indigo-500"></i>Confirm & Create Task</h3>
            <button onclick="document.getElementById('atConfirmTaskModal').remove()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4 space-y-3">
            <p class="text-xs text-gray-400">Task তৈরির সাথে সাথে vendor payment ও client sale entry রেকর্ড হয়ে যাবে। চাইলে স্কিপ করতে পারেন।</p>

            ${clientRowsHtml}

            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Vendor</label>
                <div class="relative" id="atctVendorWrap">
                    <input id="atctVendorSearch" placeholder="Search for a vendor…" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400" autocomplete="off"
                        oninput="_atctFilterList('vendor', this.value)" onfocus="_atctFilterList('vendor', this.value)">
                    <ul id="atctVendorDrop" class="absolute w-full bg-white border border-gray-200 rounded-lg mt-1 max-h-44 overflow-auto shadow-xl hidden z-50"></ul>
                </div>
                <input type="hidden" id="atctVendorId">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1.5">Transaction Type</label>
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex items-center justify-center gap-1.5 p-2 border-2 border-emerald-500 bg-emerald-50 text-emerald-700 rounded-lg cursor-pointer text-xs font-semibold" id="atctModeRealtimeLbl">
                        <input type="radio" name="atct_txn_mode" value="realtime" class="hidden" checked onchange="_atctToggleMode()"><i class="fa-solid fa-bolt"></i>Real-time</label>
                    <label class="flex items-center justify-center gap-1.5 p-2 border-2 border-gray-200 text-gray-500 rounded-lg cursor-pointer text-xs font-semibold" id="atctModeNonRealtimeLbl">
                        <input type="radio" name="atct_txn_mode" value="non_realtime" class="hidden" onchange="_atctToggleMode()"><i class="fa-solid fa-clock-rotate-left"></i>Non-real-time</label>
                </div>
            </div>
            <div id="atctAccountSection">
                <label class="block text-xs font-medium text-gray-700 mb-1">Own Account</label>
                <div class="relative" id="atctAccountWrap">
                    <input id="atctAccountSearch" placeholder="Search for an account…" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400" autocomplete="off"
                        oninput="_atctFilterList('account', this.value)" onfocus="_atctFilterList('account', this.value)">
                    <ul id="atctAccountDrop" class="absolute w-full bg-white border border-gray-200 rounded-lg mt-1 max-h-44 overflow-auto shadow-xl hidden z-50"></ul>
                </div>
                <input type="hidden" id="atctAccountId">
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Purpose</label>
                <textarea id="atctPurpose" rows="2" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">${_e(suggestedPurpose)}</textarea>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Note <span class="text-gray-300 font-normal">(optional)</span></label>
                <input id="atctNote" placeholder="Any notes…" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div><label class="block text-[10px] text-gray-500 mb-0.5">QTY</label><input type="number" step="0.01" min="0" id="atctQty" class="w-full px-2 py-2 border border-gray-200 rounded-lg text-xs focus:outline-none focus:border-indigo-400 atct-calc" placeholder="0"></div>
                <div><label class="block text-[10px] text-gray-500 mb-0.5">Rate</label><input type="number" step="0.01" min="0" id="atctRate" class="w-full px-2 py-2 border border-gray-200 rounded-lg text-xs focus:outline-none focus:border-indigo-400 atct-calc" placeholder="0.00"></div>
                <div><label class="block text-[10px] text-gray-500 mb-0.5">Amount ৳</label><input type="number" step="0.01" min="0" id="atctAmount" value="${_e(String(suggestedAmount))}" class="w-full px-2 py-2 border border-gray-200 rounded-lg text-xs focus:outline-none focus:border-indigo-400 atct-calc"></div>
            </div>

            <!-- AIT Section — only for realtime payment -->
            <div id="atctAitSection" class="border border-amber-100 rounded-xl p-3 bg-amber-50">
                <div class="flex items-center justify-between mb-2">
                    <label class="text-xs font-bold text-amber-700 uppercase"><i class="fas fa-receipt mr-1"></i>AIT (Advance Income Tax)</label>
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="atctAitEnabled" class="w-3.5 h-3.5 accent-amber-600" onchange="_atctToggleAit()">
                        <span class="text-xs font-semibold text-amber-700">Include AIT</span>
                    </label>
                </div>
                <div id="atctAitFields" class="hidden">
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-0.5">AIT % (Govt Rate)</label>
                            <input type="number" step="0.01" min="0" id="atctAitPct" value="0.3"
                                class="w-full px-2 py-2 border border-amber-200 rounded-lg text-xs focus:outline-none focus:border-amber-400"
                                oninput="_atctCalcAit()">
                        </div>
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-0.5">AIT Amount ৳</label>
                            <input type="number" step="0.01" min="0" id="atctAitAmount"
                                class="w-full px-2 py-2 border border-amber-200 rounded-lg text-xs focus:outline-none focus:border-amber-400 bg-amber-50 font-semibold"
                                readonly>
                        </div>
                    </div>
                    <p class="text-[10px] text-amber-600 mt-1.5">
                        <i class="fas fa-info-circle mr-1"></i>
                        AIT = Gross Fare × AIT% — AIT Recoverable account এ আলাদা entry হবে (vendor tagged)
                    </p>
                </div>
            </div>

            <div class="flex gap-2 pt-1">
                <button onclick="_atctSkipAndCreate('${_e(confId)}')" class="flex-1 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-lg text-xs font-semibold transition">Skip Payment</button>
                <button onclick="_atctConfirmWithPayment('${_e(confId)}')" class="flex-1 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold transition">
                    <i class="fas fa-check mr-1.5"></i>Confirm & Pay
                </button>
            </div>
        </div>
    </div>`;
    document.body.appendChild(modal);
    _atctSetupQtyRateCalc();
    _atctLoadVendorsAccounts();
}

function _atctToggleMode() {
    const isRealtime = document.querySelector('input[name="atct_txn_mode"]:checked')?.value === 'realtime';
    document.getElementById('atctAccountSection').classList.toggle('hidden', !isRealtime);
    document.getElementById('atctModeRealtimeLbl').className    = 'flex items-center justify-center gap-1.5 p-2 border-2 rounded-lg cursor-pointer text-xs font-semibold ' + (isRealtime ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-gray-200 text-gray-500');
    document.getElementById('atctModeNonRealtimeLbl').className = 'flex items-center justify-center gap-1.5 p-2 border-2 rounded-lg cursor-pointer text-xs font-semibold ' + (!isRealtime ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-gray-200 text-gray-500');
    // AIT শুধু realtime payment এ
    const aitSection = document.getElementById('atctAitSection');
    if (aitSection) aitSection.classList.toggle('hidden', !isRealtime);
    if (!isRealtime) {
        const aitCb = document.getElementById('atctAitEnabled');
        if (aitCb) { aitCb.checked = false; _atctToggleAit(); }
    }
}

let _atctVendors = [], _atctAccounts = [];

async function _atctLoadVendorsAccounts() {
    try {
        const [vRes, aRes] = await Promise.all([fetch(window._at.cfg.api.allVendors), fetch(window._at.cfg.api.allAccounts)]);
        const vJson = await vRes.json(), aJson = await aRes.json();
        _atctVendors  = vJson.vendors  ?? [];
        _atctAccounts = aJson.accounts ?? [];
        if (!_atctVendors.length) document.getElementById('atctVendorSearch').placeholder = 'কোনো vendor পাওয়া যায়নি';
        if (!_atctAccounts.length) document.getElementById('atctAccountSearch').placeholder = 'কোনো account পাওয়া যায়নি';
    } catch(e) {
        console.error('Vendor/Account load failed:', e);
        atT('error', 'Vendor/Account list load failed: ' + e.message);
        document.getElementById('atctVendorSearch').placeholder = 'Load failed — console দেখুন';
    }
}

function _atctFilterList(kind, q) {
    const isVendor = kind === 'vendor';
    const dd = document.getElementById(isVendor ? 'atctVendorDrop' : 'atctAccountDrop');
    const source = isVendor ? _atctVendors : _atctAccounts;
    const nameKey = isVendor ? 'name' : 'acc_name';
    const v = q.toLowerCase().trim();
    const list = v ? source.filter(x => (x[nameKey]||'').toLowerCase().includes(v)) : source.slice(0, 15);
    if (!list.length) {
        dd.innerHTML = `<li class="px-4 py-3 text-center text-gray-400 text-xs">কিছু পাওয়া যায়নি</li>`;
        dd.classList.remove('hidden');
        return;
    }
    dd.innerHTML = list.map(x => `
        <li class="px-3 py-2 cursor-pointer hover:bg-indigo-50 border-b last:border-b-0 text-sm text-gray-800"
            onclick="_atctSelectItem('${kind}','${x.sys_id}','${_e(x[nameKey]||x.sys_id).replace(/'/g,"\\'")}')">
            ${_e(x[nameKey] ?? x.sys_id)}
        </li>`).join('');
    dd.classList.remove('hidden');
}

function _atctSelectItem(kind, sysId, name) {
    const isVendor = kind === 'vendor';
    document.getElementById(isVendor ? 'atctVendorSearch' : 'atctAccountSearch').value = name;
    document.getElementById(isVendor ? 'atctVendorId'     : 'atctAccountId').value     = sysId;
    document.getElementById(isVendor ? 'atctVendorDrop'   : 'atctAccountDrop').classList.add('hidden');
}

document.addEventListener('click', e => {
    ['atctVendorWrap', 'atctAccountWrap'].forEach(wrapId => {
        const wrap = document.getElementById(wrapId);
        if (wrap && !wrap.contains(e.target)) {
            document.getElementById(wrapId === 'atctVendorWrap' ? 'atctVendorDrop' : 'atctAccountDrop')?.classList.add('hidden');
        }
    });
});

window._atctToggleAit = function() {
    const enabled = document.getElementById('atctAitEnabled')?.checked;
    document.getElementById('atctAitFields').classList.toggle('hidden', !enabled);
    if (enabled) _atctCalcAit();
};

window._atctCalcAit = function() {
    const amount = parseFloat(document.getElementById('atctAmount')?.value) || 0;
    const pct    = parseFloat(document.getElementById('atctAitPct')?.value)  || 0.3;
    // AIT calculated on base fare — approximation: amount × pct%
    const ait = Math.round(amount * (pct / 100) * 100) / 100;
    const el  = document.getElementById('atctAitAmount');
    if (el) el.value = ait;
};

// Auto-recalc AIT when amount changes
document.addEventListener('input', function(e) {
    if (e.target?.id === 'atctAmount') {
        if (document.getElementById('atctAitEnabled')?.checked) _atctCalcAit();
    }
});

async function _atctSkipAndCreate(confId) {
    document.getElementById('atConfirmTaskModal')?.remove();
    await _atctDoConfirm(confId, null, false);
}

async function _atctConfirmWithPayment(confId) {
    const txnMode = document.querySelector('input[name="atct_txn_mode"]:checked')?.value; // 'realtime' | 'non_realtime'
    const amount = parseFloat(document.getElementById('atctAmount').value);
    const qtyRate = _atctBuildQtyRate('atctQty', 'atctRate');
    const purpose = document.getElementById('atctPurpose').value.trim();
    const note = document.getElementById('atctNote').value.trim();
    const vendorId = document.getElementById('atctVendorId').value;
    const accountId = document.getElementById('atctAccountId').value;

    if (amount && amount > 0) {
        if (!purpose) { atT('error', 'Purpose দিন'); return; }
        if (!vendorId) { atT('error', 'একটা Vendor সিলেক্ট করুন'); return; }
        if (txnMode === 'realtime' && !accountId) { atT('error', 'Real-time payment-এর জন্য একটা Account সিলেক্ট করুন'); return; }
    }

    // Read all values BEFORE removing the modal — the elements won't exist after remove()
    const aitEnabled = document.getElementById('atctAitEnabled')?.checked ?? false;
    const aitAmount  = aitEnabled ? (parseFloat(document.getElementById('atctAitAmount')?.value) || 0) : 0;
    const aitPct     = aitEnabled ? (parseFloat(document.getElementById('atctAitPct')?.value)    || 0.3) : 0;
    const includeClient = document.getElementById('atctIncludeClientEntry')?.checked ?? true;
    const payment = (amount && amount > 0) ? {
        amount, qtyRate, purpose, note, txnMode, vendorId,
        accountId: txnMode === 'realtime' ? accountId : null,
        aitAmount, aitPct,
    } : null;

    document.getElementById('atConfirmTaskModal')?.remove();
    await _atctDoConfirm(confId, payment, includeClient);
}

// Matches show-tasks.php's _finBuildQtyRate helper exactly, so the JSON
// shape store.php expects is identical regardless of which form built it.
function _atctBuildQtyRate(qtyId, rateId) {
    const qty = parseFloat(document.getElementById(qtyId)?.value) || null;
    const rate = parseFloat(document.getElementById(rateId)?.value) || null;
    if (!qty && !rate) return null;
    return JSON.stringify({ qty: qty||0, rate: rate||0 });
}

// Matches show-tasks.php's _finSetupCalc helper exactly — any two of
// QTY/Rate/Amount fill the third.
function _atctSetupQtyRateCalc() {
    const q = document.getElementById('atctQty'), r = document.getElementById('atctRate'), a = document.getElementById('atctAmount');
    if (!q || !r || !a) return;
    let lastEdited = null;
    function calc() {
        const qty = parseFloat(q.value) || null, rate = parseFloat(r.value) || null, amt = parseFloat(a.value) || null;
        if (lastEdited !== 'amount' && qty && rate) a.value = (qty*rate).toFixed(2);
        else if (lastEdited !== 'rate' && qty && amt) r.value = (amt/qty).toFixed(2);
        else if (lastEdited !== 'qty' && rate && amt) q.value = (amt/rate).toFixed(2);
    }
    q.addEventListener('input', () => { lastEdited='qty'; calc(); });
    r.addEventListener('input', () => { lastEdited='rate'; calc(); });
    a.addEventListener('input', () => { lastEdited='amount'; calc(); });
}

async function _atctDoConfirm(confId, payment, includeClient = false) {
    if (!confirm('Confirm this booking and create a task?')) return;
    try {
        const json = await window._atApi({ action:'confirm_and_create_task', conf_sys_id: confId });
        if (json.status === 'success') {
            atT('success', json.auto_task_id ? `Confirmed! Task: ${json.auto_task_id}` : 'Confirmed!');

            // Auto-create the vendor payment financial entry, scoped to the new task
            if (payment && json.task_created && json.auto_task_id) {
                try {
                    // Use v2 store for proper double-entry
                    const v2Api = window._at.cfg.api.saveFinancial.replace(
                        'financial_entries/store.php',
                        'financial_entries_v2/store.php'
                    );
                    const feRes = await fetch(v2Api, {
                        method: 'POST', headers: {'Content-Type':'application/json'},
                        body: JSON.stringify({
                            type:             'credit',
                            amount:           payment.amount,
                            qty_rate:         payment.qtyRate,
                            purpose:          payment.purpose,
                            vendor_id:        payment.vendorId,
                            transaction_mode: payment.txnMode,
                            account_id:       payment.accountId,
                            work_id:          json.work_sys_id,
                            task_id:          json.auto_task_id,
                            date:             new Date().toISOString().slice(0,10),
                            ref:              payment.note || undefined,
                        }),
                    });
                    const feJson = await feRes.json();
                    if (!feJson.success) atT('error', 'Task created, but vendor payment failed: ' + (feJson.message??''));

                    // ── AIT Recoverable entry ─────────────────────────────
                    // If AIT enabled, insert a separate debit entry to AIT Recoverable
                    // linked to the same vendor
                    if (feJson.success && payment.aitAmount && payment.aitAmount > 0) {
                        try {
                            // AIT entry — v2 store with account_head override + non_realtime
                            const aitRes = await fetch(v2Api, {
                                method: 'POST',
                                headers: {'Content-Type':'application/json'},
                                body: JSON.stringify({
                                    type:             'credit',
                                    amount:           payment.aitAmount,
                                    purpose:          `AIT ${payment.aitPct}% — ${payment.purpose}`,
                                    vendor_id:        payment.vendorId,
                                    transaction_mode: 'non_realtime',
                                    account_head:     'ait_recoverable',
                                    work_id:          json.work_sys_id  || window._at.cfg?.workSysId,
                                    task_id:          json.auto_task_id || null,
                                    date:             new Date().toISOString().slice(0,10),
                                    ref:              feJson.sys_id     || undefined,
                                }),
                            });
                            const aitJson = await aitRes.json();
                            if (!aitJson.success) {
                                atT('error', 'AIT entry failed: ' + (aitJson.message??''));
                            } else {
                                atT('info', `AIT ৳${payment.aitAmount} recorded to AIT Recoverable`);
                            }
                        } catch(e) { console.error('[AIT entry failed]', e); }
                    }
                } catch(e) { atT('error', 'Task created, but vendor payment request failed'); }
            }

            // ── Client sale entries (Adult / Child / Infant আলাদা rows)
            // Accounting: type='debit' + client_id → store.php এটাকে
            // Sales (revenue credit) + Accounts Receivable (debit) হিসেবে book করে।
            // transaction_mode লাগে না — cash move হচ্ছে না, শুধু AR বাড়ছে।
            const clientRows  = window._atctClientRows ?? [];
            const clientSysId = window._at.cfg.clientSysId ?? null;
            if (includeClient && json.task_created && json.auto_task_id && clientRows.length) {
                if (!clientSysId) {
                    console.warn('[atct] clientSysId not in cfg — client sale entries skipped. Pass ci.sys_id in initWorkAirTicketTab cfg.');
                } else {
                    for (const row of clientRows) {
                        try {
                            await fetch(window._at.cfg.api.saveFinancial, {
                                method: 'POST', headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({
                                    type:      'debit',      // Sale entry (AR বাড়বে)
                                    client_id: clientSysId,
                                    amount:    row.total,
                                    qty_rate:  JSON.stringify({ qty: row.pax, rate: row.perPax }),
                                    purpose:   `Air Ticket — ${row.label} × ${row.pax}`,
                                    work_id:   json.work_sys_id,
                                    task_id:   json.auto_task_id,
                                    date:      new Date().toISOString().slice(0, 10),
                                }),
                            });
                        } catch(e) { console.error('[Client sale entry failed]', row.label, e); }
                    }
                }
            }
            window._atctClientRows  = [];
            window._atctClientTotal = 0;

            await window._atReload();
            _renderConfirmation();
            if (typeof window.reloadConfirmedTasks === 'function') window.reloadConfirmedTasks();
        } else atT('error', json.message ?? 'Failed');
    } catch { atT('error','Network error'); }
}

window.atSaveConfDetails = async function(confId) {
    const tickets = (document.getElementById(`at-conf-tickets-${confId}`)?.value??'').split(',').map(t=>t.trim()).filter(Boolean);
    const note    = document.getElementById(`at-conf-note-${confId}`)?.value ?? '';
    const conf    = (window._at.data?.at_confirmations??[]).find(c=>c.sys_id===confId);
    try {
        const json = await window._atApi({ action:'update_confirmation', conf_sys_id:confId, ticket_nos:tickets, note, files_json:conf?.files_json??[] });
        if (json.status==='success') { atT('success','Saved!'); await window._atReload(); _renderConfirmation(); }
        else atT('error', json.message);
    } catch { atT('error','Network error'); }
};

window.atUploadConfFile = async function(input, confId) {
    if (!input.files.length) return;
    const prog = document.getElementById(`at-conf-uprog-${confId}`);
    prog?.classList.remove('hidden');
    const conf = (window._at.data?.at_confirmations??[]).find(c=>c.sys_id===confId);
    for (const file of input.files) {
        const fd = new FormData();
        fd.append('action','upload'); fd.append('task_sys_id',window._at.cfg.workSysId); fd.append('work_sys_id',window._at.cfg.workSysId); fd.append('file', file);
        try {
            const res  = await fetch(window._at.cfg.api.notes, { method:'POST', body:fd });
            const json = await res.json();
            if (json.status==='success') {
                const files = [...(conf?.files_json??[])];
                const newFile = { name:file.name, path:json.file_url, type:json.note_type, uploaded_at:new Date().toLocaleString() };
                if (json.note_type === 'image') {
                    try {
                        // Try to extract text from image
                    } catch {}
                }
                files.push(newFile);
                await window._atApi({ action:'update_confirmation', conf_sys_id:confId, ticket_nos:conf?.ticket_nos??[], note:conf?.note??'', files_json:files });
                await window._atReload();
            } else { atT('error', json.message); }
        } catch { atT('error','Upload failed'); }
    }
    prog?.classList.add('hidden');
    input.value = '';
    _renderConfirmation();
    if (window._at.activeConfId) {
        const c = (window._at.data?.at_confirmations??[]).find(x=>x.sys_id===window._at.activeConfId);
        const b = (window._at.data?.at_bookings??[]).find(x=>x.sys_id===c?.booking_sys_id);
        if (c) _renderConfDetail(c, b);
    }
};

window.atRemoveConf = async function(confId) {
    if (!confirm('Remove this confirmation entry?')) return;
    try {
        const json = await window._atApi({ action:'remove_confirmation', conf_sys_id:confId });
        if (json.status==='success') { atT('success','Removed'); await window._atReload(); window._at.activeConfId=null; _renderConfirmation(); }
        else atT('error', json.message);
    } catch { atT('error','Network error'); }
};

// ═══════════════════════════════════════════════════════════════
// TAB 5 — FINANCIAL
// ═══════════════════════════════════════════════════════════════
function _renderFinancial() {
    const panel = document.getElementById('at-panel-financial');
    panel.innerHTML = `
    <div class="grid grid-cols-3 gap-3 mb-5">
        <div class="rounded-xl p-4 text-center border-l-4 border-l-green-500 bg-white border border-gray-100 shadow-sm">
            <p class="text-xs text-gray-400 mb-1">Client Deposit</p>
            <p class="text-xl font-bold text-green-600" id="at-fe-credit">৳ 0</p>
        </div>
        <div class="rounded-xl p-4 text-center border-l-4 border-l-red-500 bg-white border border-gray-100 shadow-sm">
            <p class="text-xs text-gray-400 mb-1">Vendor Payment</p>
            <p class="text-xl font-bold text-red-500" id="at-fe-debit">৳ 0</p>
        </div>
        <div class="rounded-xl p-4 text-center border-l-4 border-l-indigo-500 bg-white border border-gray-100 shadow-sm">
            <p class="text-xs text-gray-400 mb-1">Net Balance</p>
            <p class="text-xl font-bold text-indigo-600" id="at-fe-balance">৳ 0</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
        <!-- Client Deposit -->
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-4 py-3 flex items-center justify-between">
                <div>
                    <h3 class="font-semibold text-white text-sm">Client Deposit</h3>
                    <p class="text-indigo-100 text-xs">Record client payments received</p>
                </div>
                <div class="w-10 h-10 bg-white/20 rounded-full flex items-center justify-center">
                    <i class="fas fa-arrow-down text-white"></i>
                </div>
            </div>
            <div class="p-4 space-y-3">
                <div>
                    <label class="text-xs font-semibold text-gray-600 block mb-1">Purpose</label>
                    <textarea id="at-fe-cl-purpose" rows="2" placeholder="e.g. Initial Payment, Final Payment"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm resize-none focus:outline-none focus:border-indigo-400"></textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-gray-600 block mb-1">Note</label>
                    <input id="at-fe-cl-note" placeholder="Optional note"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div class="bg-blue-50 border border-blue-100 rounded-xl p-3">
                    <p class="text-xs text-blue-600 font-medium mb-2"><i class="fas fa-calculator mr-1"></i>Any two → third auto-calculates</p>
                    <div class="grid grid-cols-3 gap-2">
                        <div><label class="text-[10px] text-blue-600 font-bold uppercase block mb-1">QTY</label>
                            <input type="number" step="0.01" min="0" id="at-fe-cl-qty" placeholder="0"
                                oninput="atFeCalc('cl')"
                                class="w-full px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:border-indigo-400"></div>
                        <div><label class="text-[10px] text-blue-600 font-bold uppercase block mb-1">Rate</label>
                            <input type="number" step="0.01" min="0" id="at-fe-cl-rate" placeholder="0.00"
                                oninput="atFeCalc('cl')"
                                class="w-full px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:border-indigo-400"></div>
                        <div><label class="text-[10px] text-blue-600 font-bold uppercase block mb-1">Amount ৳</label>
                            <input type="number" step="0.01" min="0" id="at-fe-cl-amount" placeholder="0.00"
                                oninput="atFeCalc('cl')"
                                class="w-full px-2 py-1.5 border border-green-300 rounded-lg text-xs focus:outline-none focus:border-green-500 bg-green-50 font-bold"></div>
                    </div>
                </div>
                <div>
                    <label class="text-xs font-semibold text-gray-600 block mb-1">Date</label>
                    <input type="date" id="at-fe-cl-date" value="${new Date().toISOString().split('T')[0]}"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button onclick="atAddFE('refund')"
                        class="py-2.5 bg-green-500 hover:bg-green-600 text-white rounded-lg text-xs font-bold transition">
                        <i class="fas fa-undo mr-1"></i>Refund
                    </button>
                    <button onclick="atAddFE('debit')"
                        class="py-2.5 bg-red-500 hover:bg-red-600 text-white rounded-lg text-xs font-bold transition">
                        <i class="fas fa-plus mr-1"></i>Debit
                    </button>
                </div>
            </div>
        </div>

        <!-- Vendor Payment -->
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="bg-gradient-to-r from-green-500 to-emerald-600 px-4 py-3 flex items-center justify-between">
                <div>
                    <h3 class="font-semibold text-white text-sm">Vendor Payment</h3>
                    <p class="text-green-100 text-xs">Record payments made to vendors</p>
                </div>
                <div class="w-10 h-10 bg-white/20 rounded-full flex items-center justify-center">
                    <i class="fas fa-arrow-up text-white"></i>
                </div>
            </div>
            <div class="p-4 space-y-3">
                <div>
                    <label class="text-xs font-semibold text-gray-600 block mb-1">Vendor / Account</label>
                    <input id="at-fe-vn-vendor" placeholder="Vendor name or account"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-green-400">
                </div>
                <div>
                    <label class="text-xs font-semibold text-gray-600 block mb-1">Purpose</label>
                    <textarea id="at-fe-vn-purpose" rows="2" placeholder="e.g. Air Ticket Payment, Hotel Booking"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm resize-none focus:outline-none focus:border-green-400"></textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-gray-600 block mb-1">Note</label>
                    <input id="at-fe-vn-note" placeholder="Optional note"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-green-400">
                </div>
                <div class="bg-green-50 border border-green-100 rounded-xl p-3">
                    <p class="text-xs text-green-600 font-medium mb-2"><i class="fas fa-calculator mr-1"></i>Any two → third auto-calculates</p>
                    <div class="grid grid-cols-3 gap-2">
                        <div><label class="text-[10px] text-green-600 font-bold uppercase block mb-1">QTY</label>
                            <input type="number" step="0.01" min="0" id="at-fe-vn-qty" placeholder="0"
                                oninput="atFeCalc('vn')"
                                class="w-full px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:border-green-400"></div>
                        <div><label class="text-[10px] text-green-600 font-bold uppercase block mb-1">Rate</label>
                            <input type="number" step="0.01" min="0" id="at-fe-vn-rate" placeholder="0.00"
                                oninput="atFeCalc('vn')"
                                class="w-full px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:border-green-400"></div>
                        <div><label class="text-[10px] text-green-600 font-bold uppercase block mb-1">Amount ৳</label>
                            <input type="number" step="0.01" min="0" id="at-fe-vn-amount" placeholder="0.00"
                                oninput="atFeCalc('vn')"
                                class="w-full px-2 py-1.5 border border-green-300 rounded-lg text-xs focus:outline-none focus:border-green-500 bg-green-50 font-bold"></div>
                    </div>
                </div>
                <div>
                    <label class="text-xs font-semibold text-gray-600 block mb-1">Date</label>
                    <input type="date" id="at-fe-vn-date" value="${new Date().toISOString().split('T')[0]}"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-green-400">
                </div>
                <button onclick="atAddFE('credit')"
                    class="w-full py-2.5 bg-gradient-to-r from-green-500 to-emerald-600 hover:from-green-600 hover:to-emerald-700 text-white rounded-lg text-xs font-bold transition">
                    <i class="fas fa-plus mr-1"></i>Add Credit (Vendor Payment)
                </button>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800 text-sm">Transaction History</h3>
            <button onclick="atLoadFE()" class="text-xs text-gray-400 hover:text-gray-600"><i class="fas fa-sync-alt mr-1"></i>Refresh</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="bg-gray-50 text-gray-500 text-[10px] uppercase">
                        <th class="px-4 py-2.5 text-left font-bold">Type</th>
                        <th class="px-4 py-2.5 text-left font-bold">Purpose / Vendor</th>
                        <th class="px-4 py-2.5 text-left font-bold">Date</th>
                        <th class="px-4 py-2.5 text-right font-bold">Amount</th>
                        <th class="px-4 py-2.5 text-center font-bold">Action</th>
                    </tr>
                </thead>
                <tbody id="at-fe-tbody">
                    <tr><td colspan="5" class="text-center py-8 text-gray-300"><i class="fas fa-spinner fa-spin text-lg"></i></td></tr>
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100 flex items-center justify-between bg-gray-50">
            <span class="text-xs text-gray-400">Running Balance</span>
            <span class="font-bold text-sm" id="at-fe-running">৳ 0</span>
        </div>
    </div>`;

    atLoadFE();
}

window.atFeCalc = function(pfx) {
    const qty  = +(document.getElementById(`at-fe-${pfx}-qty`)?.value  || 0);
    const rate = +(document.getElementById(`at-fe-${pfx}-rate`)?.value || 0);
    const amt  = +(document.getElementById(`at-fe-${pfx}-amount`)?.value || 0);
    const qEl  = document.getElementById(`at-fe-${pfx}-qty`);
    const rEl  = document.getElementById(`at-fe-${pfx}-rate`);
    const aEl  = document.getElementById(`at-fe-${pfx}-amount`);
    if (qty && rate && !amt) { if (aEl) aEl.value = (qty * rate).toFixed(2); }
    else if (qty && amt && !rate) { if (rEl) rEl.value = qty ? (amt / qty).toFixed(2) : ''; }
    else if (rate && amt && !qty) { if (qEl) qEl.value = rate ? (amt / rate).toFixed(2) : ''; }
};

window.atLoadFE = async function() {
    try {
        const res  = await fetch(`${window._at.cfg.api.taskFinEntries}?task_id=${encodeURIComponent(window._at.cfg.workSysId)}`);
        const json = await res.json();
        _renderFE(json.entries ?? json.data ?? []);
    } catch { _renderFE([]); }
};

function _renderFE(entries) {
    let credit=0, debit=0;
    entries.forEach(e => { if (e.type==='credit'||e.type==='refund') credit+=+e.amount; else debit+=+e.amount; });
    const balance = credit - debit;
    const cel=document.getElementById('at-fe-credit'), del=document.getElementById('at-fe-debit'), bel=document.getElementById('at-fe-balance'), rel=document.getElementById('at-fe-running');
    if (cel) cel.textContent='৳ '+_fmtN(credit);
    if (del) del.textContent='৳ '+_fmtN(debit);
    if (bel) { bel.textContent=(balance>=0?'৳ ':'-৳ ')+_fmtN(Math.abs(balance)); bel.style.color=balance>=0?'#4f46e5':'#dc2626'; }
    if (rel) { rel.textContent=(balance>=0?'৳ ':'-৳ ')+_fmtN(Math.abs(balance)); rel.style.color=balance>=0?'#059669':'#dc2626'; }

    const tbody=document.getElementById('at-fe-tbody');
    if (!tbody) return;
    if (!entries.length) { tbody.innerHTML=`<tr><td colspan="5" class="text-center py-8 text-gray-300 text-xs">No transactions yet</td></tr>`; return; }

    tbody.innerHTML = entries.map(e => {
        const isCredit = e.type==='credit'||e.type==='refund';
        const typeLabel = e.type==='debit'?'Debit':e.type==='credit'?'Credit':'Refund';
        const typeCls   = isCredit?'bg-green-100 text-green-700':'bg-red-100 text-red-700';
        const amtCls    = isCredit?'text-green-600 font-bold':'text-red-500 font-bold';
        const prefix    = isCredit?'+':'-';
        return `<tr class="border-b border-gray-50 hover:bg-gray-50 transition">
            <td class="px-4 py-3">
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold ${typeCls}">${typeLabel}</span>
            </td>
            <td class="px-4 py-3">
                <div class="font-medium text-gray-800">${_e(e.description??e.purpose??'—')}</div>
                ${e.note ? `<div class="text-[10px] text-gray-400">${_e(e.note)}</div>` : ''}
                ${e.vendor_name ? `<div class="text-[10px] text-gray-400"><i class="fas fa-building mr-1"></i>${_e(e.vendor_name)}</div>` : ''}
            </td>
            <td class="px-4 py-3 text-gray-500 whitespace-nowrap">${_e(e.entry_date??e.created_at??'')}</td>
            <td class="px-4 py-3 text-right ${amtCls}">${prefix}৳ ${_fmtN(+e.amount)}</td>
            <td class="px-4 py-3 text-center">
                <button onclick="atDeleteFE('${_e(e.sys_id)}')"
                    class="w-7 h-7 bg-gray-100 hover:bg-red-50 hover:text-red-500 text-gray-400 rounded-lg inline-flex items-center justify-center transition">
                    <i class="fas fa-trash-alt text-xs"></i>
                </button>
            </td>
        </tr>`;
    }).join('');
}

window.atAddFE = async function(type) {
    const isCl   = (type === 'debit' || type === 'refund');
    const pfx    = isCl ? 'cl' : 'vn';
    const amount = +(document.getElementById(`at-fe-${pfx}-amount`)?.value ?? 0);
    const desc   = document.getElementById(isCl?'at-fe-cl-purpose':'at-fe-vn-purpose')?.value.trim();
    const note   = document.getElementById(isCl?'at-fe-cl-note':'at-fe-vn-note')?.value.trim();
    const date   = document.getElementById(`at-fe-${pfx}-date`)?.value;
    const vendor = isCl ? null : document.getElementById('at-fe-vn-vendor')?.value.trim();
    const qty    = +(document.getElementById(`at-fe-${pfx}-qty`)?.value ?? 0) || null;
    const rate   = +(document.getElementById(`at-fe-${pfx}-rate`)?.value ?? 0) || null;

    if (!amount || amount <= 0) { atT('error','Amount must be > 0'); return; }
    try {
        const res  = await fetch(window._at.cfg.api.saveFinancial, {
            method:'POST', headers:{'Content-Type':'application/json'},
            body: JSON.stringify({ task_sys_id:window._at.cfg.workSysId, work_sys_id:window._at.cfg.workSysId, type, amount, description:desc, note, vendor_name:vendor, entry_date:date, qty, rate }),
        });
        const json = await res.json();
        if (json.status === 'success') {
            atT('success','Entry added!');
            [`at-fe-${pfx}-qty`,`at-fe-${pfx}-rate`,`at-fe-${pfx}-amount`].forEach(id => { const el=document.getElementById(id); if(el) el.value=''; });
            if(isCl) { document.getElementById('at-fe-cl-purpose').value=''; document.getElementById('at-fe-cl-note').value=''; }
            else      { document.getElementById('at-fe-vn-purpose').value=''; document.getElementById('at-fe-vn-note').value=''; document.getElementById('at-fe-vn-vendor').value=''; }
            atLoadFE();
        } else { atT('error', json.message); }
    } catch { atT('error','Network error'); }
};

window.atDeleteFE = async function(sysId) {
    if (!confirm('Delete this transaction?')) return;
    try {
        const res  = await fetch(window._at.cfg.api.saveFinancial, {
            method:'POST', headers:{'Content-Type':'application/json'},
            body: JSON.stringify({ action:'delete', sys_id:sysId }),
        });
        const json = await res.json();
        if (json.status==='success') { atT('success','Deleted'); atLoadFE(); }
        else atT('error', json.message);
    } catch { atT('error','Network error'); }
};