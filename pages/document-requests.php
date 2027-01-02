<?php
// PATH: /pages/document-requests.php
// F1 — Employee Document Request System: employee-facing request form +
// own request list/download. Every logged-in employee can access this for
// themselves (no HR permission needed to request their own documents).

include_once('./authenticate.php');

$myId   = $_SESSION['user_id'] ?? '';
$myName = $_SESSION['user_name'] ?? '';

$ip_port  = @file_get_contents('../ippath.txt');
if (empty($ip_port)) { $ip_port = "https://dev.travhub.com.bd/"; }
$ip_port  = rtrim($ip_port, '/') . '/';
$API_BASE = rtrim($ip_port, '/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Document Requests</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-gray-50 font-sans min-h-screen">
<?php include '../elements/header.php'; ?>
<?php include '../elements/aside.php'; ?>

<main id="mainContent" class="pt-16 pl-64 transition-all duration-300">
<div class="max-w-3xl mx-auto px-4 py-6">
    <h1 class="text-xl font-bold text-gray-800 mb-1">Document Requests</h1>
    <p class="text-sm text-gray-500 mb-6">Request HR documents (NOC, Salary Certificate, Appointment Letter, Experience Certificate) and download them once approved.</p>

    <!-- New request button -->
    <button id="newReqBtn" class="mb-6 px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
        + New Request
    </button>

    <!-- Request list -->
    <div id="reqList" class="space-y-3"></div>
</div>
</main>
<?php include '../elements/floating-menus.php'; ?>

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
const API_BASE = "<?= $API_BASE ?>";
const API = API_BASE + '/api/document-requests/endpoints.php';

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
    const res = await fetch(`${API}?action=my_requests`);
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
            downloadBtn = `<a href="${genPage}?employee_id=${encodeURIComponent(window.__myId)}&request_sys_id=${encodeURIComponent(r.sys_id)}" target="_blank" class="text-xs font-semibold text-indigo-600 hover:underline">Download</a>`;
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

document.getElementById('newReqBtn').onclick = () => document.getElementById('reqModal').classList.remove('hidden');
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

    const res = await fetch(`${API}?action=submit`, {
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
};

window.__myId = <?php echo json_encode($myId); ?>;
loadRequests();
</script>
<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
