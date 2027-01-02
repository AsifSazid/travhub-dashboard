<?php
// PATH: /pages/document-requests-widget.php
// F1 — Employee Document Request System: shared embeddable widget
// (request form + own request list). Extracted out of
// pages/document-requests.php so the same UI can be embedded on
// pages/my-pms.php and pages/my-profile.php without duplicating the
// JS logic in three places.
//
// Caller contract: before including this file, the caller must have
// already run authenticate.php and defined:
//   $myId      — $_SESSION['user_id']
//   $API_BASE  — absolute base URL (from ../ippath.txt), no trailing slash
//
// Optional: set $docReqModalOnly = true before including this file to
// skip rendering the "Document Requests" heading/button/list block —
// used by pages (e.g. my-pms.php) that have their own icon-button UI
// and only want the New Request modal + JS (window.DocReqWidget)
// available to drive from their own buttons.
//
// This file renders a <div> block + a hidden modal + a <script> tag.
// It does NOT render <html>/<head>/<body>/header/aside — the caller's
// own page layout (and the shared ../elements/header.php + aside.php)
// stays in charge of that.
$docReqModalOnly = $docReqModalOnly ?? false;
?>
<div class="max-w-3xl mx-auto px-4 py-6 <?= $docReqModalOnly ? 'hidden' : '' ?>" id="docReqWidgetRoot">
    <div class="flex items-center justify-between mb-1">
        <h2 class="text-lg font-bold text-gray-800">Document Requests</h2>
    </div>
    <p class="text-sm text-gray-500 mb-6">Request HR documents (NOC, Salary Certificate, Appointment Letter, Experience Certificate) and download them once approved.</p>

    <!-- New request button -->
    <button id="newReqBtn" class="mb-6 px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
        + New Request
    </button>

    <!-- Request list -->
    <div id="reqList" class="space-y-3"></div>
</div>

<!-- New request modal -->
<div id="reqModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">New Document Request</h2>
            <button id="closeModalBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-4">
            <div id="formError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Document Type</label>
                <select id="docType" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="noc">NOC (No Objection Certificate)</option>
                    <option value="salary_certificate">Salary Certificate</option>
                    <option value="appointment_letter">Appointment Letter</option>
                    <option value="experience_certificate">Experience Certificate</option>
                </select>
            </div>

            <!-- NOC fields -->
            <div id="fields_noc" class="space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Purpose</label>
                    <select id="noc_purpose" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="visa">Visa</option>
                        <option value="bank">Bank</option>
                        <option value="education">Education</option>
                        <option value="travel">Travel</option>
                        <option value="govt">Government office</option>
                        <option value="resigned">Resigned (post-employment)</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div id="noc_other_wrap" class="hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Please specify</label>
                    <input type="text" id="noc_other_reason" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div id="noc_dates_wrap" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Valid From</label>
                        <input type="date" id="noc_date_from" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Valid To</label>
                        <input type="date" id="noc_date_to" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
            </div>

            <!-- Salary certificate fields -->
            <div id="fields_salary_certificate" class="hidden grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Period From (optional)</label>
                    <input type="month" id="sal_date_from" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Period To (optional)</label>
                    <input type="month" id="sal_date_to" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>

            <!-- Appointment letter fields -->
            <div id="fields_appointment_letter" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">Letter Type</label>
                <select id="appt_letter_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="permanent">Permanent</option>
                    <option value="probationary">Probationary</option>
                    <option value="intern">Intern</option>
                </select>
            </div>

            <!-- Reason (all types) -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Reason (optional)</label>
                <textarea id="reason" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
            </div>

            <!-- Generation mode -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Copy Type</label>
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-1.5">
                        <input type="radio" name="genMode" value="system" checked> System-generated (instant, computer-signed)
                    </label>
                    <label class="flex items-center gap-1.5">
                        <input type="radio" name="genMode" value="manual"> Manual (signed &amp; sealed copy, HR will print and scan)
                    </label>
                </div>
            </div>
        </div>
        <div class="p-5 border-t flex justify-end gap-2">
            <button id="cancelBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="submitBtn" class="px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Submit Request</button>
        </div>
    </div>
</div>

<script>
(function() {
    // Wrapped in an IIFE so this widget can be safely included more than
    // once per app lifecycle (e.g. a page that already defines its own
    // API_BASE elsewhere) without redeclaring top-level consts.
    const DOCREQ_API_BASE = "<?= $API_BASE ?>";
    const DOCREQ_API = DOCREQ_API_BASE + '/api/document-requests/endpoints.php';
    const DOCREQ_MY_ID = <?php echo json_encode($myId); ?>;

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    const docLabels = {
        noc: 'NOC', salary_certificate: 'Salary Certificate',
        appointment_letter: 'Appointment Letter', experience_certificate: 'Experience Certificate'
    };
    const statusColors = {
        pending: 'bg-amber-100 text-amber-700', approved: 'bg-green-100 text-green-700', rejected: 'bg-red-100 text-red-700'
    };

    async function loadRequests() {
        const res = await fetch(`${DOCREQ_API}?action=my_requests`);
        const json = await res.json();
        const list = document.getElementById('reqList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-10">No requests yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(r => {
            const label = escapeHtml(docLabels[r.document_type] ?? r.document_type);
            const badge = statusColors[r.status] ?? 'bg-gray-100 text-gray-600';
            let downloadBtn = '';
            if (r.can_download) {
                const genPage = {
                    noc: 'generate-noc.php', salary_certificate: 'generate-salary-certificate.php',
                    appointment_letter: 'generate-appointment-letter.php', experience_certificate: 'generate-experience-certificate.php'
                }[r.document_type];
                downloadBtn = `<a href="${genPage}?employee_id=${encodeURIComponent(DOCREQ_MY_ID)}&request_sys_id=${encodeURIComponent(r.sys_id)}" target="_blank" class="text-xs font-semibold text-indigo-600 hover:underline">Download</a>`;
            }
            const rejectedNote = r.status === 'rejected' && r.rejection_reason
                ? `<p class="text-xs text-red-600 mt-1">Reason: ${escapeHtml(r.rejection_reason)}</p>` : '';
            return `
                <div class="bg-white border border-gray-200 rounded-xl p-4 flex justify-between items-start">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-sm text-gray-800">${label}</span>
                            <span class="text-[11px] px-2 py-0.5 rounded-full ${badge}">${escapeHtml(r.status)}</span>
                        </div>
                        <p class="text-xs text-gray-400 mt-1">${escapeHtml(r.sys_id)} &middot; ${escapeHtml(r.created_at)}</p>
                        ${rejectedNote}
                    </div>
                    ${downloadBtn}
                </div>`;
        }).join('');
    }

    // Opens the "New Request" modal, optionally pre-selecting a document
    // type (e.g. 'noc', 'salary_certificate', 'appointment_letter').
    // Exposed on window so other buttons on the embedding page (quick
    // action tiles on my-pms.php / my-profile.php) can trigger this
    // widget's modal directly instead of duplicating the form markup.
    function openNewRequest(docType) {
        if (docType) {
            const sel = document.getElementById('docType');
            sel.value = docType;
            sel.dispatchEvent(new Event('change'));
        }
        document.getElementById('reqModal').classList.remove('hidden');
    }
    window.DocReqWidget = { openNewRequest };

    document.getElementById('newReqBtn').onclick = () => openNewRequest();
    document.getElementById('closeModalBtn').onclick = document.getElementById('cancelBtn').onclick =
        () => document.getElementById('reqModal').classList.add('hidden');

    document.getElementById('docType').addEventListener('change', e => {
        ['noc', 'salary_certificate', 'appointment_letter'].forEach(t => {
            document.getElementById(`fields_${t}`)?.classList.toggle('hidden', t !== e.target.value);
        });
    });
    document.getElementById('noc_purpose').addEventListener('change', e => {
        document.getElementById('noc_other_wrap').classList.toggle('hidden', e.target.value !== 'other');
        document.getElementById('noc_dates_wrap').classList.toggle('hidden', e.target.value === 'resigned');
    });

    document.getElementById('submitBtn').onclick = async () => {
        const docType = document.getElementById('docType').value;
        const genMode = document.querySelector('input[name="genMode"]:checked').value;
        const errBox = document.getElementById('formError');
        errBox.classList.add('hidden');

        let fields = { reason: document.getElementById('reason').value.trim() };
        if (docType === 'noc') {
            fields.purpose = document.getElementById('noc_purpose').value;
            fields.other_reason = document.getElementById('noc_other_reason').value.trim();
            fields.date_from = document.getElementById('noc_date_from').value;
            fields.date_to = document.getElementById('noc_date_to').value;
        } else if (docType === 'salary_certificate') {
            fields.date_from = document.getElementById('sal_date_from').value;
            fields.date_to = document.getElementById('sal_date_to').value;
        } else if (docType === 'appointment_letter') {
            fields.letter_type = document.getElementById('appt_letter_type').value;
        }

        const res = await fetch(`${DOCREQ_API}?action=submit`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ document_type: docType, fields, generation_mode: genMode })
        });
        const json = await res.json();
        if (json.status !== 'success') {
            errBox.textContent = json.message;
            errBox.classList.remove('hidden');
            return;
        }
        document.getElementById('reqModal').classList.add('hidden');
        loadRequests();
        document.getElementById('docReqWidgetRoot').dispatchEvent(
            new CustomEvent('docreq:submitted', { bubbles: true, detail: { docType } })
        );
    };

    loadRequests();
})();
</script>
