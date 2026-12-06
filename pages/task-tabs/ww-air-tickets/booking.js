/**
 * FILE PATH: /pages/task-tabs/ww-air-tickets/booking.js
 * Tab: Booking
 */

// ═══════════════════════════════════════════════════════════════
// TAB 3 — BOOKING
// ═══════════════════════════════════════════════════════════════
window._renderBooking = function _renderBooking() {
    const panel      = document.getElementById('at-panel-booking');
    const bookings   = window._at.data?.at_bookings   ?? [];
    const quotations = window._at.data?.at_quotations ?? [];

    panel.innerHTML = `
    <div class="flex gap-4">
        <!-- LEFT: All quotations as booking-phase list -->
        <div style="width:220px;flex-shrink:0;">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">Bookings</span>
                <button onclick="atNewBooking()"
                    class="flex items-center gap-1 px-2.5 py-1.5 bg-green-600 hover:bg-green-700 text-white rounded-lg text-xs font-semibold transition">
                    <i class="fas fa-plus text-xs"></i>New
                </button>
            </div>
            <div id="at-b-list" class="space-y-1.5">
                ${bookings.length
                    ? bookings.map(_bCard).join('')
                    : '<p class="text-xs text-gray-300 text-center py-4">No bookings yet.<br>Move from Quotation or create New.</p>'}
            </div>
            ${(() => {
                const quotations = window._at.data?.at_quotations ?? [];
                const latestPerBooking = {};
                bookings.forEach(b => {
                    const revisions = quotations.filter(q => q.source_booking === b.sys_id);
                    if (revisions.length) {
                        latestPerBooking[b.sys_id] = revisions[revisions.length - 1];
                    } else {
                        const orig = quotations.find(q => q.status === 'moved_to_booking' && !q.source_booking);
                        if (orig) latestPerBooking[b.sys_id] = orig;
                    }
                });
                const refs = Object.values(latestPerBooking);
                if (!refs.length) return '';
                return `<div class="mt-3 pt-3 border-t border-gray-100">
                    <p class="text-[10px] font-bold text-gray-400 uppercase mb-2">Latest Quotation Refs</p>
                    <div class="space-y-1">
                        ${refs.map(q => `
                        <div class="text-[10px] text-gray-400 flex items-center gap-1.5 py-1 border-b border-gray-50">
                            <span class="font-mono text-indigo-400">${_e(q.sys_id)}</span>
                            <span class="flex-1 truncate text-gray-300">${_e(q.airline||q.title||'')}</span>
                            <span class="text-[9px] font-bold ${q.source_booking?'text-blue-400':'text-green-500'}">${q.source_booking?'Rev':'Orig'}</span>
                        </div>`).join('')}
                    </div>
                </div>`;
            })()}
        </div>

        <!-- RIGHT: booking builder -->
        <div class="flex-1 min-w-0" id="at-b-builder">
            <div class="flex items-center justify-center h-40 text-gray-300 text-sm">
                <div class="text-center"><i class="fas fa-bookmark text-3xl mb-2 block opacity-30"></i>Select or create a booking</div>
            </div>
        </div>
    </div>`;

    _gdsInjectPanel(panel, '3');
}

window._bCard = function _bCard(b) {
    const sMap = { tentative:'at-pill-tentative', confirmed:'at-pill-confirmed', failed:'at-pill-failed', cancelled:'at-pill-cancelled' };
    const sDot = { tentative:'bg-yellow-400', confirmed:'bg-green-500', failed:'bg-red-400', cancelled:'bg-gray-400' };
    const route = (b.segments_json?.[0]?.route ?? b.form_data?.route ?? '')
                + (b.segments_json?.length > 1 ? ' +' + (b.segments_json.length - 1) : '');
    const typePill = b.type === 'soto'
        ? '<span class="at-pill at-pill-sent" style="font-size:.6rem">SOTO</span>'
        : '<span class="at-pill at-pill-draft" style="font-size:.6rem">GDS</span>';
    const isInConf = (window._at.data?.at_confirmations ?? []).some(c => c.booking_sys_id === b.sys_id && c.status !== 'failed' && c.status !== 'cancelled');
    return `<div class="at-q-card ${window._at.activeBSysId===b.sys_id?'active':''}" onclick="atSelectBooking('${_e(b.sys_id)}')">
        <div class="flex items-center justify-between mb-1">
            <div class="flex items-center gap-1.5">
                <div class="w-2 h-2 rounded-full ${sDot[b.status]??'bg-gray-400'} flex-shrink-0"></div>
                <span class="font-mono text-[10px] text-green-600">${_e(b.sys_id)}</span>
            </div>
            <div class="flex items-center gap-1">
                ${typePill}
                ${isInConf ? '<span class="text-[9px] bg-indigo-100 text-indigo-600 px-1.5 py-0.5 rounded font-bold">In Conf</span>' : ''}
            </div>
        </div>
        <div class="text-xs font-semibold text-gray-700 truncate">${_e(b.airline||b.title||'—')}</div>
        ${b.pnr ? `<div class="text-[11px] text-gray-400">PNR: ${_e(b.pnr)}</div>` : ''}
        <div class="text-[11px] text-gray-400 truncate">${_e(route)}</div>
        <div class="flex items-center justify-between mt-1">
            <span class="text-[11px] font-bold text-green-600">৳ ${_fmt(b.total_payable)}</span>
            <span class="at-pill ${sMap[b.status]??'at-pill-tentative'}" style="font-size:.6rem">${b.status}</span>
        </div>
        ${b.quotation_sys_id ? `<div class="text-[10px] text-gray-300 mt-0.5">From: ${_e(b.quotation_sys_id)}</div>` : ''}
    </div>`;
}

window.atNewBooking = function() {
    // ⚠️ activeQSysId ও reset করা হচ্ছে — নাহলে Quotation tab থেকে ফিরে
    // আসা leftover id-এর কারণে GDS ফর্মে দুটো delete button (atDeleteQ +
    // atDeleteB) একসাথে দেখা যাচ্ছিল, আর Save/Update label-ও ভুল হচ্ছিল।
    window._at.activeBSysId = null; window._at.activeQSysId = null;
    window._at.gdsSegments = []; window._at.gdsFares = [];
    window._at.sotoPrices = null;
    window._at.bExtraFields = {}; // baggage/cabin/duration/aircraft/terminal/meal/seat/airline_code/airline_ref
    window._at.bLinkedTravelers = []; // see _loadBookingTravelers — cleared so a new booking's client copy doesn't show the previous booking's passengers
    // Booking Copy / Client Verification files uploaded before Save Booking
    // is clicked — see _bAttachmentsHtml(null) and atBUploadNewFile() below.
    window._at.pendingBookingFiles = [];
    _renderBBuilder(null);
    _loadBookingTravelers();
};

window.atSelectBooking = function(sysId) {
    window._at.activeBSysId = sysId;
    window._at.activeQSysId = null; // same reason as atNewBooking()
    const b = (window._at.data?.at_bookings ?? []).find(x => x.sys_id === sysId);
    if (!b) return;
    document.querySelectorAll('#at-b-list .at-q-card').forEach(c => c.classList.remove('active'));
    event?.currentTarget?.classList.add('active');
    window._at.gdsSegments = b.segments_json ?? [];
    window._at.gdsFares    = b.pricing_json  ?? [];
    window._at.sotoPrices  = null; // পরের booking-এর নিজস্ব form_data.prices দিয়ে fresh init হোক
    // Load this booking's own saved baggage/cabin/duration/aircraft/terminal/
    // meal/seat/airline_code/airline_ref so a later re-save (e.g. after
    // Client Verification compare) doesn't blank them out.
    window._at.bExtraFields = {
        airline_code: b.airline_code ?? '', airline_ref: b.airline_ref ?? '',
        // Baggage is split into two numeric components (piece count and
        // weight in KG) rather than one free-text string, since a
        // booking copy may print either one alone or both together
        // (e.g. "2 PIECES" vs "30KG" vs "2 PIECES / 30KG") — the
        // renderer (booking-air-ticket.php) combines whichever of the
        // two is present into the confirmed display format at render
        // time, so nothing downstream needs to parse a combined string.
        baggage_pieces: b.baggage_pieces ?? 0, baggage_kg: b.baggage_kg ?? 0,
        cabin: b.cabin ?? '',
        duration: b.duration ?? '', aircraft: b.aircraft ?? '',
        departure_terminal: b.departure_terminal ?? '', arrival_terminal: b.arrival_terminal ?? '',
        meal: b.meal ?? '', seat: b.seat ?? '',
    };
    _renderBBuilder(b);
    if (b.type === 'gds' || !b.type) setTimeout(() => {
        // Quotation save এর সময় currency=BDT, conversion_rate=1 store হয়।
        // তাই pricing_json এর amounts already BDT।
        // _recalcAllFares চালালে fare-level f.gross_fare (original USD) × 1 = USD value
        // preview তে চলে আসে। তাই BDT already হলে শুধু RO + preview।
        const savedCurrency = (b.currency ?? 'BDT').toUpperCase();
        const savedRate     = +(b.conversion_rate ?? 1);
        const alreadyBdt    = savedCurrency === 'BDT' || savedRate === 1;

        if (alreadyBdt) {
            window._at.gdsFares.forEach((_, i) => _gdsUpdateRo('b', i));
            window._at.gdsFares.forEach((f, i) => {
                const payEl = document.querySelector(`.at-fare-payable[data-pfx="b"][data-idx="${i}"]`);
                if (payEl) payEl.value = f.payable;
            });
            atGdsPreview('b');
        } else {
            _recalcAllFares('b');
            atGdsPreview('b');
        }
    }, 150);
    _loadBookingTravelers();
};

// ── Flight details panel (baggage/cabin/seat/meal/aircraft/duration/
// terminals) — these fields are populated by Booking Copy extraction
// (see _applyExtractedToBookingForm below) into window._at.bExtraFields,
// but until now had no visible or editable form inputs on this tab, so
// staff could never see what was extracted or correct a mistake. Read
// current values from bExtraFields at render time; _bReadExtraFields()
// below reads the inputs back when the form is saved.
function _bExtraFieldsHtml(b) {
    const ef = window._at.bExtraFields || {};
    const pieces = ef.baggage_pieces ?? b?.baggage_pieces ?? 0;
    const kg     = ef.baggage_kg     ?? b?.baggage_kg     ?? 0;
    const field = (id, label, val, ph) => `
        <div>
            <label class="text-xs font-bold text-gray-500 uppercase block mb-1">${_e(label)}</label>
            <input id="${id}" value="${_e(val ?? '')}" placeholder="${_e(ph ?? '')}"
                class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
        </div>`;
    return `
    <div class="mb-4">
        <label class="text-xs font-bold text-gray-500 uppercase block mb-2">Flight Details</label>
        <div class="grid grid-cols-3 gap-3 mb-3">
            ${field('at-b-ef-cabin', 'Cabin / Class', ef.cabin ?? b?.cabin, 'e.g. Economy')}
            ${field('at-b-ef-seat', 'Seat', ef.seat ?? b?.seat, 'e.g. 14A')}
            ${field('at-b-ef-meal', 'Meal', ef.meal ?? b?.meal, 'e.g. AVML')}
        </div>
        <div class="grid grid-cols-3 gap-3 mb-3">
            ${field('at-b-ef-aircraft', 'Aircraft', ef.aircraft ?? b?.aircraft, 'e.g. Boeing 777')}
            ${field('at-b-ef-duration', 'Duration', ef.duration ?? b?.duration, 'e.g. 6h 40m')}
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Baggage Pieces</label>
                    <input id="at-b-ef-baggage-pieces" type="number" min="0" value="${_e(pieces || '')}" placeholder="0"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                    <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Baggage KG</label>
                    <input id="at-b-ef-baggage-kg" type="number" min="0" step="any" value="${_e(kg || '')}" placeholder="0"
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            ${field('at-b-ef-dep-term', 'Departure Terminal', ef.departure_terminal ?? b?.departure_terminal, 'e.g. T1')}
            ${field('at-b-ef-arr-term', 'Arrival Terminal', ef.arrival_terminal ?? b?.arrival_terminal, 'e.g. T3')}
        </div>
    </div>`;
}

// Reads the Flight Details panel's current input values back into
// window._at.bExtraFields — called by atSaveQ('b') (quotation.js)
// right before building the save payload, so manual edits (not just
// extraction) are what actually gets saved.
function _bReadExtraFields() {
    const v = id => document.getElementById(id)?.value ?? '';
    window._at.bExtraFields = window._at.bExtraFields || {};
    Object.assign(window._at.bExtraFields, {
        cabin: v('at-b-ef-cabin'), seat: v('at-b-ef-seat'), meal: v('at-b-ef-meal'),
        aircraft: v('at-b-ef-aircraft'), duration: v('at-b-ef-duration'),
        departure_terminal: v('at-b-ef-dep-term'), arrival_terminal: v('at-b-ef-arr-term'),
        baggage_pieces: +(v('at-b-ef-baggage-pieces')) || 0,
        baggage_kg: +(v('at-b-ef-baggage-kg')) || 0,
    });
    return window._at.bExtraFields;
}
window._bReadExtraFields = _bReadExtraFields;

window._renderBBuilder = function _renderBBuilder(b) {
    const builder = document.getElementById('at-b-builder');
    if (!builder) return;
    const type = b?.type ?? 'gds';
    builder.innerHTML = `
    ${!b ? `<div class="flex items-center gap-3 mb-4">
        <span class="text-xs font-bold text-gray-400 uppercase">Type:</span>
        <label class="flex items-center gap-1.5 cursor-pointer">
            <input type="radio" name="at-b-type-sel" value="gds" checked onchange="atBTypeChange('gds')"><span class="text-sm">GDS</span>
        </label>
        <label class="flex items-center gap-1.5 cursor-pointer">
            <input type="radio" name="at-b-type-sel" value="soto" onchange="atBTypeChange('soto')"><span class="text-sm">SOTO</span>
        </label>
    </div>` : `<div class="flex items-center gap-2 mb-4">
        <span class="text-xs font-bold text-gray-400 uppercase">Type:</span>
        <span class="at-pill ${type==='soto'?'at-pill-sent':'at-pill-draft'}">${type.toUpperCase()}</span>
        <button onclick="atOpenBookingAirTicket('${_e(b.sys_id)}')"
            class="text-xs bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg font-semibold transition">
            <i class="fas fa-file-invoice mr-1.5"></i>Download Booking Copy
        </button>
        <span class="text-xs text-gray-400 font-mono ml-auto">${_e(b.sys_id)}</span>
    </div>`}

    <div class="grid grid-cols-2 gap-3 mb-4">
        <div>
            <label class="text-xs font-bold text-gray-500 uppercase block mb-1">PNR / Ref No</label>
            <input id="at-b-pnr" value="${_e(b?.pnr??'')}" placeholder="e.g. ABC123"
                class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
        </div>
        <div>
            <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Airline</label>
            <input id="at-b-airline" value="${_e(b?.airline??'')}" placeholder="e.g. Biman"
                class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
        </div>
    </div>

    <!-- Flight details extracted from the Booking Copy (baggage, cabin,
         seat, meal, aircraft, duration, terminals) — these used to be
         held only in window._at.bExtraFields with no visible/editable
         form inputs, so extraction had already filled the data in but
         staff could never see or correct it on this tab. These inputs
         read their initial value from bExtraFields and _bReadExtraFields()
         (called by atSaveQ('b') in quotation.js) reads them back on save. -->
    ${_bExtraFieldsHtml(b)}

    <!-- Attachments: Booking Copy + Client Verification uploaders —
         available even before Save Booking (see _bAttachmentsHtml) -->
    ${_bAttachmentsHtml(b)}

    <!-- Travelers table -->
    <div class="mb-4">
        <label class="text-xs font-bold text-gray-500 uppercase block mb-2">Travelers</label>
        <div id="at-b-travelers" class="text-xs text-gray-300 text-center py-2">
            <i class="fas fa-spinner fa-spin"></i>
        </div>
    </div>

    <div id="at-b-body">${type === 'soto' ? _sotoHtml(b, 'b') : _gdsHtml(b, 'b')}</div>
`;}

// ── Download Booking Copy ───────────────────────────────────────
// Opens the new booking-air-ticket.php web-view in a new tab. That page
// is gated by booking_sys_id + a share_token (same unguessable-link
// model as Invoice's public_token) — get_booking_share_link generates
// the token the first time (persisted on the booking) and just returns
// the same link on every later call, so repeated clicks are safe.
window.atOpenBookingAirTicket = async function(bSysId) {
    try {
        const json = await window._atApi({ action: 'get_booking_share_link', booking_sys_id: bSysId });
        if (json.status !== 'success' || !json.share_url) {
            atT('error', json.message || 'Could not open Booking Copy');
            return;
        }
        window.open(json.share_url, '_blank');
    } catch (e) {
        console.error(e);
        atT('error', 'Could not open Booking Copy');
    }
};

// ── Booking attachments: Booking Copy + Client Verification ────
// Works in two modes:
//   • b given (saved booking)   → files live in b.files_json /
//     b.conversation_files_json, uploads go straight to SMB via
//     atBUploadFile() (action=upload_booking_file).
//   • b is null (new, unsaved)  → files live in
//     window._at.pendingBookingFiles (client-side only, temp-storage on
//     the server — see atBUploadNewFile()). They get attached for real
//     once Save Booking runs (quotation.js atSaveQ() sends their tokens
//     as body.pending_attachments).
window._bAttachmentsHtml = function _bAttachmentsHtml(b) {
    const idKey    = b ? _e(b.sys_id) : 'new';
    const copyFiles = b ? (b.files_json ?? []) : (window._at.pendingBookingFiles ?? []).filter(f => f.kind === 'booking_copy');
    const convFiles = b ? (b.conversation_files_json ?? []) : (window._at.pendingBookingFiles ?? []).filter(f => f.kind === 'client_conversation');

    const fileChip = (f, idx, kind) => {
        const icon = (f.mime_type||'').startsWith('image/') ? 'fa-image'
                   : (f.mime_type||'').startsWith('audio/') ? 'fa-microphone'
                   : 'fa-file-pdf';
        const isPending = !b; // pending files have no smb_token yet (not uploaded to SMB until Save Booking)
        const nameOrLink = isPending
            ? `<span class="flex-1 truncate text-gray-600">${_e(f.name||f.file_name||'file')}</span>`
            : `<a href="${_e(f.smb_token||'#')}" target="_blank" class="flex-1 truncate text-indigo-600 hover:underline">${_e(f.name||f.file_name||'file')}</a>`;
        const delHandler = isPending
            ? `atBRemovePendingFile(${idx},'${kind}')`
            : `atBDeleteFile('${_e(b.sys_id)}','${kind}',${idx})`;
        return `<div class="flex items-center gap-2 bg-gray-50 border border-gray-100 rounded-lg px-2.5 py-1.5 text-xs">
            <i class="fas ${icon} text-gray-400"></i>
            ${nameOrLink}
            ${isPending ? '<span class="text-[9px] bg-amber-100 text-amber-600 px-1.5 py-0.5 rounded font-bold">Pending save</span>' : ''}
            ${f.extracted_data ? '<span class="text-[9px] bg-emerald-100 text-emerald-600 px-1.5 py-0.5 rounded font-bold">Extracted</span>' : ''}
            <button onclick="${delHandler}" class="text-red-300 hover:text-red-500"><i class="fas fa-times text-[10px]"></i></button>
        </div>`;
    };

    const uploadAttr = b
        ? `onchange="atBUploadFile('${_e(b.sys_id)}','booking_copy',this)"`
        : `onchange="atBUploadNewFile('booking_copy',this)"`;
    const convUploadAttr = b
        ? `onchange="atBUploadFile('${_e(b.sys_id)}','client_conversation',this)"`
        : `onchange="atBUploadNewFile('client_conversation',this)"`;
    const recToggleAttr = b
        ? `onclick="atBRecToggle('${_e(b.sys_id)}')"`
        : `onclick="atBRecToggle(null)"`;

    return `
    ${!b ? `<div class="mb-2 text-[11px] text-indigo-400">
        <i class="fas fa-circle-info mr-1"></i>Booking Copy আপলোড করলে ফর্ম auto-fill হবে। Save Booking চাপলে ফাইলগুলো বুকিং-এর সাথে সংরক্ষিত হবে।
    </div>` : ''}
    <div class="mb-4 grid grid-cols-2 gap-3">
        <!-- Booking Copy -->
        <div class="border border-gray-100 rounded-xl p-3">
            <div class="flex items-center justify-between mb-2">
                <label class="text-xs font-bold text-gray-500 uppercase">Booking Copy</label>
                <label class="flex items-center gap-1 px-2 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 rounded-lg text-[11px] font-semibold cursor-pointer transition">
                    <i class="fas fa-upload text-[10px]"></i>Upload
                    <input type="file" class="hidden" accept="image/*,application/pdf" ${uploadAttr}>
                </label>
            </div>
            <div id="at-b-copy-files-${idKey}" class="space-y-1.5">
                ${copyFiles.length ? copyFiles.map((f,i)=>fileChip(f,i,'booking_copy')).join('') : '<p class="text-[11px] text-gray-300">আপলোড নেই</p>'}
            </div>
            <div id="at-b-copy-status-${idKey}" class="hidden mt-1.5 text-[11px] text-indigo-500"><i class="fas fa-spinner fa-spin mr-1"></i>Extracting…</div>
        </div>

        <!-- Client Verification -->
        <div class="border border-gray-100 rounded-xl p-3">
            <div class="flex items-center justify-between mb-2">
                <label class="text-xs font-bold text-gray-500 uppercase">Client Verification</label>
                <div class="flex gap-1">
                    <label class="flex items-center gap-1 px-2 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 rounded-lg text-[11px] font-semibold cursor-pointer transition">
                        <i class="fas fa-image text-[10px]"></i>
                        <input type="file" class="hidden" accept="image/*" ${convUploadAttr}>
                    </label>
                    <button id="at-b-rec-btn-${idKey}" ${recToggleAttr} title="Record voice"
                        class="flex items-center gap-1 px-2 py-1 bg-pink-50 hover:bg-pink-100 text-pink-600 rounded-lg text-[11px] font-semibold transition">
                        <i class="fas fa-microphone text-[10px]"></i>
                    </button>
                </div>
            </div>
            <div id="at-b-conv-files-${idKey}" class="space-y-1.5">
                ${convFiles.length ? convFiles.map((f,i)=>fileChip(f,i,'client_conversation')).join('') : '<p class="text-[11px] text-gray-300">আপলোড নেই</p>'}
            </div>
            <div id="at-b-conv-status-${idKey}" class="hidden mt-1.5 text-[11px] text-indigo-500"><i class="fas fa-spinner fa-spin mr-1"></i>Processing…</div>
        </div>
    </div>`;
};

// ── Booking travelers table ─────────────────────────────────────
window._loadBookingTravelers = async function _loadBookingTravelers() {
    const el = document.getElementById('at-b-travelers');
    if (!el) return;
    if (!window._at.cfg.workSysId) { el.innerHTML = '<p class="text-gray-300 text-xs">No work ID</p>'; return; }

    try {
        const res  = await fetch(`${window._at.cfg.api.workTravelers}?action=list&work_sys_id=${encodeURIComponent(window._at.cfg.workSysId)}`);
        const json = await res.json();
        const travelers = json.status === 'success' ? (json.data ?? []) : [];
        // Cache the linked travelers list so _gdsGenerateCopy() (quotation.js)
        // can build the Booking stage's Passenger table in the client copy —
        // that function has no other access to this fetch's result, and
        // re-fetching from there would be async (the copy is built
        // synchronously on every keystroke/oninput).
        window._at.bLinkedTravelers = travelers;

        if (!travelers.length) {
            el.innerHTML = '<p class="text-gray-300 text-xs text-center py-1">No travelers linked</p>';
            return;
        }

        const cell = (v) => `<td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 transition select-all"
            onclick="atBCopyCell('${_e(String(v))}')" title="Click to copy">${_e(String(v))}</td>`;

        el.innerHTML = `<div class="overflow-x-auto rounded-lg border border-gray-100">
            <table class="w-full text-xs">
                <thead>
                    <tr class="bg-gray-50 text-gray-600 text-[10px] uppercase">
                        <th class="px-2 py-1.5 text-left font-bold">Name</th>
                        <th class="px-2 py-1.5 text-center font-bold">Given</th>
                        <th class="px-2 py-1.5 text-center font-bold">Surname</th>
                        <th class="px-2 py-1.5 text-center font-bold">PP No</th>
                        <th class="px-2 py-1.5 text-center font-bold">Expiry</th>
                        <th class="px-2 py-1.5 text-center font-bold">DOB</th>
                        <th class="px-2 py-1.5 text-center font-bold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    ${travelers.map(t => {
                        const pi = t.passport_info ?? '[]';
                        const pArr = Array.isArray(pi) ? pi : (typeof pi === 'string' ? JSON.parse(pi || '[]') : []);
                        const bio  = pArr.find?.(p => p.page_type === 'bio_page')?.bio_info ?? {};
                        const name    = t.name ?? '—';
                        const given   = bio.given_names ?? bio.given_name ?? '—';
                        const surname = bio.surname ?? '—';
                        const ppNo    = bio.passport_number ?? bio.passport_no ?? t.passport_no ?? '—';
                        const expiry  = bio.date_of_expiry ?? '—';
                        const dob     = bio.date_of_birth ?? t.date_of_birth ?? '—';
                        return `<tr class="hover:bg-gray-50 text-gray-800">
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 transition font-medium" onclick="atBCopyCell('${_e(String(name))}')" title="Copy">${_e(String(name))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 transition text-center" onclick="atBCopyCell('${_e(String(given))}')" title="Copy">${_e(String(given))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 transition text-center" onclick="atBCopyCell('${_e(String(surname))}')" title="Copy">${_e(String(surname))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 transition text-center font-mono" onclick="atBCopyCell('${_e(String(ppNo))}')" title="Copy">${_e(String(ppNo))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 transition text-center" onclick="atBCopyCell('${_e(String(expiry))}')" title="Copy">${_e(String(expiry))}</td>
                            <td class="px-2 py-1.5 cursor-pointer hover:bg-indigo-50 transition text-center" onclick="atBCopyCell('${_e(String(dob))}')" title="Copy">${_e(String(dob))}</td>
                            <td class="px-2 py-1.5 text-center">
                                <button onclick="atBUnlinkTraveler('${_e(t.sys_id)}','${_e(name)}')"
                                    class="text-red-300 hover:text-red-500 transition" title="Remove">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>
                            </td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>
        </div>`;
    } catch(e) {
        el.innerHTML = '<p class="text-red-300 text-xs text-center">Load failed</p>';
        console.error(e);
    }
    // Refresh the Client Copy Preview now that bLinkedTravelers is set —
    // this fetch is async, so the GDS form's initial render (which calls
    // _gdsGenerateCopy() synchronously, before travelers have loaded)
    // can't have included the passenger table yet.
    if (typeof atGdsPreview === 'function') atGdsPreview('b');
}

window.atBCopyCell = function(text) {
    window.focus();
    setTimeout(() => {
        navigator.clipboard.writeText(text).then(() => atT('success', 'Copied!'));
    }, 50);
};

window.atBUnlinkTraveler = async function(travelerSysId, name) {
    if (!confirm(`Remove ${name}?`)) return;
    try {
        const r = await fetch(window._at.cfg.api.workTravelers, {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({action:'unlink', work_sys_id:window._at.cfg.workSysId, traveler_sys_id:travelerSysId})
        });
        const j = await r.json();
        if (j.status === 'success') { atT('success', `${name} removed`); _loadBookingTravelers(); }
        else atT('error', j.message ?? 'Failed');
    } catch { atT('error', 'Network error'); }
};

window.atBTypeChange = function(type) {
    // ⚠️ type radio বদলালে window._at.sotoPrices ও reset করা দরকার,
    // নাহলে GDS→SOTO টগল করলে আগের booking-এর leftover prices array
    // নতুন ফর্মে ভুলভাবে থেকে যেতে পারে
    window._at.sotoPrices = null;
    const body = document.getElementById('at-b-body');
    if (body) body.innerHTML = type === 'soto' ? _sotoHtml(null, 'b') : _gdsHtml(null, 'b');
};

window.atDeleteB = async function() {
    if (!window._at.activeBSysId || !confirm('Delete booking?')) return;
    try {
        const json = await window._atApi({ action:'delete_booking', booking_sys_id:window._at.activeBSysId });
        if (json.status==='success') { atT('success','Deleted'); await window._atReload(); window._at.activeBSysId=null; _renderBooking(); }
        else atT('error', json.message);
    } catch { atT('error','Network error'); }
};

// ── Booking attachments: upload / delete ────────────────────────
window.atBUploadFile = async function(bSysId, kind, input) {
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    const statusEl = document.getElementById(kind === 'booking_copy' ? `at-b-copy-status-${bSysId}` : `at-b-conv-status-${bSysId}`);
    if (statusEl) statusEl.classList.remove('hidden');

    try {
        const fd = new FormData();
        fd.append('action', 'upload_booking_file');
        fd.append('booking_sys_id', bSysId);
        fd.append('kind', kind);
        fd.append('work_sys_id', window._at.cfg.workSysId);
        fd.append('file', file);

        const res  = await fetch(window._at.cfg.api.airTickets, { method:'POST', body:fd });
        const json = await res.json();
        if (json.status !== 'success') { atT('error', json.message ?? 'Upload failed'); return; }

        await window._atReload();
        const b = (window._at.data?.at_bookings ?? []).find(x => x.sys_id === bSysId);
        if (b) { _renderBBuilder(b); _loadBookingTravelers(); }

        if (kind === 'booking_copy') {
            if (!json.extracted) {
                atT('error', 'Extract করা যায়নি — ফর্ম ম্যানুয়ালি ফিলাপ করুন');
            } else if (json.mismatches?.length) {
                _showBookingMismatchModal(bSysId, json.mismatches, json.extracted_data);
            } else if (!json.has_existing) {
                // Empty booking — populate the form straight from extraction
                _applyExtractedToBookingForm(json.extracted_data);
                atT('success', 'Booking copy থেকে ফর্ম ফিলাপ হয়েছে — চেক করে Save করুন');
            } else {
                atT('success', 'Booking copy মিলে গেছে — কোনো তারতম্য নেই');
            }
            if (Array.isArray(json.extracted_data?.passengers) && json.extracted_data.passengers.length) {
                atBMatchTravelers(json.extracted_data.passengers);
            }
        } else {
            // client_conversation
            if (json.transcript !== null && json.transcript !== undefined) {
                const extracted = json.extracted_data ?? {};
                if (extracted.matches_booking === false || (extracted.discrepancies ?? []).length) {
                    atT('error', 'কথোপকথনের সাথে বুকিং ডেটার তারতম্য পাওয়া গেছে — দেখুন');
                    _showConversationDiscrepancyModal(extracted);
                } else {
                    atT('success', 'Conversation বুকিং ডেটার সাথে মিলে গেছে');
                }
            } else {
                atT('success', 'আপলোড হয়েছে');
            }
        }
    } catch (e) {
        console.error(e);
        atT('error', 'Upload failed');
    } finally {
        if (statusEl) statusEl.classList.add('hidden');
    }
};

// Snapshot of the booking form's current state, in the same shape the
// saved-booking comparison prompt sends as "current booking data" (see
// upload_booking_file's client_conversation branch in endpoints.php) — used
// so a Client Verification upload on a brand-new (unsaved) booking can be
// compared immediately against whatever is already on the form (usually
// just populated from a Booking Copy uploaded moments earlier).
function _currentBPendingData() {
    return {
        pnr:      document.getElementById('at-b-pnr')?.value     ?? '',
        airline:  document.getElementById('at-b-airline')?.value ?? '',
        segments: (window._at.gdsSegments ?? []).map(s => s.route ?? ''),
        total_payable: (window._at.gdsFares ?? []).reduce((s, f) => s + (f.total_payable ?? 0), 0),
    };
}

// ── New (unsaved) booking: preview-extract upload ──────────────
// Same UX as atBUploadFile() but for a booking that hasn't been saved
// yet — nothing goes to SMB/DB here (see preview_extract_booking_file in
// endpoints.php). The file stays in server temp storage and a temp_token
// is remembered in window._at.pendingBookingFiles; Save Booking sends
// those tokens so the backend can attach the real files afterward.
window.atBUploadNewFile = async function(kind, input) {
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    const statusEl = document.getElementById(kind === 'booking_copy' ? 'at-b-copy-status-new' : 'at-b-conv-status-new');
    if (statusEl) statusEl.classList.remove('hidden');

    try {
        const fd = new FormData();
        fd.append('action', 'preview_extract_booking_file');
        fd.append('kind', kind);
        fd.append('file', file);
        // endpoints.php requires a task_sys_id or work_sys_id on every
        // request (resolves the air_ticket row context). This module only
        // ever has window._at.cfg.workSysId — other tabs in this same
        // codebase (see confirmation.js's upload handler) send that same
        // value as BOTH work_sys_id and task_sys_id, so match that pattern.
        if (window._at.cfg.workSysId) {
            fd.append('work_sys_id', window._at.cfg.workSysId);
            fd.append('task_sys_id', window._at.cfg.workSysId);
        }
        // Client Verification on a brand-new booking has no booking_sys_id
        // to compare against in the DB — send whatever the form already has
        // (usually just populated from a Booking Copy uploaded moments
        // earlier) so the backend can do the same mismatch comparison it
        // does for a saved booking, immediately rather than only after Save.
        if (kind === 'client_conversation') {
            fd.append('pending_booking_data', JSON.stringify(_currentBPendingData()));
        }

        const res  = await fetch(window._at.cfg.api.airTickets, { method:'POST', body:fd });
        const json = await res.json();
        if (json.status !== 'success') { atT('error', json.message ?? 'Upload failed'); return; }

        window._at.pendingBookingFiles = window._at.pendingBookingFiles ?? [];
        window._at.pendingBookingFiles.push({
            temp_token:      json.temp_token,
            kind:            kind,
            name:            json.file_name,
            file_name:       json.file_name,
            mime_type:       json.mime_type,
            extracted_data:  json.extracted_data ?? null,
            transcript:      json.transcript ?? null,
        });
        _renderBBuilder(null); // re-render attachment chips (pending badge)
        _loadBookingTravelers(); // _renderBBuilder resets the travelers panel to its spinner — reload it

        if (kind === 'booking_copy') {
            if (!json.extracted) {
                atT('error', 'Extract করা যায়নি — ফর্ম ম্যানুয়ালি ফিলাপ করুন');
            } else {
                _applyExtractedToBookingForm(json.extracted_data);
                atT('success', 'Booking copy থেকে ফর্ম ফিলাপ হয়েছে — চেক করে Save Booking চাপুন');
            }
        } else {
            // client_conversation — compare immediately against whatever the
            // form currently has (see pending_booking_data above), instead
            // of waiting for Save Booking.
            const extracted = json.extracted_data ?? {};
            if (json.transcript !== null && json.transcript !== undefined) {
                if (extracted.matches_booking === false || (extracted.discrepancies ?? []).length) {
                    atT('error', 'কথোপকথনের সাথে বুকিং ডেটার তারতম্য পাওয়া গেছে — দেখুন');
                    _showConversationDiscrepancyModal(extracted);
                } else if (extracted.matches_booking === true) {
                    atT('success', 'Conversation বুকিং ডেটার সাথে মিলে গেছে');
                } else {
                    atT('success', 'Conversation পড়া হয়েছে — ফর্মে এখনো তুলনা করার মতো তথ্য নেই');
                }
            } else {
                atT('success', 'আপলোড হয়েছে');
            }
        }
    } catch (e) {
        console.error(e);
        atT('error', 'Upload failed');
    } finally {
        if (statusEl) statusEl.classList.add('hidden');
    }
};

window.atBRemovePendingFile = function(idx, kind) {
    const list = (window._at.pendingBookingFiles ?? []).filter(f => f.kind === kind);
    const target = list[idx];
    if (!target) return;
    window._at.pendingBookingFiles = window._at.pendingBookingFiles.filter(f => f !== target);
    _renderBBuilder(null);
    _loadBookingTravelers();
};

window.atBDeleteFile = async function(bSysId, kind, fileIndex) {
    if (!confirm('ফাইলটি ডিলিট করবেন?')) return;
    try {
        const json = await window._atApi({ action:'delete_booking_file', booking_sys_id:bSysId, kind, file_index:fileIndex });
        if (json.status === 'success') {
            atT('success', 'Deleted');
            await window._atReload();
            const b = (window._at.data?.at_bookings ?? []).find(x => x.sys_id === bSysId);
            if (b) { _renderBBuilder(b); _loadBookingTravelers(); }
        } else atT('error', json.message);
    } catch { atT('error', 'Network error'); }
};

// ── Populate empty booking form from Gemini-extracted booking copy ──
window._applyExtractedToBookingForm = function(data) {
    if (!data) return;
    const pnrEl = document.getElementById('at-b-pnr');
    const airEl = document.getElementById('at-b-airline');
    if (pnrEl && data.pnr) pnrEl.value = data.pnr;
    if (airEl && data.airline) airEl.value = data.airline;

    // Booking-level fields from the extracted Booking Copy (baggage, cabin/
    // class, duration, aircraft, terminals, meal, seat, airline code/ref) —
    // these have no dedicated form inputs yet, so they're held on
    // window._at.bExtraFields and sent along by atSaveQ('b') in
    // quotation.js. Only overwrite a key when the extraction actually found
    // a value, so an earlier upload's data isn't blanked out by a later,
    // less-detailed one.
    window._at.bExtraFields = window._at.bExtraFields || {};
    ['airline_code', 'airline_ref', 'baggage_pieces', 'baggage_kg', 'cabin', 'duration', 'aircraft',
     'departure_terminal', 'arrival_terminal', 'meal', 'seat'].forEach(k => {
        if (data[k]) window._at.bExtraFields[k] = data[k];
    });
    // Push the freshly extracted values into the Flight Details panel's
    // inputs (added alongside bExtraFields itself — see
    // _bExtraFieldsHtml/_bReadExtraFields above) so staff actually SEE
    // what was extracted instead of it only sitting in memory unseen.
    const ef = window._at.bExtraFields;
    const setEf = (id, val) => { const el = document.getElementById(id); if (el && val !== undefined && val !== '') el.value = val; };
    setEf('at-b-ef-cabin', ef.cabin); setEf('at-b-ef-seat', ef.seat); setEf('at-b-ef-meal', ef.meal);
    setEf('at-b-ef-aircraft', ef.aircraft); setEf('at-b-ef-duration', ef.duration);
    setEf('at-b-ef-dep-term', ef.departure_terminal); setEf('at-b-ef-arr-term', ef.arrival_terminal);
    setEf('at-b-ef-baggage-pieces', ef.baggage_pieces || '');
    setEf('at-b-ef-baggage-kg', ef.baggage_kg || '');

    // Extracted passenger names (from the Booking Copy document itself) —
    // stored on the booking even when nobody explicitly links/adds a real
    // Traveler record, so the generated ticket can show the actual names
    // printed on the booking copy instead of always falling back to
    // "(traveler not yet linked)". This is independent of the Traveler
    // match/link modal below (atBMatchTravelers) — that modal is about
    // linking real Traveler profiles to the Work; this is just carrying
    // forward whatever name text the document itself had, for display.
    if (Array.isArray(data.passengers) && data.passengers.length) {
        window._at.bExtraFields.extracted_passengers = data.passengers.map(p => ({
            name: p.name || [p.given_name, p.surname].filter(Boolean).join(' ') || '',
            passport_no: p.passport_no || '',
        })).filter(p => p.name);
    }

    if (Array.isArray(data.segments) && data.segments.length) {
        // tag (Outbound/Inbound leg) now comes from the AI's own
        // direction-detection (see _bookingCopyPrompt() in endpoints.php —
        // it follows the chain of segments to find the outbound→inbound
        // turnaround, so a multi-stop leg like Dhaka→Kunming→Shanghai
        // stays "O" the whole way through, Kunming included). Trust it by
        // default so the Flight Segments editor's Leg column opens
        // already correctly tagged — but it's still a normal per-segment
        // dropdown there, so if the AI got a segment wrong the user can
        // just change that one row before saving.
        window._at.gdsSegments = data.segments.map(s => ({
            tag: s.tag ?? '', flight: s.flight ?? '', cls: s.cls ?? '',
            date: s.date ?? '', route: s.route ?? '',
            departure: s.departure ?? '', arrival: s.arrival ?? '',
        }));
        const area = document.getElementById('at-b-segs-area');
        if (area) area.innerHTML = _gdsSegsArea('b');
    }
    if (Array.isArray(data.fares) && data.fares.length) {
        window._at.gdsFares = data.fares.map(f => ({
            type: f.type ?? 'ADT', pax: +(f.pax||1),
            base_fare: +(f.base_fare||0), taxes: +(f.taxes||0),
            gross_fare: +(f.gross_fare||0), commission_a: 0, govt_tax_b: 0,
            iata_charge: 0, net_fare: 0, payable: 0,
            // payable_edited intentionally left false so _gdsCalcFare computes
            // commission_a/govt_tax_b/net_fare/payable from the form's
            // Commission%/Govt Tax%/IATA Charge header fields instead of
            // trusting the (often absent/zero) extracted net/payable values.
            payable_edited: false, total_payable: 0,
        }));
        const area = document.getElementById('at-b-fares-area');
        if (area) area.innerHTML = _gdsFaresArea('b');
    }
    // Recompute Commission(A)/Govt Tax(B)/Net/Payable from the form's
    // Commission%/Govt Tax%/IATA Charge header values now that base_fare/
    // taxes/gross_fare have been populated from the extracted booking copy.
    if (typeof window.atGdsCalcAll === 'function') {
        window.atGdsCalcAll('b', true);
    } else if (typeof _recalcAllFares === 'function') {
        _recalcAllFares('b');
    } else {
        atGdsPreview('b');
    }

    // Reconcile extracted passengers against the system's traveler records —
    // shows a review modal (matched / found-but-not-linked / new) so the
    // user can link or add travelers before Save Booking.
    if (Array.isArray(data.passengers) && data.passengers.length) {
        atBMatchTravelers(data.passengers);
    }
};

// ── Traveler reconciliation: match Booking Copy passengers against the
//    system (org-wide travelers table + this work's linked list) ──────
window.atBMatchTravelers = async function(passengers) {
    try {
        const json = await window._atApi({ action: 'match_booking_travelers', passengers });
        if (json.status !== 'success') return;
        _showTravelerMatchModal(json.results ?? [], json.conflicts ?? []);
    } catch (e) {
        console.error(e);
    }
};

window._showTravelerMatchModal = function(results, conflicts) {
    conflicts = conflicts ?? [];
    if (!results.length && !conflicts.length) return;
    const old = document.getElementById('atTravelerMatchModal');
    if (old) old.remove();

    // Conflict warning (confirmed requirement): a traveler can already be
    // linked to this work from an earlier stage (e.g. assigned when the
    // Work was created), before any Booking Copy is uploaded here. If the
    // Booking Copy names a DIFFERENT person entirely — not a typo/fuzzy
    // variant, genuinely no match at all — that mismatch used to pass
    // silently (the extracted name just showed up as "new" below, with
    // nothing ever comparing it against who's already on the booking).
    // Ask explicitly which name is correct instead of guessing.
    const conflictHtml = conflicts.length ? `
    <div class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-xl">
        <p class="text-xs font-bold text-amber-700 mb-2"><i class="fas fa-triangle-exclamation mr-1"></i>নাম মিলছে না</p>
        ${conflicts.map((c, ci) => `
        <div class="flex items-center justify-between gap-2 mb-2 last:mb-0" data-conflict-row="${ci}">
            <p class="text-xs text-gray-600">এই বুকিং-এ আগে থেকে <b>${_e(c.traveler_name)}</b> লিংক করা আছে, কিন্তু Booking Copy-তে অন্য নাম পাওয়া গেছে। কোনটা রাখবে?</p>
        </div>
        <div class="flex gap-2 mb-2 last:mb-0">
            <button onclick="atBKeepLinkedTraveler(${ci})" data-conflict-idx="${ci}"
                class="flex-1 text-xs bg-white border border-amber-300 hover:bg-amber-100 text-amber-700 px-2.5 py-1.5 rounded-lg font-semibold">
                <i class="fas fa-check mr-1"></i>${_e(c.traveler_name)} রাখো
            </button>
            <button onclick="atBReplaceLinkedTraveler(${ci})" data-conflict-idx="${ci}"
                class="flex-1 text-xs bg-amber-600 hover:bg-amber-700 text-white px-2.5 py-1.5 rounded-lg font-semibold">
                <i class="fas fa-rotate mr-1"></i>Booking Copy-র নামে বদলাও
            </button>
        </div>`).join('')}
    </div>` : '';

    const statusPill = (status) => ({
        matched:          '<span class="at-pill at-pill-sent" style="font-size:.65rem">Matched</span>',
        found_not_linked: '<span class="at-pill at-pill-tentative" style="font-size:.65rem">Found — not added</span>',
        new:              '<span class="at-pill at-pill-draft" style="font-size:.65rem">New</span>',
    }[status] ?? '');

    const rows = results.map((r, i) => {
        const p = r.extracted ?? {};
        const name = p.name || [p.given_name, p.surname].filter(Boolean).join(' ') || '(name not found)';
        let action = '';
        if (r.status === 'found_not_linked') {
            action = `<button onclick="atBLinkMatchedTraveler(${i})" data-idx="${i}"
                class="text-xs bg-indigo-600 hover:bg-indigo-700 text-white px-2.5 py-1 rounded-lg font-semibold">
                <i class="fas fa-link mr-1"></i>Add to booking</button>`;
        } else if (r.status === 'new') {
            action = `<button onclick="atBAddNewTraveler(${i})" data-idx="${i}"
                class="text-xs bg-emerald-600 hover:bg-emerald-700 text-white px-2.5 py-1 rounded-lg font-semibold">
                <i class="fas fa-user-plus mr-1"></i>Add as new traveler</button>`;
        } else {
            action = '<span class="text-xs text-gray-300"><i class="fas fa-check"></i></span>';
        }
        return `<tr class="border-b border-gray-50" data-traveler-row="${i}">
            <td class="px-2 py-2 text-xs">${_e(name)}</td>
            <td class="px-2 py-2 text-xs text-gray-400">${_e(p.passport_no || '—')}</td>
            <td class="px-2 py-2">${statusPill(r.status)}</td>
            <td class="px-2 py-2 text-right">${action}</td>
        </tr>`;
    }).join('');

    const modal = document.createElement('div');
    modal.id = 'atTravelerMatchModal';
    modal.className = 'fixed inset-0 z-[80] flex items-center justify-center p-4';
    modal.style.background = 'rgba(0,0,0,.45)';
    modal.innerHTML = `
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[85vh] overflow-y-auto">
        <div class="flex items-center justify-between p-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-users mr-2 text-indigo-500"></i>Booking Copy Passengers</h3>
            <button onclick="document.getElementById('atTravelerMatchModal').remove()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4">
            ${conflictHtml}
            <p class="text-xs text-gray-400 mb-3">Booking copy থেকে পাওয়া প্যাসেঞ্জার তালিকা — সিস্টেমের সাথে মিলিয়ে দেখা হয়েছে। প্রয়োজনে Add করুন।</p>
            <table class="w-full">
                <thead><tr class="text-[10px] text-gray-400 uppercase text-left">
                    <th class="px-2 py-1">Name</th><th class="px-2 py-1">Passport</th><th class="px-2 py-1">Status</th><th></th>
                </tr></thead>
                <tbody>${rows}</tbody>
            </table>
        </div>
    </div>`;
    document.body.appendChild(modal);
    window._at._travelerMatchResults = results; // for the action buttons below
    window._at._travelerConflicts    = conflicts; // for atBKeepLinkedTraveler/atBReplaceLinkedTraveler below
};

// "Keep" — nothing to actually change (the already-linked traveler stays
// as-is); just acknowledge the warning and remove that conflict row so
// the user can see they've dealt with it.
window.atBKeepLinkedTraveler = function(idx) {
    const row = document.querySelector(`[data-conflict-row="${idx}"]`);
    if (row) {
        row.outerHTML = `<p class="text-xs text-gray-400 mb-2"><i class="fas fa-check mr-1 text-emerald-500"></i>রাখা হয়েছে</p>`;
    }
    document.querySelectorAll(`[data-conflict-idx="${idx}"]`).forEach(b => b.closest('.flex.gap-2')?.remove());
};

// "Replace" — unlink the traveler that was already on this booking, then
// try to auto-match/link whichever extracted passenger this conflict
// corresponds to (by the same name/passport logic the modal's own rows
// already use) so the user doesn't have to repeat the lookup manually.
window.atBReplaceLinkedTraveler = async function(idx) {
    const c = (window._at._travelerConflicts ?? [])[idx];
    if (!c || !c.traveler_sys_id) return;
    try {
        const res = await fetch(window._at.cfg.api.workTravelers, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'unlink', work_sys_id: window._at.cfg.workSysId, traveler_sys_id: c.traveler_sys_id }),
        });
        const json = await res.json();
        if (json.status !== 'success') { atT('error', json.message ?? 'Unlink failed'); return; }
        atT('success', `${c.traveler_name} সরানো হয়েছে`);
        _loadBookingTravelers();
        const row = document.querySelector(`[data-conflict-row="${idx}"]`);
        if (row) row.outerHTML = `<p class="text-xs text-gray-400 mb-2"><i class="fas fa-rotate mr-1 text-amber-500"></i>সরানো হয়েছে — নিচের তালিকা থেকে এক্সট্র্যাক্ট হওয়া প্যাসেঞ্জারকে Add করুন</p>`;
        document.querySelectorAll(`[data-conflict-idx="${idx}"]`).forEach(b => b.closest('.flex.gap-2')?.remove());
    } catch { atT('error', 'Network error'); }
};

window.atBLinkMatchedTraveler = async function(idx) {
    const r = (window._at._travelerMatchResults ?? [])[idx];
    if (!r || !r.traveler_sys_id) return;
    try {
        const res = await fetch(window._at.cfg.api.workTravelers, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'link', work_sys_id: window._at.cfg.workSysId, traveler_sys_id: r.traveler_sys_id }),
        });
        const json = await res.json();
        if (json.status === 'success') {
            atT('success', `${r.traveler_name ?? 'Traveler'} booking-এ যোগ হয়েছে`);
            const row = document.querySelector(`[data-traveler-row="${idx}"] td:last-child`);
            if (row) row.innerHTML = '<span class="text-xs text-gray-300"><i class="fas fa-check"></i></span>';
            _loadBookingTravelers();
        } else atT('error', json.message ?? 'Link failed');
    } catch { atT('error', 'Network error'); }
};

window.atBAddNewTraveler = function(idx) {
    const r = (window._at._travelerMatchResults ?? [])[idx];
    if (!r) return;
    const p = r.extracted ?? {};
    const name = p.name || [p.given_name, p.surname].filter(Boolean).join(' ') || '';
    // The real "Add Traveler" flow (openNewTravelerModal, in show-works.php)
    // is passport-scan-driven — it extracts everything from an uploaded
    // passport image/PDF, there's no plain-fields form to pre-fill. A
    // Booking Copy only gives us text (name/passport_no/dob, no scanned
    // passport), so the cleanest handoff is: open that modal so the user can
    // upload the passport themselves, and tell them who to add.
    document.getElementById('atTravelerMatchModal')?.remove();
    if (typeof window.openNewTravelerModal === 'function') {
        window.openNewTravelerModal();
        atT('success', name ? `"${name}"-এর পাসপোর্ট স্ক্যান আপলোড করে Traveler যোগ করুন` : 'পাসপোর্ট স্ক্যান আপলোড করে নতুন Traveler যোগ করুন');
    } else {
        atT('error', 'Traveler add করার ফর্ম খুঁজে পাওয়া যায়নি — Travelers সেকশন থেকে ম্যানুয়ালি যোগ করুন');
    }
};

// ── Mismatch resolution modal (booking_copy vs existing) ────────
window._showBookingMismatchModal = function(bSysId, mismatches, extractedData) {
    const old = document.getElementById('atBookingMismatchModal');
    if (old) old.remove();

    const rows = mismatches.map((m, i) => `
        <div class="border border-amber-100 rounded-lg p-2.5 bg-amber-50 mb-2">
            <p class="text-xs font-bold text-amber-700 mb-1.5">${_e(m.label)}</p>
            <div class="grid grid-cols-2 gap-2">
                <label class="flex items-start gap-1.5 cursor-pointer text-xs bg-white rounded-lg p-2 border border-gray-200">
                    <input type="radio" name="atbm-${i}" value="existing" checked class="mt-0.5">
                    <span><span class="text-gray-400 block text-[10px] uppercase font-bold">বর্তমান</span>${_e(String(m.existing ?? '—'))}</span>
                </label>
                <label class="flex items-start gap-1.5 cursor-pointer text-xs bg-white rounded-lg p-2 border border-indigo-200">
                    <input type="radio" name="atbm-${i}" value="extracted" class="mt-0.5">
                    <span><span class="text-indigo-400 block text-[10px] uppercase font-bold">Booking Copy</span>${_e(String(m.extracted ?? '—'))}</span>
                </label>
            </div>
        </div>`).join('');

    const modal = document.createElement('div');
    modal.id = 'atBookingMismatchModal';
    modal.className = 'fixed inset-0 z-[80] flex items-center justify-center p-4';
    modal.style.background = 'rgba(0,0,0,.45)';
    modal.innerHTML = `
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[85vh] overflow-y-auto">
        <div class="flex items-center justify-between p-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-triangle-exclamation mr-2 text-amber-500"></i>Booking Copy-এর সাথে তারতম্য</h3>
            <button onclick="document.getElementById('atBookingMismatchModal').remove()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4">
            <p class="text-xs text-gray-400 mb-3">প্রতিটা field-এ কোনটা রাখবেন বেছে দিন।</p>
            ${rows}
            <button onclick="_applyBookingMismatchResolution('${_e(bSysId)}', ${JSON.stringify(mismatches).replace(/"/g,'&quot;')})"
                class="w-full mt-2 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold transition">
                <i class="fas fa-check mr-1.5"></i>Apply
            </button>
        </div>
    </div>`;
    document.body.appendChild(modal);
};

window._applyBookingMismatchResolution = async function(bSysId, mismatches) {
    const resolutions = mismatches.map((m, i) => {
        const picked = document.querySelector(`input[name="atbm-${i}"]:checked`)?.value ?? 'existing';
        return { field: m.field, value: picked === 'extracted' ? m.extracted : m.existing };
    });
    try {
        const json = await window._atApi({ action:'resolve_booking_file', booking_sys_id:bSysId, resolutions });
        if (json.status === 'success') {
            atT('success', 'আপডেট হয়েছে');
            document.getElementById('atBookingMismatchModal')?.remove();
            await window._atReload();
            const b = (window._at.data?.at_bookings ?? []).find(x => x.sys_id === bSysId);
            if (b) { _renderBBuilder(b); _loadBookingTravelers(); }
        } else atT('error', json.message);
    } catch { atT('error', 'Network error'); }
};

// ── Conversation discrepancy modal (informational) ──────────────
window._showConversationDiscrepancyModal = function(extracted) {
    const old = document.getElementById('atConvDiscrepModal');
    if (old) old.remove();
    const items = (extracted.discrepancies ?? []).map(d => `<li class="text-xs text-red-600 mb-1">• ${_e(d)}</li>`).join('');
    const modal = document.createElement('div');
    modal.id = 'atConvDiscrepModal';
    modal.className = 'fixed inset-0 z-[80] flex items-center justify-center p-4';
    modal.style.background = 'rgba(0,0,0,.45)';
    modal.innerHTML = `
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[85vh] overflow-y-auto">
        <div class="flex items-center justify-between p-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-triangle-exclamation mr-2 text-red-500"></i>Conversation Discrepancies</h3>
            <button onclick="document.getElementById('atConvDiscrepModal').remove()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4">
            ${extracted.transcript ? `<div class="mb-3 bg-gray-50 rounded-lg p-2.5 text-xs text-gray-600 max-h-32 overflow-y-auto whitespace-pre-wrap">${_e(extracted.transcript)}</div>` : ''}
            <ul>${items || '<li class="text-xs text-gray-400">বিস্তারিত পাওয়া যায়নি</li>'}</ul>
        </div>
    </div>`;
    document.body.appendChild(modal);
};

// ── Voice recording for Client Verification (same pattern as mindboard) ──
window._at.bRecorders = window._at.bRecorders ?? {};
window.atBRecToggle = async function(bSysId) {
    // New (unsaved) booking → bSysId is null; use the same 'new' id the
    // attachment HTML uses (_bAttachmentsHtml's idKey) for both the
    // recorder-state key and the button element id.
    const recKey = bSysId ?? 'new';
    const state = window._at.bRecorders[recKey];
    if (state?.recording) { state.recorder.stop(); return; }

    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        const chunks = [];
        const recorder = new MediaRecorder(stream);
        recorder.ondataavailable = e => { if (e.data.size > 0) chunks.push(e.data); };
        recorder.onstop = async () => {
            stream.getTracks().forEach(t => t.stop());
            window._at.bRecorders[recKey].recording = false;
            const btn = document.getElementById(`at-b-rec-btn-${recKey}`);
            if (btn) btn.classList.remove('bg-red-100', 'text-red-600');
            const blob = new Blob(chunks, { type: 'audio/webm' });
            const file = new File([blob], 'voice_' + Date.now() + '.webm', { type: 'audio/webm' });
            const fakeInput = { files: [file], value: '' };
            if (bSysId) await atBUploadFile(bSysId, 'client_conversation', fakeInput);
            else await atBUploadNewFile('client_conversation', fakeInput);
        };
        recorder.start();
        window._at.bRecorders[recKey] = { recorder, recording: true };
        const btn = document.getElementById(`at-b-rec-btn-${recKey}`);
        if (btn) btn.classList.add('bg-red-100', 'text-red-600');
    } catch (e) {
        console.error('Mic error:', e);
        alert('Microphone access denied');
    }
};

window.atMoveToConfirmation = async function(bSysId) {
    if (!confirm('Move this booking to Confirmation?')) return;
    try {
        const json = await window._atApi({ action:'add_to_confirmation', booking_sys_id: bSysId });
        if (json.status === 'success') {
            atT('success','Moved to Confirmation!');
            await window._atReload();
            const btn = document.querySelector('.at-tab[data-tab="confirmation"]');
            if (btn) window._atSwitchTab('confirmation', btn);
        } else { atT('error', json.message); }
    } catch { atT('error','Network error'); }
};