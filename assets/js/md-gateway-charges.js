/**
 * TravHub — MdGatewayCharges  (assets/js/md-gateway-charges.js)
 * Manages gateway_charge_rates — per-payment-method surcharge %, used by
 * EPS Gateway settlement (select-payment-method.php / initiate.php).
 * Backed by api/epsgw/charge-rates.php (?action=list|store|toggle|delete).
 * NOTE: this is separate from Bank Charge Rates (bank_charge_rates, managed
 * in Director Dashboard → Settings) — that one covers NPSB/BFTN/RTGS/EFT
 * bank-direct transfers, this one covers EPS Gateway (card/MFS/bank wallet).
 */
const MdGatewayCharges = (() => {
    'use strict';
    const API = `${API_BASE}api/epsgw/charge-rates.php`;
    const METHOD_LABELS = { card: 'Card', mfs: 'MFS', bank: 'Bank', other: 'Other' };
    const isSuperAdmin = () => String(CURRENT_ROLE) === '0';

    function init() { renderShell(); bindEvents(); load(); }

    function renderShell() {
        document.getElementById('mainContent').innerHTML = `
        <div class="px-6 py-6 max-w-screen-xl mx-auto">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-2">
                <div><h1 class="text-2xl font-bold text-[#1A2039]">Gateway Charge Rates</h1>
                    <p class="text-sm text-gray-400 mt-0.5">Surcharge % applied per payment method on EPS Gateway settlements</p></div>
                ${isSuperAdmin() ? `
                <button id="btnAdd" class="flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold bg-[#1A2039] hover:bg-[#252d4a] text-white transition shadow-sm">
                    <i class="fa-solid fa-plus"></i> Add Rate
                </button>` : ''}
            </div>
            ${!isSuperAdmin() ? `<p class="text-xs text-amber-600 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mb-4 inline-block"><i class="fa-solid fa-lock mr-1"></i> Only a super-admin can add, edit, toggle or delete rates. You can view the current configuration below.</p>` : ''}

            <div id="tabContent" class="mt-4"></div>
        </div>

        <!-- Rate Modal -->
        <div id="gcModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
          <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <h2 id="gcModalTitle" class="text-lg font-bold text-[#1A2039]">Add Rate</h2>
                <button onclick="thCloseModal('gcModal')" class="text-gray-400 hover:text-gray-600 w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100"><i class="fa-solid fa-times"></i></button>
            </div>
            <div class="px-6 py-5 space-y-4">
                <input type="hidden" id="gcSysId">
                <div>
                    <label class="th-label">Payment Method Type <span class="text-red-500">*</span></label>
                    <select id="gcMethodType" class="th-input">
                        <option value="card">Card</option>
                        <option value="mfs">MFS (bKash/Nagad/Rocket)</option>
                        <option value="bank">Bank</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="th-label">Specific Provider <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input id="gcEntityName" type="text" placeholder="e.g. bKash, Visa — blank = default rate for this method type" class="th-input">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div><label class="th-label">Charge % <span class="text-red-500">*</span></label><input id="gcPercent" type="number" step="0.01" min="0" placeholder="1.80" class="th-input"></div>
                    <div><label class="th-label">Charge Borne By</label>
                        <select id="gcBorneBy" class="th-input">
                            <option value="client">Client</option>
                            <option value="company">Company</option>
                        </select>
                    </div>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" id="gcActive" class="w-4 h-4 rounded" checked>
                    <span class="text-sm font-medium text-gray-700">Active</span>
                </label>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3">
                <button onclick="thCloseModal('gcModal')" class="px-5 py-2 rounded-xl text-sm font-medium border border-gray-200 text-gray-600 hover:bg-gray-50">Cancel</button>
                <button id="gcSaveBtn" class="px-6 py-2 rounded-xl text-sm font-semibold bg-[#1A2039] hover:bg-[#252d4a] text-white transition shadow-sm">Save</button>
            </div>
          </div>
        </div>`;
        document.head.insertAdjacentHTML('beforeend',`<style>.th-label{display:block;font-size:.75rem;font-weight:600;color:#4b5563;margin-bottom:.375rem}.th-input{width:100%;padding:.5rem .75rem;border:1px solid #e5e7eb;border-radius:.75rem;font-size:.875rem;outline:none}.th-input:focus{border-color:#50BC81;box-shadow:0 0 0 2px rgba(80,188,129,.25)}</style>`);
    }

    function bindEvents() {
        document.getElementById('btnAdd')?.addEventListener('click', () => openForm());
        document.getElementById('gcSaveBtn').onclick = saveRate;
    }

    async function load() {
        document.getElementById('tabContent').innerHTML = '<div class="text-center py-16 text-gray-300"><i class="fa-solid fa-spinner fa-spin text-3xl"></i></div>';
        const data = await thApi(`${API}?action=list`);
        if (!data.success) { document.getElementById('tabContent').innerHTML = '<p class="text-red-500 text-sm p-4">Failed to load</p>'; return; }
        renderTable(data.rates || []);
    }

    function renderTable(rateRows) {
        const rows = rateRows.map(r => `
            <tr class="hover:bg-gray-50 transition">
                <td class="px-4 py-3"><span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">${METHOD_LABELS[r.payment_method_type] || r.payment_method_type}</span></td>
                <td class="px-4 py-3 text-sm text-gray-700">${r.financial_entity_name || '<span class="text-gray-400 italic">default</span>'}</td>
                <td class="px-4 py-3 text-right font-mono text-sm font-semibold text-[#1A2039]">${Number(r.charge_percent).toFixed(2)}%</td>
                <td class="px-4 py-3 text-center text-sm text-gray-600 capitalize">${r.borne_by}</td>
                <td class="px-4 py-3 text-center">${thStatusBadge(Number(r.is_active) ? 'active' : 'inactive')}</td>
                <td class="px-4 py-3">
                    <div class="flex items-center justify-center gap-1">
                        ${isSuperAdmin() ? `
                        <button onclick="MdGatewayCharges._toggle('${r.sys_id}', ${Number(r.is_active) ? 0 : 1})" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-amber-50 text-amber-500" title="${Number(r.is_active) ? 'Deactivate' : 'Activate'}"><i class="fa-solid fa-power-off text-xs"></i></button>
                        <button onclick="MdGatewayCharges._edit('${r.sys_id}')" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-blue-50 text-blue-500"><i class="fa-solid fa-pen text-xs"></i></button>
                        <button onclick="MdGatewayCharges._delete('${r.sys_id}')" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-red-50 text-red-400"><i class="fa-solid fa-trash text-xs"></i></button>
                        ` : '<span class="text-gray-300 text-xs">—</span>'}
                    </div>
                </td>
            </tr>`).join('');

        document.getElementById('tabContent').innerHTML = `
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-4">
                <table class="w-full text-sm">
                    <thead><tr class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wide border-b border-gray-200">
                        <th class="px-4 py-3 text-left w-32">Method Type</th>
                        <th class="px-4 py-3 text-left">Provider</th>
                        <th class="px-4 py-3 text-right w-28">Charge %</th>
                        <th class="px-4 py-3 text-center w-28">Borne By</th>
                        <th class="px-4 py-3 text-center w-24">Status</th>
                        <th class="px-4 py-3 text-center w-32">Actions</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-50">${rows || '<tr><td colspan="6" class="text-center py-8 text-gray-300"><i class="fa-solid fa-credit-card text-5xl mb-3 block opacity-30"></i><p>No gateway charge rates configured</p></td></tr>'}</tbody>
                </table>
            </div>`;
        window._gcCache = rateRows; // for edit lookups without a refetch
    }

    function openForm(sys_id = null) {
        ['gcSysId','gcEntityName','gcPercent'].forEach(id => thSetVal(id, ''));
        thSetVal('gcMethodType', 'card');
        thSetVal('gcBorneBy', 'client');
        document.getElementById('gcActive').checked = true;
        document.getElementById('gcModalTitle').textContent = sys_id ? 'Edit Rate' : 'Add Rate';
        if (sys_id) thSetVal('gcSysId', sys_id);
        thOpenModal('gcModal');
    }

    function _edit(sys_id) {
        const r = (window._gcCache || []).find(x => x.sys_id === sys_id);
        if (!r) return;
        thSetVal('gcSysId', r.sys_id);
        thSetVal('gcMethodType', r.payment_method_type);
        thSetVal('gcEntityName', r.financial_entity_name || '');
        thSetVal('gcPercent', r.charge_percent);
        thSetVal('gcBorneBy', r.borne_by);
        document.getElementById('gcActive').checked = !!Number(r.is_active);
        document.getElementById('gcModalTitle').textContent = 'Edit Rate';
        thOpenModal('gcModal');
    }

    async function saveRate() {
        const body = {
            sys_id: thVal('gcSysId') || undefined,
            payment_method_type: thVal('gcMethodType'),
            financial_entity_name: thVal('gcEntityName').trim(),
            charge_percent: parseFloat(thVal('gcPercent') || 0),
            borne_by: thVal('gcBorneBy'),
            is_active: document.getElementById('gcActive').checked ? 1 : 0,
        };
        if (!body.payment_method_type || body.charge_percent < 0) return thToast('Method type and a valid charge % are required', 'error');
        document.getElementById('gcSaveBtn').disabled = true;
        const res = await thApi(`${API}?action=store`, 'POST', body);
        document.getElementById('gcSaveBtn').disabled = false;
        if (!res.success) return thToast(res.message || 'Error', 'error');
        thToast(res.message || 'Saved!'); thCloseModal('gcModal'); load();
    }

    async function _toggle(sys_id, newActive) {
        const res = await thApi(`${API}?action=toggle`, 'POST', { sys_id, is_active: newActive });
        thToast(res.message || (newActive ? 'Activated' : 'Deactivated')); load();
    }

    async function _delete(sys_id) {
        if (!thConfirm('Delete this gateway charge rate?')) return;
        const res = await thApi(`${API}?action=delete`, 'POST', { sys_id });
        thToast(res.message || 'Deleted'); load();
    }

    return { init, _edit, _toggle, _delete };
})();
