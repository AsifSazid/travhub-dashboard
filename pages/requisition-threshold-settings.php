<?php
// PATH: /pages/requisition-threshold-settings.php
// F2 Phase 1 — super-admin-only tier threshold settings for the
// Asset/Requisition Request System. Gated the same way the API is
// (role='0' direct check), not the granular permission system.

include_once('./authenticate.php');

if ((string)($_SESSION['role'] ?? '') !== '0') {
    http_response_code(403);
    echo '<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
            <h2 style="color:#dc2626;">Access Restricted</h2>
            <p>This page is super-admin only.</p>
          </div>';
    exit;
}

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
<title>Requisition Tier Thresholds — Settings</title>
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
    <h1 class="text-xl font-bold text-gray-800 mb-1">Requisition Tier Thresholds</h1>
    <p class="text-sm text-gray-500 mb-6">
        Controls which amount routes a requisition to HR (Tier 1), Managing Director (Tier 2),
        or the Directors (Tier 3). Every change here is logged below with who changed it and why.
    </p>

    <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 mb-6">
        <div id="formError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3 mb-4"></div>
        <div id="formSuccess" class="hidden text-sm text-green-700 bg-green-50 border border-green-200 rounded-lg p-3 mb-4"></div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier 1 max (৳) — HR can approve up to this</label>
                <input type="number" id="tier1Max" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier 2 max (৳) — MD can approve up to this</label>
                <input type="number" id="tier2Max" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>
        <p class="text-xs text-gray-400 mb-4">Anything above Tier 2 max routes to Tier 3 (Directors).</p>

        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1">Reason for this change (who asked, why)</label>
            <input type="text" id="requestedByNote" placeholder="e.g. at the Chairman's request, decided in 2027 Q1 meeting" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>

        <button id="saveBtn" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
            Save Thresholds
        </button>
    </div>

    <h2 class="text-base font-bold text-gray-800 mb-3">Change History</h2>
    <div id="auditList" class="space-y-2"></div>
</div>
</main>
<?php include '../elements/floating-menus.php'; ?>

<script>
(function() {
    const API_BASE = "<?= $API_BASE ?>";
    const API = API_BASE + '/api/requisitions/threshold-settings.php';

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    async function loadCurrent() {
        const res = await fetch(`${API}?action=get`);
        const json = await res.json();
        if (json.status === 'success') {
            document.getElementById('tier1Max').value = json.data.tier1_max;
            document.getElementById('tier2Max').value = json.data.tier2_max;
        }
    }

    async function loadAudit() {
        const res = await fetch(`${API}?action=audit`);
        const json = await res.json();
        const list = document.getElementById('auditList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-6">No changes yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(a => `
            <div class="bg-white border border-gray-200 rounded-xl p-4 text-sm">
                <p class="text-gray-800">
                    Tier 1: ৳${Number(a.old_tier1_max).toLocaleString()} &rarr; ৳${Number(a.new_tier1_max).toLocaleString()}
                    &middot; Tier 2: ৳${Number(a.old_tier2_max).toLocaleString()} &rarr; ৳${Number(a.new_tier2_max).toLocaleString()}
                </p>
                <p class="text-xs text-gray-400 mt-1">${escapeHtml(a.changed_by)} &middot; ${escapeHtml(a.created_at)}</p>
                ${a.requested_by_note ? `<p class="text-xs text-gray-600 mt-1">${escapeHtml(a.requested_by_note)}</p>` : ''}
            </div>`).join('');
    }

    document.getElementById('saveBtn').onclick = async () => {
        const tier1Max = parseFloat(document.getElementById('tier1Max').value) || 0;
        const tier2Max = parseFloat(document.getElementById('tier2Max').value) || 0;
        const requestedByNote = document.getElementById('requestedByNote').value.trim();
        const errBox = document.getElementById('formError');
        const okBox = document.getElementById('formSuccess');
        errBox.classList.add('hidden');
        okBox.classList.add('hidden');

        const res = await fetch(`${API}?action=update`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tier1_max: tier1Max, tier2_max: tier2Max, requested_by_note: requestedByNote })
        });
        const json = await res.json();
        if (json.status !== 'success') {
            errBox.textContent = json.message;
            errBox.classList.remove('hidden');
            return;
        }
        okBox.textContent = 'Thresholds updated.';
        okBox.classList.remove('hidden');
        document.getElementById('requestedByNote').value = '';
        loadAudit();
    };

    loadCurrent();
    loadAudit();
})();
</script>

<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
