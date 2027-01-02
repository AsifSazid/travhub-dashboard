<?php
// PATH: /pages/hr-document-requests.php
// F1 — Employee Document Request System: HR approval queue.
// Gated to hr_docs_generate (same permission the generate-*.php files use).

include_once('./authenticate.php');
require_once __DIR__ . '/../server/db_connection.php';
require_once __DIR__ . '/../server/hrm_permissions.php';

requireHrm($pdo, 'hr_docs_generate', false);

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
<title>HR — Document Requests</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-gray-50 font-sans min-h-screen">
<?php include '../elements/header.php'; ?>
<?php include '../elements/aside.php'; ?>

<main id="mainContent" class="pt-16 pl-64 transition-all duration-300">
<div class="max-w-4xl mx-auto px-4 py-6">
    <h1 class="text-xl font-bold text-gray-800 mb-1">Document Requests — HR Queue</h1>
    <p class="text-sm text-gray-500 mb-6">Review, approve, or reject employee document requests.</p>

    <div class="flex gap-2 mb-5">
        <button class="filterBtn px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 text-white" data-status="">All</button>
        <button class="filterBtn px-3 py-1.5 rounded-lg text-xs font-semibold bg-gray-200 text-gray-700" data-status="pending">Pending</button>
        <button class="filterBtn px-3 py-1.5 rounded-lg text-xs font-semibold bg-gray-200 text-gray-700" data-status="approved">Approved</button>
        <button class="filterBtn px-3 py-1.5 rounded-lg text-xs font-semibold bg-gray-200 text-gray-700" data-status="rejected">Rejected</button>
    </div>

    <div id="reqList" class="space-y-3"></div>
</div>
</main>
<?php include '../elements/floating-menus.php'; ?>

<!-- Reject modal -->
<div id="rejectModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
        <h2 class="font-bold text-gray-800 mb-3">Reject Request</h2>
        <label class="block text-sm font-medium text-gray-700 mb-1">Reason (required)</label>
        <textarea id="rejectReason" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mb-4"></textarea>
        <div id="rejectError" class="hidden text-xs text-red-600 mb-3"></div>
        <div class="flex justify-end gap-2">
            <button id="rejectCancelBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="rejectConfirmBtn" class="px-4 py-2 text-sm bg-red-600 text-white rounded-lg hover:bg-red-700 font-semibold">Confirm Reject</button>
        </div>
    </div>
</div>

<!-- Upload scan modal -->
<div id="uploadModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
        <h2 class="font-bold text-gray-800 mb-3">Upload Signed Copy</h2>
        <input type="file" id="scanFile" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-sm mb-4">
        <div id="uploadError" class="hidden text-xs text-red-600 mb-3"></div>
        <div class="flex justify-end gap-2">
            <button id="uploadCancelBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="uploadConfirmBtn" class="px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Upload</button>
        </div>
    </div>
</div>

<script>
const API_BASE = "<?= $API_BASE ?>";
const API = API_BASE + '/api/document-requests/hr-endpoints.php';
let currentFilter = '';
let activeSysId = null;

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

async function loadList() {
    const qs = currentFilter ? `&status=${encodeURIComponent(currentFilter)}` : '';
    const res = await fetch(`${API}?action=list${qs}`);
    const json = await res.json();
    const list = document.getElementById('reqList');
    if (json.status !== 'success' || !json.data.length) {
        list.innerHTML = '<p class="text-sm text-gray-400 text-center py-10">No requests found.</p>';
        return;
    }
    list.innerHTML = json.data.map(r => {
        const label = escapeHtml(docLabels[r.document_type] ?? r.document_type);
        const badge = statusColors[r.status] ?? 'bg-gray-100 text-gray-600';
        const empName = escapeHtml(r.employee_name ?? r.employee_sys_id);
        const modeNote = r.generation_mode === 'manual'
            ? '<span class="text-[11px] text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded">manual/signed</span>' : '';

        let actions = '';
        if (r.status === 'pending') {
            actions = `
                <button class="approveBtn text-xs font-semibold text-green-700 hover:underline" data-sys="${r.sys_id}">Approve</button>
                <button class="rejectBtn text-xs font-semibold text-red-600 hover:underline" data-sys="${r.sys_id}">Reject</button>`;
        } else if (r.status === 'approved' && r.generation_mode === 'manual' && !r.scanned_file_path) {
            actions = `<button class="uploadBtn text-xs font-semibold text-indigo-600 hover:underline" data-sys="${r.sys_id}">Upload Signed Scan</button>`;
        } else if (r.status === 'approved') {
            actions = '<span class="text-xs text-gray-400">Ready for download</span>';
        }

        const rejectedNote = r.status === 'rejected' && r.rejection_reason
            ? `<p class="text-xs text-red-600 mt-1">Reason: ${escapeHtml(r.rejection_reason)}</p>` : '';

        return `
            <div class="bg-white border border-gray-200 rounded-xl p-4">
                <div class="flex justify-between items-start">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-semibold text-sm text-gray-800">${label}</span>
                            <span class="text-[11px] px-2 py-0.5 rounded-full ${badge}">${escapeHtml(r.status)}</span>
                            ${modeNote}
                        </div>
                        <p class="text-xs text-gray-500 mt-1">${empName} &middot; ${escapeHtml(r.sys_id)} &middot; ${escapeHtml(r.created_at)}</p>
                        ${rejectedNote}
                    </div>
                    <div class="flex gap-3 items-center shrink-0">${actions}</div>
                </div>
            </div>`;
    }).join('');

    document.querySelectorAll('.approveBtn').forEach(b => b.onclick = () => approveRequest(b.dataset.sys));
    document.querySelectorAll('.rejectBtn').forEach(b => b.onclick = () => openRejectModal(b.dataset.sys));
    document.querySelectorAll('.uploadBtn').forEach(b => b.onclick = () => openUploadModal(b.dataset.sys));
}

async function approveRequest(sysId) {
    const res = await fetch(`${API}?action=approve`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ sys_id: sysId })
    });
    const json = await res.json();
    alert(json.message);
    if (json.status === 'success') loadList();
}

function openRejectModal(sysId) {
    activeSysId = sysId;
    document.getElementById('rejectReason').value = '';
    document.getElementById('rejectError').classList.add('hidden');
    document.getElementById('rejectModal').classList.remove('hidden');
}
document.getElementById('rejectCancelBtn').onclick = () => document.getElementById('rejectModal').classList.add('hidden');
document.getElementById('rejectConfirmBtn').onclick = async () => {
    const reason = document.getElementById('rejectReason').value.trim();
    const errBox = document.getElementById('rejectError');
    if (!reason) {
        errBox.textContent = 'A reason is required.';
        errBox.classList.remove('hidden');
        return;
    }
    const res = await fetch(`${API}?action=reject`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ sys_id: activeSysId, rejection_reason: reason })
    });
    const json = await res.json();
    if (json.status !== 'success') {
        errBox.textContent = json.message;
        errBox.classList.remove('hidden');
        return;
    }
    document.getElementById('rejectModal').classList.add('hidden');
    loadList();
};

function openUploadModal(sysId) {
    activeSysId = sysId;
    document.getElementById('scanFile').value = '';
    document.getElementById('uploadError').classList.add('hidden');
    document.getElementById('uploadModal').classList.remove('hidden');
}
document.getElementById('uploadCancelBtn').onclick = () => document.getElementById('uploadModal').classList.add('hidden');
document.getElementById('uploadConfirmBtn').onclick = async () => {
    const fileInput = document.getElementById('scanFile');
    const errBox = document.getElementById('uploadError');
    if (!fileInput.files.length) {
        errBox.textContent = 'Please choose a file.';
        errBox.classList.remove('hidden');
        return;
    }
    const fd = new FormData();
    fd.append('action', 'upload-scan');
    fd.append('sys_id', activeSysId);
    fd.append('scan', fileInput.files[0]);

    const res = await fetch(`${API}?action=upload-scan`, { method: 'POST', body: fd });
    const json = await res.json();
    if (json.status !== 'success') {
        errBox.textContent = json.message;
        errBox.classList.remove('hidden');
        return;
    }
    document.getElementById('uploadModal').classList.add('hidden');
    loadList();
};

document.querySelectorAll('.filterBtn').forEach(btn => {
    btn.onclick = () => {
        currentFilter = btn.dataset.status;
        document.querySelectorAll('.filterBtn').forEach(b => {
            b.classList.toggle('bg-indigo-600', b === btn);
            b.classList.toggle('text-white', b === btn);
            b.classList.toggle('bg-gray-200', b !== btn);
            b.classList.toggle('text-gray-700', b !== btn);
        });
        loadList();
    };
});

loadList();
</script>
<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
