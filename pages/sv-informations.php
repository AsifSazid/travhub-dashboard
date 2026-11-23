<?php
$updateVendorApi = $ip_port . "api/vendors/update.php";
?>
<div class="hidden"><?php include('./form-selects/employees.php'); ?></div>

<div class="text-left">
    <!-- Action Buttons -->
    <div class="flex justify-end gap-3 mb-4">
        <button id="svEditBtn" onclick="svEnableEdit()"
            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded-lg flex items-center gap-2">
            <i class="fas fa-pen"></i> Edit
        </button>
        <button id="svSaveBtn" onclick="svSaveVendor()" style="display:none"
            class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm rounded-lg flex items-center gap-2">
            <i class="fas fa-save"></i> Save
        </button>
        <button id="svCancelBtn" onclick="svCancelEdit()" style="display:none"
            class="px-4 py-2 bg-gray-400 hover:bg-gray-500 text-white text-sm rounded-lg flex items-center gap-2">
            <i class="fas fa-times"></i> Cancel
        </button>
    </div>

    <!-- Reference -->
    <div class="mb-6">
        <div class="w-1/2">
            <h3 class="text-lg font-semibold text-gray-800 border-b pb-2 mb-2">Reference</h3>

            <!-- Readonly display -->
            <div id="sv_refReadonly">
                <input type="text" id="sv_reference_display" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none">
            </div>

            <!-- Edit mode: searchable dropdown -->
            <div id="sv_refEdit" class="hidden">
                <div id="svRefSearchContainer" class="relative w-full">
                    <div class="flex">
                        <input
                            type="text"
                            id="svRefInput"
                            placeholder="Search for an employee..."
                            class="flex-1 px-4 py-2 border border-gray-300 rounded-l-lg focus:ring-2 focus:ring-purple-500 focus:border-purple-500 focus:outline-none transition-all duration-200"
                            autocomplete="off">
                    </div>
                    <ul id="svRefDropdown" class="absolute w-full bg-white border border-gray-300 rounded-lg mt-1 max-h-60 overflow-auto shadow-lg hidden z-50"></ul>
                </div>
            </div>
        </div>

        <!-- Main Form -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    
            <!-- Column 1: Personal Information -->
            <div class="space-y-4">
                <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Personal Information</h3>
    
                <div>
                    <label id="sv_fullNameLabel" class="block text-sm font-medium text-gray-700 mb-1">
                        Name <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="sv_name" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p id="sv_nameHint" class="text-xs text-gray-500 mt-1">Full Name</p>
                </div>
    
    
                <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Contact Information</h3>
    
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Primary Phone <span class="text-red-500">*</span>
                    </label>
                    <input type="tel" id="sv_primary_phone" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="+1 (555) 123-4567">
                    <p class="text-xs text-gray-500 mt-1">This will be saved as primary phone</p>
                </div>
    
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Secondary Phone Numbers</label>
                    <div id="sv_secondaryPhoneContainer" class="space-y-2"></div>
                    <button type="button" id="sv_addPhoneBtn" onclick="svAddSecondaryPhone()"
                        class="mt-2 text-sm text-blue-600 hover:text-blue-800 items-center hidden">
                        <svg class="w-4 h-4 mr-1 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Add Secondary Phone
                    </button>
                </div>
    
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Primary Email</label>
                    <input type="email" id="sv_primary_email" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="john@example.com">
                    <p class="text-xs text-gray-500 mt-1">This will be saved as primary email</p>
                </div>
    
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Secondary Email Addresses</label>
                    <div id="sv_secondaryEmailContainer" class="space-y-2"></div>
                    <button type="button" id="sv_addEmailBtn" onclick="svAddSecondaryEmail()"
                        class="mt-2 text-sm text-blue-600 hover:text-blue-800 items-center hidden">
                        <svg class="w-4 h-4 mr-1 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Add Secondary Email
                    </button>
                </div>
            </div>
    
            <!-- Column 2: Address Information -->
            <div class="space-y-4 lg:col-span-1">
                <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Address Information</h3>
    
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Address Line 1</label>
                    <input type="text" id="sv_address_1" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Street address, P.O. box">
                </div>
    
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Address Line 2</label>
                    <input type="text" id="sv_address_2" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Apartment, suite, unit, building, floor">
                </div>
    
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">City</label>
                        <input type="text" id="sv_city" disabled
                            class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                            placeholder="City">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">State/Province</label>
                        <input type="text" id="sv_state" disabled
                            class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                            placeholder="State">
                    </div>
                </div>
    
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ZIP/Postal Code</label>
                    <input type="text" id="sv_zip" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="ZIP or Postal Code">
                </div>
            </div>
        </div>
    </div>
</div>

<script>

const UPDATE_VENDOR_API = "<?php echo $updateVendorApi; ?>";

// ========== STATE ==========
let svOriginalVendorData    = {};
let svOriginalRefData       = {};
let svIsEditMode            = false;
let svSelectedReferenceData = { employee_sys_id: '', employee_name: '' };

// ========== FIELD ID LIST ==========
const SV_TEXT_FIELDS = [
    'sv_name', 'sv_primary_phone', 'sv_primary_email',
    'sv_address_1', 'sv_address_2', 'sv_city', 'sv_state', 'sv_zip'
];

// ========== CACHED DOM REFERENCES ==========
let SV = {};

function initSVDom() {
    SV.editBtn   = document.getElementById('svEditBtn');
    SV.saveBtn   = document.getElementById('svSaveBtn');
    SV.cancelBtn = document.getElementById('svCancelBtn');

    SV.fields = {};
    SV_TEXT_FIELDS.forEach(id => {
        SV.fields[id] = document.getElementById(id);
    });

    SV.refReadonly  = document.getElementById('sv_refReadonly');
    SV.refEdit      = document.getElementById('sv_refEdit');
    SV.refInput     = document.getElementById('svRefInput');
    SV.refDropdown  = document.getElementById('svRefDropdown');
    SV.refContainer = document.getElementById('svRefSearchContainer');
    SV.refDisplay   = document.getElementById('sv_reference_display');

    SV.secPhoneCont = document.getElementById('sv_secondaryPhoneContainer');
    SV.secEmailCont = document.getElementById('sv_secondaryEmailContainer');
    SV.addPhoneBtn  = document.getElementById('sv_addPhoneBtn');
    SV.addEmailBtn  = document.getElementById('sv_addEmailBtn');

}

// ========== REFERENCE SEARCH ==========
function svRefRenderDropdown(list) {
    SV.refDropdown.innerHTML = '';

    if (!list || list.length === 0) {
        SV.refDropdown.innerHTML = `<div class="px-4 py-3 text-center text-gray-500"><p class="text-sm">No employees found</p></div>`;
        return;
    }

    list.forEach(employee => {
        let employeeName  = 'Unnamed Employee';
        let employeePhone = '';
        const employeeId  = employee.sys_id || 'N/A';

        try {
            if (employee.name) {
                if (typeof employee.name === 'string' && employee.name.startsWith('{')) {
                    const nameObj = JSON.parse(employee.name);
                    employeeName  = nameObj.primary || 'Unnamed Employee';
                } else {
                    employeeName = employee.name.toString();
                }
            }
            if (employee.phone) {
                if (typeof employee.phone === 'string' && employee.phone.startsWith('{')) {
                    const phoneObj = JSON.parse(employee.phone);
                    employeePhone  = phoneObj.primary_no || '';
                } else {
                    employeePhone = employee.phone.toString();
                }
            }
        } catch (e) {
            employeeName = 'Error parsing data';
        }

        const li = document.createElement('li');
        li.className = "px-4 py-3 cursor-pointer hover:bg-purple-50 border-b border-gray-100 last:border-b-0 transition-colors duration-150";
        li.innerHTML = `
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <div class="w-8 h-8 bg-gradient-to-r from-purple-500 to-purple-600 rounded-full flex items-center justify-center text-white font-semibold text-sm">
                        ${employeeName.charAt(0).toUpperCase()}
                    </div>
                </div>
                <div class="ml-3 flex-1">
                    <div class="font-medium text-gray-900">${employeeName}</div>
                    <div class="text-xs text-gray-500 mt-1">
                        <div class="flex items-center">
                            <span class="bg-purple-100 text-purple-800 px-2 py-0.5 rounded text-xs mr-2">ID: ${employeeId}</span>
                            ${employeePhone ? `<span class="flex items-center text-gray-500"><i class="fas fa-phone-alt mr-1" style="font-size:10px;"></i>${employeePhone}</span>` : ''}
                        </div>
                    </div>
                </div>
            </div>
        `;

        li.addEventListener('click', (e) => {
            e.stopPropagation();
            SV.refInput.value = `${employeeId} | ${employeeName}`;
            SV.refDropdown.classList.add('hidden');
            svSelectedReferenceData = { employee_sys_id: employeeId, employee_name: employeeName };
        });

        SV.refDropdown.appendChild(li);
    });
}

function setupSvRefSearch() {
    if (!SV.refInput || !SV.refDropdown) return;

    let typingTimer;

    SV.refInput.addEventListener('input', () => {
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => {
            const value = SV.refInput.value.toLowerCase().trim();
            const data  = typeof employeesData !== 'undefined' ? employeesData : [];
            const filtered = value === ''
                ? data
                : data.filter(e => {
                    const id   = (e.sys_id || '').toString().toLowerCase();
                    const name = (e.name   || '').toLowerCase();
                    return id.includes(value) || name.includes(value);
                });
            svRefRenderDropdown(filtered);
            SV.refDropdown.classList.remove('hidden');
        }, 300);
    });

    SV.refInput.addEventListener('focus', () => {
        const data = typeof employeesData !== 'undefined' ? employeesData : [];
        svRefRenderDropdown(data);
        SV.refDropdown.classList.remove('hidden');
    });

    document.addEventListener('click', (e) => {
        if (SV.refContainer && !SV.refContainer.contains(e.target)) {
            SV.refDropdown.classList.add('hidden');
        }
    });
}

// ========== FILL REFERENCE ==========
function svFillReference(ref = {}) {
    const emp = ref.employee || {};
    const displayVal = emp.sys_id
        ? `${emp.sys_id} | ${emp.name}`
        : (ref.stored?.employee_sys_id
            ? `${ref.stored.employee_sys_id} | ${ref.stored.employee_name}`
            : '');

    SV.refDisplay.value = displayVal;
    SV.refInput.value   = displayVal;

    svSelectedReferenceData = {
        employee_sys_id: emp.sys_id || ref.stored?.employee_sys_id || '',
        employee_name:   emp.name   || ref.stored?.employee_name   || ''
    };
}

// ========== REFERENCE UI TOGGLE ==========
function svEnableEditReference() {
    SV.refReadonly.classList.add('hidden');
    SV.refEdit.classList.remove('hidden');
}

function svDisableEditReference() {
    SV.refEdit.classList.add('hidden');
    SV.refReadonly.classList.remove('hidden');

    if (SV.refInput.value) {
        SV.refDisplay.value = SV.refInput.value;
        if (SV.refInput.value.includes(' | ')) {
            const parts = SV.refInput.value.split(' | ');
            svSelectedReferenceData = {
                employee_sys_id: parts[0].trim(),
                employee_name:   parts[1].trim()
            };
        }
    }
}

// ========== LOAD VENDOR DATA ==========
async function svLoadVendorInfo() {
    try {
        const [vendorRes, refRes] = await Promise.all([
            fetch(GET_VENDOR_INFO_API),
            fetch(GET_VENDOR_REFERENCE_API)
        ]);
        const vendorData = await vendorRes.json();
        const refData    = await refRes.json();

        const v   = vendorData.vendor;
        const ref = refData.reference || {};
        svOriginalVendorData = v;
        svOriginalRefData    = ref;

        svFillForm(v, ref);
    } catch (err) {
        console.error('Error loading vendor info:', err);
    }
}

// ========== FILL FORM ==========
function svFillForm(v, ref = {}) {
    const phone   = JSON.parse(v.phone   || '{}');
    const email   = JSON.parse(v.email   || '{}');
    const address = JSON.parse(v.address || '{}');

    // Text fields
    SV.fields['sv_name'].value          = v.name || '';
    SV.fields['sv_primary_phone'].value = phone.primary_no || '';
    SV.fields['sv_primary_email'].value = email.primary    || '';
    SV.fields['sv_address_1'].value     = address.address_line_1 || '';
    SV.fields['sv_address_2'].value     = address.address_line_2 || '';
    SV.fields['sv_city'].value          = address.city     || '';
    SV.fields['sv_state'].value         = address.state    || '';
    SV.fields['sv_zip'].value           = address.zip_code || '';

    // Secondary phones
    SV.secPhoneCont.innerHTML = '';
    (phone.secondary_no || []).forEach(p => svRenderSecondaryPhone(p.type, p.number));

    // Secondary emails
    SV.secEmailCont.innerHTML = '';
    (email.secondary || []).forEach(e => svRenderSecondaryEmail(e.type, e.address));

    // Reference
    svFillReference(ref);
}


// ========== SECONDARY PHONE ==========
function svRenderSecondaryPhone(type = 'mobile', number = '') {
    const div = document.createElement('div');
    div.className = 'flex gap-2 sv-secondary-phone-input';
    div.innerHTML = `
        <select name="sv_secondary_phone_type[]" disabled
            class="w-1/3 px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="mobile"  ${type==='mobile' ?'selected':''}>Mobile</option>
            <option value="home"    ${type==='home'   ?'selected':''}>Home</option>
            <option value="work"    ${type==='work'   ?'selected':''}>Work</option>
            <option value="other"   ${type==='other'  ?'selected':''}>Other</option>
        </select>
        <input type="tel" name="sv_secondary_phone_number[]" value="${number}" disabled
            class="flex-grow px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
            placeholder="+1 (555) 987-6543">
        <button type="button" onclick="this.closest('.sv-secondary-phone-input').remove()"
            class="px-3 py-2 text-red-600 hover:text-red-800 hidden sv-remove-btn">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    `;
    SV.secPhoneCont.appendChild(div);
}

function svAddSecondaryPhone() {
    svRenderSecondaryPhone();
    const rows = SV.secPhoneCont.querySelectorAll('.sv-secondary-phone-input');
    const last = rows[rows.length - 1];
    last.querySelectorAll('input, select').forEach(el => {
        el.disabled = false;
        el.classList.replace('bg-gray-50', 'bg-white');
    });
    last.querySelector('.sv-remove-btn').classList.remove('hidden');
}

// ========== SECONDARY EMAIL ==========
function svRenderSecondaryEmail(type = 'work', address = '') {
    const div = document.createElement('div');
    div.className = 'flex gap-2 sv-secondary-email-input';
    div.innerHTML = `
        <select name="sv_secondary_email_type[]" disabled
            class="w-1/3 px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="work"     ${type==='work'    ?'selected':''}>Work</option>
            <option value="personal" ${type==='personal'?'selected':''}>Personal</option>
            <option value="other"    ${type==='other'   ?'selected':''}>Other</option>
        </select>
        <input type="email" name="sv_secondary_email_address[]" value="${address}" disabled
            class="flex-grow px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
            placeholder="john.secondary@example.com">
        <button type="button" onclick="this.closest('.sv-secondary-email-input').remove()"
            class="px-3 py-2 text-red-600 hover:text-red-800 hidden sv-remove-btn">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    `;
    SV.secEmailCont.appendChild(div);
}

function svAddSecondaryEmail() {
    svRenderSecondaryEmail();
    const rows = SV.secEmailCont.querySelectorAll('.sv-secondary-email-input');
    const last = rows[rows.length - 1];
    last.querySelectorAll('input, select').forEach(el => {
        el.disabled = false;
        el.classList.replace('bg-gray-50', 'bg-white');
    });
    last.querySelector('.sv-remove-btn').classList.remove('hidden');
}

// ========== EDIT MODE TOGGLE ==========
function svEnableEdit() {
    svIsEditMode = true;

    SV_TEXT_FIELDS.forEach(id => {
        const el = SV.fields[id];
        if (!el) return;
        el.disabled = false;
        el.classList.replace('bg-gray-50', 'bg-white');
    });

    document.querySelectorAll('.sv-secondary-phone-input, .sv-secondary-email-input').forEach(row => {
        row.querySelectorAll('input, select').forEach(el => {
            el.disabled = false;
            el.classList.replace('bg-gray-50', 'bg-white');
        });
        row.querySelector('.sv-remove-btn')?.classList.remove('hidden');
    });

    SV.addPhoneBtn.classList.remove('hidden');
    SV.addEmailBtn.classList.remove('hidden');

    SV.editBtn.style.display   = 'none';
    SV.saveBtn.style.display   = 'inline-flex';
    SV.cancelBtn.style.display = 'inline-flex';

    svEnableEditReference();
}

function svDisableEdit() {
    svIsEditMode = false;

    SV_TEXT_FIELDS.forEach(id => {
        const el = SV.fields[id];
        if (!el) return;
        el.disabled = true;
        el.classList.replace('bg-white', 'bg-gray-50');
    });

    document.querySelectorAll('.sv-secondary-phone-input, .sv-secondary-email-input').forEach(row => {
        row.querySelectorAll('input, select').forEach(el => {
            el.disabled = true;
            el.classList.replace('bg-white', 'bg-gray-50');
        });
        row.querySelector('.sv-remove-btn')?.classList.add('hidden');
    });

    SV.addPhoneBtn.classList.add('hidden');
    SV.addEmailBtn.classList.add('hidden');

    SV.editBtn.style.display   = 'inline-flex';
    SV.saveBtn.style.display   = 'none';
    SV.cancelBtn.style.display = 'none';

    svDisableEditReference();
}

function svCancelEdit() {
    svFillForm(svOriginalVendorData, svOriginalRefData);
    svDisableEdit();
}

// ========== SAVE ==========
async function svSaveVendor() {
    SV.saveBtn.disabled  = true;
    SV.saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

    const secPhoneTypes   = [...document.querySelectorAll('[name="sv_secondary_phone_type[]"]')].map(el => el.value);
    const secPhoneNumbers = [...document.querySelectorAll('[name="sv_secondary_phone_number[]"]')].map(el => el.value);
    const secEmailTypes   = [...document.querySelectorAll('[name="sv_secondary_email_type[]"]')].map(el => el.value);
    const secEmailAddrs   = [...document.querySelectorAll('[name="sv_secondary_email_address[]"]')].map(el => el.value);

    // Sync reference from input if user typed
    if (SV.refInput.value.includes(' | ')) {
        const parts = SV.refInput.value.split(' | ');
        svSelectedReferenceData = {
            employee_sys_id: parts[0].trim(),
            employee_name:   parts[1].trim()
        };
    }

    const payload = {
        sys_id:    svOriginalVendorData.sys_id,
        full_name: SV.fields['sv_name'].value,
        phone: {
            primary_no:   SV.fields['sv_primary_phone'].value,
            secondary_no: secPhoneTypes.map((t, i) => ({ type: t, number: secPhoneNumbers[i] }))
        },
        email: {
            primary:   SV.fields['sv_primary_email'].value,
            secondary: secEmailTypes.map((t, i) => ({ type: t, address: secEmailAddrs[i] }))
        },
        address: {
            address_line_1: SV.fields['sv_address_1'].value,
            address_line_2: SV.fields['sv_address_2'].value,
            city:           SV.fields['sv_city'].value,
            state:          SV.fields['sv_state'].value,
            zip_code:       SV.fields['sv_zip'].value,
        },
        reference: svSelectedReferenceData
    };

    try {
        const res    = await fetch(UPDATE_VENDOR_API, {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify(payload)
        });
        const result = await res.json();

        if (result.success) {
            svOriginalVendorData = {
                ...svOriginalVendorData,
                type:      payload.type,
                name:    payload.full_name.toUpperCase(),
                phone:   JSON.stringify(payload.phone),
                email:   JSON.stringify(payload.email),
                address: JSON.stringify(payload.address),
            };
            svDisableEdit();
            if (typeof showToast === 'function') showToast('Vendor updated successfully!', 'success');
        } else {
            if (typeof showToast === 'function') showToast(result.message || 'Update failed', 'error');
        }
    } catch (err) {
        if (typeof showToast === 'function') showToast('Network error: ' + err.message, 'error');
    } finally {
        SV.saveBtn.disabled  = false;
        SV.saveBtn.innerHTML = '<i class="fas fa-save"></i> Save';
    }
}

// ========== INIT ==========
document.addEventListener('DOMContentLoaded', () => {
    initSVDom();
    setupSvRefSearch();
    svLoadVendorInfo();
});
</script>