<?php
// PATH: /pages/purchases.php
// F3 — General Purchasing Vendors: record a purchase against an approved
// requisition (linking it to a vendor), manage general-purchasing
// vendors, and upload/view invoices against a purchase. Gated the same
// way requisition approval is gated -- anyone who can approve at least
// one requisition tier can record purchases/upload invoices (recording
// a purchase is a continuation of the approval workflow).

include_once('./authenticate.php');
require_once __DIR__ . '/../server/db_connection.php';
require_once __DIR__ . '/../server/requisition_permissions.php';

requireAnyRequisitionApprovalAccess($pdo, false);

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
<title>Purchases &amp; Vendors</title>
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
    <h2 class="text-lg font-bold text-gray-800 mb-1">Purchases &amp; Vendors</h2>
    <p class="text-sm text-gray-500 mb-6">Record a purchase against an approved requisition, link it to the vendor it was bought from, and attach the invoice.</p>

    <!-- Approved requisitions awaiting purchase -->
    <h3 class="text-sm font-bold text-gray-700 mb-2">Approved — Awaiting Purchase</h3>
    <div id="awaitingList" class="space-y-2 mb-8"></div>

    <!-- Purchase records -->
    <div class="flex items-center justify-between mb-2">
        <h3 class="text-sm font-bold text-gray-700">Purchase Records</h3>
        <button id="manageVendorsBtn" class="text-sm text-indigo-600 hover:underline font-semibold">Manage Vendors</button>
    </div>
    <div id="purchaseList" class="space-y-2"></div>
</div>

<!-- Record purchase modal -->
<div id="recordModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">Record Purchase</h2>
            <button id="closeRecordBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-4">
            <div id="recordError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>
            <p id="recordItemLabel" class="text-sm font-semibold text-gray-800"></p>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Vendor</label>
                <select id="recordVendor" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">Loading vendors...</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Purchased Amount (৳)</label>
                    <input type="number" id="recordAmount" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Purchase Date</label>
                    <input type="date" id="recordDate" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Notes (optional)</label>
                <textarea id="recordNotes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
            </div>
        </div>
        <div class="p-5 border-t flex justify-end gap-2">
            <button id="cancelRecordBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="submitRecordBtn" class="px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Save Purchase</button>
        </div>
    </div>
</div>

<!-- Invoices modal -->
<div id="invoiceModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">Invoices</h2>
            <button id="closeInvoiceBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-3">
            <div id="invoiceError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>
            <div id="invoiceList" class="space-y-2"></div>
            <div class="pt-3 border-t">
                <label class="block text-sm font-medium text-gray-700 mb-1">Upload Invoice (pdf, jpg, png)</label>
                <input type="file" id="invoiceFile" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-sm">
                <button id="uploadInvoiceBtn" class="mt-2 px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Upload</button>
            </div>
        </div>
    </div>
</div>

<!-- Manage vendors modal -->
<div id="vendorModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">General Purchasing Vendors</h2>
            <button id="closeVendorBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-3">
            <div id="vendorList" class="space-y-2 mb-4"></div>
            <div class="pt-3 border-t space-y-3">
                <h3 class="text-sm font-bold text-gray-700">Add Vendor</h3>
                <div id="vendorError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>
                <input type="text" id="vendorName" placeholder="Vendor name (e.g. Star Tech)" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <input type="text" id="vendorCategory" placeholder="Category (e.g. Electronics)" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <input type="text" id="vendorPhone" placeholder="Phone (optional)" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <input type="text" id="vendorEmail" placeholder="Email (optional)" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <textarea id="vendorAddress" placeholder="Address (optional)" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                <button id="addVendorBtn" class="px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Add Vendor</button>
            </div>
        </div>
    </div>
</div>

</main>
<?php include '../elements/floating-menus.php'; ?>

<script>
(function() {
    const API_BASE = "<?= $API_BASE ?>";
    const API = API_BASE + '/api/purchases/endpoints.php';
    let activeRequisitionForRecord = null;
    let activePurchaseForInvoice = null;

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }
    const tierLabels = { 1: 'Tier 1 (HR)', 2: 'Tier 2 (MD)', 3: 'Tier 3 (Directors)' };

    async function loadAwaiting() {
        const res = await fetch(`${API}?action=purchasable_requisitions`);
        const json = await res.json();
        const list = document.getElementById('awaitingList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-6">Nothing awaiting purchase right now.</p>';
            return;
        }
        list.innerHTML = json.data.map(r => `
            <div class="bg-white border border-gray-200 rounded-xl p-4 flex justify-between items-center flex-wrap gap-2">
                <div>
                    <span class="font-semibold text-sm text-gray-800">${escapeHtml(r.item_name)}</span>
                    <span class="text-[11px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 ml-2">${tierLabels[r.tier] ?? ''}</span>
                    <p class="text-xs text-gray-400 mt-1">${escapeHtml(r.employee_name || r.employee_sys_id)} &middot; ৳${Number(r.estimated_cost).toLocaleString()} &times; ${r.quantity} &middot; ${escapeHtml(r.sys_id)}</p>
                </div>
                <button data-sys-id="${escapeHtml(r.sys_id)}" data-item="${escapeHtml(r.item_name)}" data-cost="${r.estimated_cost}"
                    class="recordBtn px-3 py-1.5 text-xs bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Record Purchase</button>
            </div>`).join('');
        document.querySelectorAll('.recordBtn').forEach(btn => btn.addEventListener('click', () => openRecord(btn.dataset.sysId, btn.dataset.item, btn.dataset.cost)));
    }

    async function loadVendorsIntoSelect() {
        const res = await fetch(`${API}?action=vendors&category=general_purchasing`);
        const json = await res.json();
        const sel = document.getElementById('recordVendor');
        if (json.status !== 'success' || !json.data.length) {
            sel.innerHTML = '<option value="">No vendors yet — add one via Manage Vendors</option>';
            return;
        }
        sel.innerHTML = json.data.map(v => `<option value="${escapeHtml(v.sys_id)}">${escapeHtml(v.name)}${v.purchasing_category ? ' (' + escapeHtml(v.purchasing_category) + ')' : ''}</option>`).join('');
    }

    function openRecord(sysId, itemName, estimatedCost) {
        activeRequisitionForRecord = sysId;
        document.getElementById('recordItemLabel').textContent = itemName;
        document.getElementById('recordAmount').value = estimatedCost;
        document.getElementById('recordDate').value = new Date().toISOString().slice(0, 10);
        document.getElementById('recordNotes').value = '';
        document.getElementById('recordError').classList.add('hidden');
        document.getElementById('recordModal').classList.remove('hidden');
        loadVendorsIntoSelect();
    }
    document.getElementById('closeRecordBtn').onclick = document.getElementById('cancelRecordBtn').onclick =
        () => document.getElementById('recordModal').classList.add('hidden');

    document.getElementById('submitRecordBtn').onclick = async () => {
        const vendor_sys_id = document.getElementById('recordVendor').value;
        const purchased_amount = parseFloat(document.getElementById('recordAmount').value) || 0;
        const purchase_date = document.getElementById('recordDate').value;
        const notes = document.getElementById('recordNotes').value.trim();
        const errBox = document.getElementById('recordError');
        errBox.classList.add('hidden');

        const res = await fetch(`${API}?action=record`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ requisition_sys_id: activeRequisitionForRecord, vendor_sys_id, purchased_amount, purchase_date, notes })
        });
        const json = await res.json();
        if (json.status !== 'success') { errBox.textContent = json.message; errBox.classList.remove('hidden'); return; }
        document.getElementById('recordModal').classList.add('hidden');
        loadAwaiting();
        loadPurchases();
    };

    async function loadPurchases() {
        const res = await fetch(`${API}?action=list`);
        const json = await res.json();
        const list = document.getElementById('purchaseList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-6">No purchases recorded yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(p => `
            <div class="bg-white border border-gray-200 rounded-xl p-4 flex justify-between items-center flex-wrap gap-2">
                <div>
                    <span class="font-semibold text-sm text-gray-800">${escapeHtml(p.item_name)}</span>
                    <span class="text-xs text-gray-400 ml-2">from ${escapeHtml(p.vendor_name || p.vendor_sys_id)}</span>
                    <p class="text-xs text-gray-400 mt-1">${escapeHtml(p.employee_name || p.employee_sys_id)} &middot; ৳${Number(p.purchased_amount).toLocaleString()} &middot; ${escapeHtml(p.purchase_date)}</p>
                    ${p.notes ? `<p class="text-xs text-gray-500 mt-1">${escapeHtml(p.notes)}</p>` : ''}
                </div>
                <button data-sys-id="${escapeHtml(p.sys_id)}" class="invoiceBtn px-3 py-1.5 text-xs bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 font-semibold">
                    Invoices (${p.invoice_count})
                </button>
            </div>`).join('');
        document.querySelectorAll('.invoiceBtn').forEach(btn => btn.addEventListener('click', () => openInvoices(btn.dataset.sysId)));
    }

    async function openInvoices(purchaseSysId) {
        activePurchaseForInvoice = purchaseSysId;
        document.getElementById('invoiceError').classList.add('hidden');
        document.getElementById('invoiceFile').value = '';
        document.getElementById('invoiceModal').classList.remove('hidden');
        await loadInvoices();
    }
    async function loadInvoices() {
        const res = await fetch(`${API}?action=invoices&purchase_sys_id=${encodeURIComponent(activePurchaseForInvoice)}`);
        const json = await res.json();
        const list = document.getElementById('invoiceList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-4">No invoices uploaded yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(inv => `
            <div class="bg-gray-50 rounded-lg p-3 flex justify-between items-center">
                <span class="text-sm text-gray-700">${escapeHtml(inv.file_name)}</span>
                <span class="text-xs text-gray-400">${escapeHtml(inv.created_at)}</span>
            </div>`).join('');
    }
    document.getElementById('closeInvoiceBtn').onclick = () => document.getElementById('invoiceModal').classList.add('hidden');
    document.getElementById('uploadInvoiceBtn').onclick = async () => {
        const fileInput = document.getElementById('invoiceFile');
        const errBox = document.getElementById('invoiceError');
        errBox.classList.add('hidden');
        if (!fileInput.files.length) { errBox.textContent = 'Select a file first.'; errBox.classList.remove('hidden'); return; }

        const fd = new FormData();
        fd.append('action', 'invoice_upload');
        fd.append('purchase_sys_id', activePurchaseForInvoice);
        fd.append('file', fileInput.files[0]);

        const res = await fetch(`${API}?action=invoice_upload`, { method: 'POST', body: fd });
        const json = await res.json();
        if (json.status !== 'success') { errBox.textContent = json.message; errBox.classList.remove('hidden'); return; }
        fileInput.value = '';
        loadInvoices();
        loadPurchases();
    };

    // ── MANAGE VENDORS ───────────────────────────────────────
    document.getElementById('manageVendorsBtn').onclick = () => {
        document.getElementById('vendorModal').classList.remove('hidden');
        loadVendorManageList();
    };
    document.getElementById('closeVendorBtn').onclick = () => document.getElementById('vendorModal').classList.add('hidden');

    async function loadVendorManageList() {
        const res = await fetch(`${API}?action=vendors&category=general_purchasing`);
        const json = await res.json();
        const list = document.getElementById('vendorList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-4">No vendors yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(v => `
            <div class="bg-gray-50 rounded-lg p-3">
                <span class="font-semibold text-sm text-gray-800">${escapeHtml(v.name)}</span>
                ${v.purchasing_category ? `<span class="text-xs text-gray-400 ml-2">${escapeHtml(v.purchasing_category)}</span>` : ''}
            </div>`).join('');
    }

    document.getElementById('addVendorBtn').onclick = async () => {
        const name = document.getElementById('vendorName').value.trim();
        const purchasing_category = document.getElementById('vendorCategory').value.trim();
        const phone = document.getElementById('vendorPhone').value.trim();
        const email = document.getElementById('vendorEmail').value.trim();
        const address = document.getElementById('vendorAddress').value.trim();
        const errBox = document.getElementById('vendorError');
        errBox.classList.add('hidden');

        const res = await fetch(`${API}?action=vendor_create`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name, purchasing_category, phone, email, address })
        });
        const json = await res.json();
        if (json.status !== 'success') { errBox.textContent = json.message; errBox.classList.remove('hidden'); return; }
        document.getElementById('vendorName').value = '';
        document.getElementById('vendorCategory').value = '';
        document.getElementById('vendorPhone').value = '';
        document.getElementById('vendorEmail').value = '';
        document.getElementById('vendorAddress').value = '';
        loadVendorManageList();
    };

    loadAwaiting();
    loadPurchases();
})();
</script>

<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
