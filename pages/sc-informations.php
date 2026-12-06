<?php
$updateClientApi = $ip_port . "api/clients/update.php";
?>

<div class="text-left">

    <!-- Action Buttons -->
    <div class="flex justify-end gap-3 mb-4">
        <button id="editBtn" onclick="enableEdit()"
            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded-lg flex items-center gap-2">
            <i class="fas fa-pen"></i> Edit
        </button>
        <button id="saveBtn" onclick="saveClient()" style="display:none"
            class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm rounded-lg flex items-center gap-2">
            <i class="fas fa-save"></i> Save
        </button>
        <button id="cancelBtn" onclick="cancelEdit()" style="display:none"
            class="px-4 py-2 bg-gray-400 hover:bg-gray-500 text-white text-sm rounded-lg flex items-center gap-2">
            <i class="fas fa-times"></i> Cancel
        </button>
    </div>

    <!-- Client Type + Reference -->
    <div class="flex items-start gap-8 mb-6">
        <!-- Client Type -->
        <div class="w-1/2">
            <label class="block text-sm font-medium text-gray-700 mb-2">
                Client Type <span class="text-red-500">*</span>
            </label>
            <div class="flex space-x-4">
                <label class="inline-flex items-center">
                    <input type="radio" id="type_general" name="sc_type" value="general"
                        class="form-radio h-4 w-4 text-blue-600" disabled>
                    <span class="ml-2 text-gray-700">General</span>
                </label>
                <label class="inline-flex items-center">
                    <input type="radio" id="type_individual" name="sc_type" value="individual"
                        class="form-radio h-4 w-4 text-blue-600" disabled>
                    <span class="ml-2 text-gray-700">Individual</span>
                </label>
                <label class="inline-flex items-center">
                    <input type="radio" id="type_company" name="sc_type" value="company"
                        class="form-radio h-4 w-4 text-blue-600" disabled onchange="scToggleCompany()">
                    <span class="ml-2 text-gray-700">Company</span>
                </label>
            </div>
        </div>

        <!-- Reference -->
        <div class="w-1/2">
            <h3 class="text-lg font-semibold text-gray-800 border-b pb-2 mb-2">Reference</h3>

            <!-- Readonly display -->
            <div id="sc_refReadonly">
                <input type="text" id="f_reference_display" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none">
            </div>

            <!-- Edit mode: searchable dropdown -->
            <div id="sc_refEdit" class="hidden">
                <div id="scRefSearchContainer" class="relative w-full">
                    <div class="flex">
                        <input
                            type="text"
                            id="scRefInput"
                            placeholder="Search for an employee..."
                            class="flex-1 px-4 py-2 border border-gray-300 rounded-l-lg focus:ring-2 focus:ring-purple-500 focus:border-purple-500 focus:outline-none transition-all duration-200"
                            autocomplete="off">
                    </div>
                    <ul id="scRefDropdown" class="absolute w-full bg-white border border-gray-300 rounded-lg mt-1 max-h-60 overflow-auto shadow-lg hidden z-50"></ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Form -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- Column 1: Personal Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Personal Information</h3>

            <div>
                <label id="sc_fullNameLabel" class="block text-sm font-medium text-gray-700 mb-1">
                    Name <span class="text-red-500">*</span>
                </label>
                <input type="text" id="f_name" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p id="sc_nameHint" class="text-xs text-gray-500 mt-1">Full Name</p>
            </div>

            <!-- Representative (company only) -->
            <div id="sc_clientAsCompany" class="hidden space-y-4">
                <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Representative Information</h3>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Representative Name <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="f_rep_name" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="John">
                    <p class="text-xs text-gray-500 mt-1">Representative Full Name</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Representative Phone No <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="f_rep_phone" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="+1 (555) 123-4567">
                    <p class="text-xs text-gray-500 mt-1">Representative Phone No</p>
                </div>
            </div>

            <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Contact Information</h3>

            <!-- Primary Phone -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Primary Phone <span class="text-red-500">*</span>
                </label>
                <input type="tel" id="f_primary_phone" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="+1 (555) 123-4567">
                <p class="text-xs text-gray-500 mt-1">This will be saved as primary phone</p>
            </div>

            <!-- Secondary Phones -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Secondary Phone Numbers</label>
                <div id="sc_secondaryPhoneContainer" class="space-y-2"></div>
                <button type="button" id="sc_addPhoneBtn" onclick="scAddSecondaryPhone()"
                    class="mt-2 text-sm text-blue-600 hover:text-blue-800 items-center hidden">
                    <svg class="w-4 h-4 mr-1 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Add Secondary Phone
                </button>
            </div>

            <!-- Primary Email -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Primary Email</label>
                <input type="email" id="f_primary_email" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="john@example.com">
                <p class="text-xs text-gray-500 mt-1">This will be saved as primary email</p>
            </div>

            <!-- Secondary Emails -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Secondary Email Addresses</label>
                <div id="sc_secondaryEmailContainer" class="space-y-2"></div>
                <button type="button" id="sc_addEmailBtn" onclick="scAddSecondaryEmail()"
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
                <input type="text" id="f_address_1" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Street address, P.O. box">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Address Line 2</label>
                <input type="text" id="f_address_2" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Apartment, suite, unit, building, floor">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">City</label>
                    <input type="text" id="f_city" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="City">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">State/Province</label>
                    <input type="text" id="f_state" disabled
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="State">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">ZIP/Postal Code</label>
                <input type="text" id="f_zip" disabled
                    class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="ZIP or Postal Code">
            </div>
        </div>
    </div>
</div>

<script>

const UPDATE_CLIENT_API = "<?php echo $updateClientApi; ?>";

// ========== STATE ==========
let originalClientData  = {};
let originalRefData     = {};
let isEditMode          = false;
let selectedReferenceData = { employee_sys_id: '', employee_name: '' };

// ========== FIELD ID LIST (for enable/disable loops) ==========
const SC_TEXT_FIELDS = [
    'f_name', 'f_primary_phone', 'f_primary_email',
    'f_address_1', 'f_address_2', 'f_city', 'f_state', 'f_zip',
    'f_rep_name', 'f_rep_phone'
];

// ========== CACHED DOM REFERENCES (set in initSCDom) ==========
// These are null until DOMContentLoaded fires — never access before initSCDom()
let SC = {};

function initSCDom() {
    // Buttons
    SC.editBtn   = document.getElementById('editBtn');
    SC.saveBtn   = document.getElementById('saveBtn');
    SC.cancelBtn = document.getElementById('cancelBtn');

    // Text inputs — keyed by their field id for quick access
    SC.fields = {};
    SC_TEXT_FIELDS.forEach(id => {
        SC.fields[id] = document.getElementById(id);
    });

    // Reference
    SC.refReadonly = document.getElementById('sc_refReadonly');
    SC.refEdit     = document.getElementById('sc_refEdit');
    SC.refInput    = document.getElementById('scRefInput');
    SC.refDropdown = document.getElementById('scRefDropdown');
    SC.refContainer = document.getElementById('scRefSearchContainer');
    SC.refDisplay  = document.getElementById('f_reference_display');

    // Secondary containers & add-buttons
    SC.secPhoneCont = document.getElementById('sc_secondaryPhoneContainer');
    SC.secEmailCont = document.getElementById('sc_secondaryEmailContainer');
    SC.addPhoneBtn  = document.getElementById('sc_addPhoneBtn');
    SC.addEmailBtn  = document.getElementById('sc_addEmailBtn');

    // Company section
    SC.companySection = document.getElementById('sc_clientAsCompany');
    SC.fullNameLabel  = document.getElementById('sc_fullNameLabel');
    SC.nameHint       = document.getElementById('sc_nameHint');
}

// ========== REFERENCE SEARCH ==========
function scRefRenderDropdown(list) {
    SC.refDropdown.innerHTML = '';

    if (!list || list.length === 0) {
        SC.refDropdown.innerHTML = `<div class="px-4 py-3 text-center text-gray-500"><p class="text-sm">No employees found</p></div>`;
        return;
    }

    list.forEach(employee => {
        let employeeName = 'Unnamed Employee';
        let employeePhone = '';
        const employeeId = employee.sys_id || 'N/A';

        try {
            if (employee.name) {
                if (typeof employee.name === 'string' && employee.name.startsWith('{')) {
                    const nameObj = JSON.parse(employee.name);
                    employeeName = nameObj.primary || 'Unnamed Employee';
                } else {
                    employeeName = employee.name.toString();
                }
            }
            if (employee.phone) {
                if (typeof employee.phone === 'string' && employee.phone.startsWith('{')) {
                    const phoneObj = JSON.parse(employee.phone);
                    employeePhone = phoneObj.primary_no || '';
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
            SC.refInput.value = `${employeeId} | ${employeeName}`;
            SC.refDropdown.classList.add('hidden');
            selectedReferenceData = { employee_sys_id: employeeId, employee_name: employeeName };
        });

        SC.refDropdown.appendChild(li);
    });
}

function setupScRefSearch() {
    if (!SC.refInput || !SC.refDropdown) return;

    let typingTimer;

    SC.refInput.addEventListener('input', () => {
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => {
            const value = SC.refInput.value.toLowerCase().trim();
            const data  = typeof employeesData !== 'undefined' ? employeesData : [];
            const filtered = value === ''
                ? data
                : data.filter(e => {
                    const id   = (e.sys_id || '').toString().toLowerCase();
                    const name = (e.name   || '').toLowerCase();
                    return id.includes(value) || name.includes(value);
                });
            scRefRenderDropdown(filtered);
            SC.refDropdown.classList.remove('hidden');
        }, 300);
    });

    SC.refInput.addEventListener('focus', () => {
        const data = typeof employeesData !== 'undefined' ? employeesData : [];
        if (data.length > 0) {
            scRefRenderDropdown(data);
            SC.refDropdown.classList.remove('hidden');
        }
    });

    document.addEventListener('click', (e) => {
        if (SC.refContainer && !SC.refContainer.contains(e.target)) {
            SC.refDropdown.classList.add('hidden');
        }
    });
}

// ========== FILL / CLEAR REFERENCE ==========
function fillReference(ref = {}) {
    const emp = ref.employee || {};
    const displayVal = emp.sys_id
        ? `${emp.sys_id} | ${emp.name}`
        : (ref.stored?.employee_sys_id
            ? `${ref.stored.employee_sys_id} | ${ref.stored.employee_name}`
            : '');

    SC.refDisplay.value = displayVal;
    SC.refInput.value   = displayVal;

    selectedReferenceData = {
        employee_sys_id: emp.sys_id || ref.stored?.employee_sys_id || '',
        employee_name:   emp.name   || ref.stored?.employee_name   || ''
    };
}

// ========== ENABLE / DISABLE REFERENCE UI ==========
function enableEditReference() {
    SC.refReadonly.classList.add('hidden');
    SC.refEdit.classList.remove('hidden');
}

function disableEditReference() {
    SC.refEdit.classList.add('hidden');
    SC.refReadonly.classList.remove('hidden');

    if (SC.refInput.value) {
        SC.refDisplay.value = SC.refInput.value;
        if (SC.refInput.value.includes(' | ')) {
            const parts = SC.refInput.value.split(' | ');
            selectedReferenceData = {
                employee_sys_id: parts[0].trim(),
                employee_name:   parts[1].trim()
            };
        }
    }
}

// ========== LOAD CLIENT DATA ==========
async function loadClientInfo() {
    try {
        const [clientRes, refRes] = await Promise.all([
            fetch(GET_CLIENT_INFO_API),
            fetch(GET_CLIENT_REFERENCE_API)
        ]);
        const clientData = await clientRes.json();
        const refData    = await refRes.json();

        const c   = clientData.client;
        const ref = refData.reference || {};
        originalClientData = c;
        originalRefData    = ref;

        fillForm(c, ref);
    } catch (err) {
        console.error('Error loading client info:', err);
    }
}

// ========== FILL FORM ==========
function fillForm(c, ref = {}) {
    const phone   = JSON.parse(c.phone   || '{}');
    const email   = JSON.parse(c.email   || '{}');
    const address = JSON.parse(c.address || '{}');

    // Client type radio
    const typeVal = c.type || 'general';
    document.querySelectorAll('input[name="sc_type"]').forEach(r => {
        r.checked = r.value === typeVal;
    });
    scToggleCompany();

    // Text fields
    SC.fields['f_name'].value          = c.name || '';
    SC.fields['f_primary_phone'].value = phone.primary_no || '';
    SC.fields['f_primary_email'].value = email.primary    || '';
    SC.fields['f_address_1'].value     = address.address_line_1 || '';
    SC.fields['f_address_2'].value     = address.address_line_2 || '';
    SC.fields['f_city'].value          = address.city     || '';
    SC.fields['f_state'].value         = address.state    || '';
    SC.fields['f_zip'].value           = address.zip_code || '';
    SC.fields['f_rep_name'].value      = c.rep_name  || '';
    SC.fields['f_rep_phone'].value     = c.rep_phone || '';

    // Secondary phones
    SC.secPhoneCont.innerHTML = '';
    (phone.secondary_no || []).forEach(p => scRenderSecondaryPhone(p.type, p.number));

    // Secondary emails
    SC.secEmailCont.innerHTML = '';
    (email.secondary || []).forEach(e => scRenderSecondaryEmail(e.type, e.address));

    // Reference
    fillReference(ref);
}

// ========== TOGGLE COMPANY SECTION ==========
function scToggleCompany() {
    const selected = document.querySelector('input[name="sc_type"]:checked')?.value;

    if (selected === 'company') {
        SC.companySection.classList.remove('hidden');
        SC.fullNameLabel.innerHTML = 'Company Name <span class="text-red-500">*</span>';
        SC.nameHint.textContent    = 'Company Name';
    } else {
        SC.companySection.classList.add('hidden');
        SC.fullNameLabel.innerHTML = 'Name <span class="text-red-500">*</span>';
        SC.nameHint.textContent    = 'Full Name';
    }
}

// ========== SECONDARY PHONE ==========
function scRenderSecondaryPhone(type = 'mobile', number = '') {
    const div = document.createElement('div');
    div.className = 'flex gap-2 sc-secondary-phone-input';
    div.innerHTML = `
        <select name="sc_secondary_phone_type[]" disabled
            class="w-1/3 px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="mobile"  ${type==='mobile' ?'selected':''}>Mobile</option>
            <option value="home"    ${type==='home'   ?'selected':''}>Home</option>
            <option value="work"    ${type==='work'   ?'selected':''}>Work</option>
            <option value="other"   ${type==='other'  ?'selected':''}>Other</option>
        </select>
        <input type="tel" name="sc_secondary_phone_number[]" value="${number}" disabled
            class="flex-grow px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
            placeholder="+1 (555) 987-6543">
        <button type="button" onclick="this.closest('.sc-secondary-phone-input').remove()"
            class="px-3 py-2 text-red-600 hover:text-red-800 hidden sc-remove-btn">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    `;
    SC.secPhoneCont.appendChild(div);
}

function scAddSecondaryPhone() {
    scRenderSecondaryPhone();
    const rows = SC.secPhoneCont.querySelectorAll('.sc-secondary-phone-input');
    const last = rows[rows.length - 1];
    last.querySelectorAll('input, select').forEach(el => {
        el.disabled = false;
        el.classList.replace('bg-gray-50', 'bg-white');
    });
    last.querySelector('.sc-remove-btn').classList.remove('hidden');
}

// ========== SECONDARY EMAIL ==========
function scRenderSecondaryEmail(type = 'work', address = '') {
    const div = document.createElement('div');
    div.className = 'flex gap-2 sc-secondary-email-input';
    div.innerHTML = `
        <select name="sc_secondary_email_type[]" disabled
            class="w-1/3 px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="work"     ${type==='work'    ?'selected':''}>Work</option>
            <option value="personal" ${type==='personal'?'selected':''}>Personal</option>
            <option value="other"    ${type==='other'   ?'selected':''}>Other</option>
        </select>
        <input type="email" name="sc_secondary_email_address[]" value="${address}" disabled
            class="flex-grow px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
            placeholder="john.secondary@example.com">
        <button type="button" onclick="this.closest('.sc-secondary-email-input').remove()"
            class="px-3 py-2 text-red-600 hover:text-red-800 hidden sc-remove-btn">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    `;
    SC.secEmailCont.appendChild(div);
}

function scAddSecondaryEmail() {
    scRenderSecondaryEmail();
    const rows = SC.secEmailCont.querySelectorAll('.sc-secondary-email-input');
    const last = rows[rows.length - 1];
    last.querySelectorAll('input, select').forEach(el => {
        el.disabled = false;
        el.classList.replace('bg-gray-50', 'bg-white');
    });
    last.querySelector('.sc-remove-btn').classList.remove('hidden');
}

// ========== EDIT MODE TOGGLE ==========
function enableEdit() {
    isEditMode = true;

    SC_TEXT_FIELDS.forEach(id => {
        const el = SC.fields[id];
        if (!el) return;
        el.disabled = false;
        el.classList.replace('bg-gray-50', 'bg-white');
    });

    document.querySelectorAll('input[name="sc_type"]').forEach(r => {
        r.disabled = false;
        r.addEventListener('change', scToggleCompany);
    });

    document.querySelectorAll('.sc-secondary-phone-input, .sc-secondary-email-input').forEach(row => {
        row.querySelectorAll('input, select').forEach(el => {
            el.disabled = false;
            el.classList.replace('bg-gray-50', 'bg-white');
        });
        row.querySelector('.sc-remove-btn')?.classList.remove('hidden');
    });

    SC.addPhoneBtn.classList.remove('hidden');
    SC.addEmailBtn.classList.remove('hidden');

    SC.editBtn.style.display   = 'none';
    SC.saveBtn.style.display   = 'inline-flex';
    SC.cancelBtn.style.display = 'inline-flex';

    enableEditReference();
}

function disableEdit() {
    isEditMode = false;

    SC_TEXT_FIELDS.forEach(id => {
        const el = SC.fields[id];
        if (!el) return;
        el.disabled = true;
        el.classList.replace('bg-white', 'bg-gray-50');
    });

    document.querySelectorAll('input[name="sc_type"]').forEach(r => { r.disabled = true; });

    document.querySelectorAll('.sc-secondary-phone-input, .sc-secondary-email-input').forEach(row => {
        row.querySelectorAll('input, select').forEach(el => {
            el.disabled = true;
            el.classList.replace('bg-white', 'bg-gray-50');
        });
        row.querySelector('.sc-remove-btn')?.classList.add('hidden');
    });

    SC.addPhoneBtn.classList.add('hidden');
    SC.addEmailBtn.classList.add('hidden');

    SC.editBtn.style.display   = 'inline-flex';
    SC.saveBtn.style.display   = 'none';
    SC.cancelBtn.style.display = 'none';

    disableEditReference();
}

function cancelEdit() {
    fillForm(originalClientData, originalRefData);
    disableEdit();
}

// ========== SAVE ==========
async function saveClient() {
    SC.saveBtn.disabled  = true;
    SC.saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

    // Collect secondary phones
    const secPhoneTypes   = [...document.querySelectorAll('[name="sc_secondary_phone_type[]"]')].map(el => el.value);
    const secPhoneNumbers = [...document.querySelectorAll('[name="sc_secondary_phone_number[]"]')].map(el => el.value);

    // Collect secondary emails
    const secEmailTypes = [...document.querySelectorAll('[name="sc_secondary_email_type[]"]')].map(el => el.value);
    const secEmailAddrs = [...document.querySelectorAll('[name="sc_secondary_email_address[]"]')].map(el => el.value);

    // Sync reference from input if user typed
    if (SC.refInput.value.includes(' | ')) {
        const parts = SC.refInput.value.split(' | ');
        selectedReferenceData = {
            employee_sys_id: parts[0].trim(),
            employee_name:   parts[1].trim()
        };
    }

    const payload = {
        sys_id:    originalClientData.sys_id,
        type:      document.querySelector('input[name="sc_type"]:checked')?.value || 'general',
        full_name: SC.fields['f_name'].value,
        phone: {
            primary_no:   SC.fields['f_primary_phone'].value,
            secondary_no: secPhoneTypes.map((t, i) => ({ type: t, number: secPhoneNumbers[i] }))
        },
        email: {
            primary:   SC.fields['f_primary_email'].value,
            secondary: secEmailTypes.map((t, i) => ({ type: t, address: secEmailAddrs[i] }))
        },
        address: {
            address_line_1: SC.fields['f_address_1'].value,
            address_line_2: SC.fields['f_address_2'].value,
            city:           SC.fields['f_city'].value,
            state:          SC.fields['f_state'].value,
            zip_code:       SC.fields['f_zip'].value,
        },
        rep_name:  SC.fields['f_rep_name'].value,
        rep_phone: SC.fields['f_rep_phone'].value,
        reference: selectedReferenceData
    };

    try {
        const res    = await fetch(UPDATE_CLIENT_API, {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify(payload)
        });
        const result = await res.json();

        if (result.success) {
            originalClientData = {
                ...originalClientData,
                type:      payload.type,
                name:      payload.full_name.toUpperCase(),
                phone:     JSON.stringify(payload.phone),
                email:     JSON.stringify(payload.email),
                address:   JSON.stringify(payload.address),
                rep_name:  payload.rep_name,
                rep_phone: payload.rep_phone,
            };
            disableEdit();
            if (typeof showToast === 'function') showToast('Client updated successfully!', 'success');
        } else {
            if (typeof showToast === 'function') showToast(result.message || 'Update failed', 'error');
        }
    } catch (err) {
        if (typeof showToast === 'function') showToast('Network error: ' + err.message, 'error');
    } finally {
        SC.saveBtn.disabled  = false;
        SC.saveBtn.innerHTML = '<i class="fas fa-save"></i> Save';
    }
}

// ========== INIT ==========
document.addEventListener('DOMContentLoaded', () => {
    initSCDom();       // cache all DOM references first
    setupScRefSearch(); // then wire up events
    loadClientInfo();   // then load data
});
</script>