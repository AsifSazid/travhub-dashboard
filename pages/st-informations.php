<?php
if (empty($travelerId)) {
    $travelerId = $_GET['traveler_id'] ?? $_GET['id'] ?? '';
}
?>
    <style>
        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .step {
            display: none;
        }

        .step.active {
            display: block;
        }

        .form-section {
            border-left: 4px solid #3b82f6;
        }

        .summary-item {
            border-bottom: 1px solid #e5e7eb;
            padding: 12px 0;
        }

        .dynamic-field-group {
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            padding: 1rem;
            margin-bottom: 1rem;
            background-color: #f9fafb;
        }

        .address-group {
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            padding: 1rem;
            margin-bottom: 1rem;
            background-color: #f9fafb;
        }

        .family-member-group {
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            padding: 1rem;
            margin-bottom: 1rem;
            background-color: #f9fafb;
        }

        .conditional-block {
            display: none;
        }

        .conditional-block.active {
            display: block;
        }

        .step-nav-item {
            cursor: pointer;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .step-nav-item:hover {
            background-color: #f3f4f6;
        }

        .step-nav-item.active {
            border-left-color: #3b82f6;
            background-color: #eff6ff;
        }

        .step-nav-item.completed .step-icon {
            background-color: #10b981;
            color: white;
        }

        .step-nav-item.current .step-icon {
            background-color: #3b82f6;
            color: white;
        }

        .progress-bar {
            transition: width 0.5s ease-in-out;
        }
    </style>

    <!-- Traveller Information Form -->
    <div>
        <!-- Header bar -->
        <div class="flex justify-between items-center mb-4">
            <div>
                <h2 class="text-xl font-bold text-gray-800">
                    Traveller: <span id="traveler-name-display" class="font-mono text-blue-600"><?= htmlspecialchars($travelerId ?? '') ?></span>
                </h2>
                <p class="text-gray-600 text-sm" id="save-status">Loading...</p>
            </div>
            <div class="flex items-center space-x-2">
                <!-- (2026-12-26, Feature F1) conflict badge — hidden unless there are
                     pending conflicts; async entry point to the compare-UI -->
                <button id="conflict-badge" onclick="openConflictsModal()"
                        class="hidden bg-amber-500 hover:bg-amber-600 text-white font-medium py-2 px-3 rounded-lg transition duration-300 text-sm">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    <span id="conflict-badge-count">0</span> Conflict<span id="conflict-badge-plural">s</span>
                </button>
                <button id="history-btn" onclick="openHistoryModal()"
                        class="bg-gray-200 hover:bg-gray-300 text-gray-700 font-medium py-2 px-3 rounded-lg transition duration-300 text-sm">
                    <i class="fas fa-clock-rotate-left mr-1"></i>History
                </button>
                <button id="save-exit" class="bg-blue-500 hover:bg-blue-600 text-white font-medium py-2 px-4 rounded-lg transition duration-300 text-sm">
                    <i class="fas fa-save mr-2"></i>Save & Exit
                </button>
            </div>
        </div>

        <!-- (2026-12-26, Feature F1) Conflicts modal — Accept/Reject pending
             document-vs-current-value conflicts. Opened from the badge above
             (async path) or immediately after a blocked commit from
             smart-upload.php (sync path, via ?show_conflicts=1). -->
        <div id="conflicts-modal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
            <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full mx-4 max-h-[80vh] overflow-y-auto">
                <div class="flex justify-between items-center p-4 border-b">
                    <h3 class="text-lg font-bold text-gray-800">Pending Conflicts</h3>
                    <button onclick="closeConflictsModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                <div id="conflicts-list" class="p-4 space-y-3">Loading...</div>
            </div>
        </div>

        <!-- (2026-12-26, Issue #12) History modal — full field-change ledger -->
        <div id="history-modal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
            <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full mx-4 max-h-[80vh] overflow-y-auto">
                <div class="flex justify-between items-center p-4 border-b">
                    <h3 class="text-lg font-bold text-gray-800">Field Change History</h3>
                    <button onclick="closeHistoryModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                <div id="history-list" class="p-4 space-y-2">Loading...</div>
            </div>
        </div>

        <!-- Progress -->
        <div class="pt-2 pb-4">
            <div class="flex justify-between mb-2">
                <span class="text-sm font-medium text-gray-700">Progress</span>
                <span class="text-sm font-medium text-gray-500"><span id="current-step">1</span> of <span id="total-steps">16</span></span>
            </div>
            <div class="w-full bg-gray-200 rounded-full h-2.5">
                <div id="progress-bar" class="bg-green-600 h-2.5 rounded-full progress-bar" style="width: 6.25%"></div>
            </div>
        </div>

        <!-- Main Content Area -->
        <div class="flex flex-col md:flex-row pt-4 gap-4">
            <!-- Step Navigation Sidebar -->
            <div class="w-full md:w-64 flex-shrink-0 mb-6 md:mb-0">
                <div class="bg-gray-50 rounded-lg p-4 sticky top-4 max-h-[70vh] overflow-y-auto">
                    <h3 class="font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-list-ol mr-2 text-blue-500"></i>
                        Form Steps
                    </h3>
                    <div id="step-navigation" class="space-y-2">
                        <!-- Step navigation items will be dynamically generated here -->
                    </div>
                </div>
            </div>

            <!-- Form Steps -->
            <div id="form-steps" class="flex-1 min-w-0">
                <!-- Steps will be dynamically generated here -->
            </div>
        </div>

        <!-- Navigation Buttons -->
        <div class="flex justify-between pt-4 pb-2">
            <button id="prev-btn" class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-medium py-2 px-6 rounded-lg transition duration-300 flex items-center">
                <i class="fas fa-arrow-left mr-2"></i> Previous
            </button>
            <div>
                <button id="next-btn" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-6 rounded-lg transition duration-300 flex items-center">
                    Save & Next Step <i class="fas fa-arrow-right ml-2"></i>
                </button>
            </div>
            <button id="submit-btn" class="hidden bg-green-600 hover:bg-green-700 text-white font-medium py-2 px-6 rounded-lg transition duration-300">
                Submit Form
            </button>
        </div>
    </div>


    <script>
        const TRAVELER_SYS_ID = <?= json_encode($travelerId ?? '') ?>;
        // (2026-12-26, dev-404 fix) this file is include()'d by show-travelers.php,
        // which already defines $ip_port from ../ippath.txt (same pattern as
        // st-details.php's $updateApi). The fetch() calls below used to hardcode
        // root-absolute "/api/travelers/..." URLs, which 404'd whenever the app
        // isn't hosted at the server root (e.g. local dev under /tmss/) — fixed by
        // prefixing every one of them with API_BASE instead.
        const API_BASE = <?= json_encode($ip_port ?? '') ?>;

        // Application state
        const state = {
            currentStep: 0,
            totalSteps: 10,
            pnr: '',
            applicant: {
                id: '',
                completed: false,
                passportInfo: {},
                contactInfo: {
                    primary_phone_no: '',
                    secondary_phone_no: '',
                    work_phone_no: '',
                    emails: [''],
                    phones: [''],
                    addresses: [{
                        line1: '',
                        line2: '',
                        city: '',
                        state: '',
                        postalCode: '',
                        isCorrespondence: false,
                        livedInFor: '',
                        ownershipStatus: ''
                    }],
                    preferred_other_phone_no: ''
                },
                nidInfo: {
                    has_nid: null
                },
                familyInfo: {
                    relationshipStatus: '',
                    familyMembers: [],
                    hasRelativeInUK: null,
                    relativeAddress: {
                        line1: '',
                        line2: '',
                        city: '',
                        state: '',
                        postalCode: ''
                    }
                },
                accommodationDetails: {
                    hasAddress: null,
                    hotels: [''],
                    addresses: [{
                        line1: '',
                        line2: '',
                        city: '',
                        state: '',
                        postalCode: ''
                    }],
                    custom_accommodation: ''
                },
                employmentInfo: {
                    employmentStatus: '',
                    jobDetails: '',
                    yearlyEarning: '',
                    jobTitle: '',
                    monthlyIncome: '',
                    jobDescription: ''
                },
                incomeExpenditure: {
                    haveSavings: null,
                    planningToExpense: '',
                    totalExpenseInBd: '',
                    paymentInfo: [{
                        currency: '',
                        amount: '',
                        paidFor: ''
                    }]
                },
                travelInfo: {
                    visitMainReason: '',
                    businessReasonToVisitUk: '',
                    tourismReasonToVisitUk: '',
                    activities: '',
                    arrivalDate: '',
                    leaveDate: ''
                },
                travelHistory: {
                    history: ''
                },
                travelInfoForUSA: {
                    ti_travel_purpose: '',
                    ti_have_travel_plan: '',
                    ti_intended_arrival_date: '',
                    ti_stay_length: '',
                    ti_length_type: '',
                    ti_arrival_date: '',
                    ti_arrival_flight_no: '',
                    ti_arrival_city: '',
                    ti_departure_date: '',
                    ti_departure_flight_no: '',
                    ti_departure_city: '',
                    locations: [{
                        address_line_1: '',
                        address_line_2: '',
                        city: '',
                        state: '',
                        zip_code: ''
                    }],
                    trip_payment: '',
                    trip_paying_person_surname: '',
                    ti_trip_paying_person_given_name: '',
                    ti_trip_paying_person_telephone: '',
                    ti_trip_paying_person_email: '',
                    _trip_paying_person_relationship: '',
                    trip_paying_person_have_same_address: true,
                    ti_trip_paying_person_address_line_1: '',
                    ti_trip_paying_person_address_line_2: '',
                    ti_trip_paying_person_address_city: '',
                    ti_trip_paying_person_address_state: '',
                    ti_trip_paying_person_address_zip_code: '',
                    trip_paying_person_address_country: ''
                },
                travelHistoryForUSA: {
                    pust_have_ever_issued: false,
                    pust_last_issued_visa_date: '',
                    pust_visa_no: '',
                    pust_remember_visa_no: false,
                    pust_have_applied_same_visa: false,
                    pust_have_applied_same_country: false,
                    pust_have_travelled_before: false,
                    previousTravels: [{
                        arrival_date: '',
                        staying_length: ''
                    }],
                    pust_have_social_security_no: false,
                    pust_social_security_no: '',
                    pust_have_us_tin: false,
                    pust_us_tin: '',
                    pust_have_us_driving_license: false,
                    driverLicenses: [{
                        license_no: '',
                        state: ''
                    }],
                    pust_have_ten_fingerprint: false,
                    pust_have_refused_us_visa: false,
                    pust_visa_refusal_explain: '',
                    pust_have_legal_permanent_resident: false,
                    pust_have_us_visa_lost: false,
                    pust_have_us_visa_cancelled: false
                },
                usContactInfo: {
                    usci_contact_type: '',
                    usci_contact_person_surname: '',
                    usci_contact_person_given_name: '',
                    'usci contact person telephone': '',
                    'usci contact person email': '',
                    'usci contact person relationship': '',
                    'usci contact person address line 1': '',
                    'usci contact person address line 2': '',
                    'usci contact person address city': '',
                    'usci contact person address state': '',
                    'usci contact person address zip code': ''
                },
                workInfoForUSA: {
                    wi_primary_occupation_type: '',
                    wi_company_or_school_name: '',
                    wi_salary: '',
                    wi_your_duties: '',
                    wi_company_or_school_address_line_1: '',
                    wi_company_or_school_address_line_2: '',
                    wi_company_or_school_address_city: '',
                    wi_company_or_school_address_state: '',
                    wi_company_or_school_address_zip_code: '',
                    wi_company_or_school_address_country: '',
                    wi_company_or_school_address_telephone: '',
                    have_previous_experience: false,
                    previousEmployment: [{
                        wi_pre_company_name: '',
                        wi_pre_company_job_title: '',
                        wi_pre_company_supervisor_surname: '',
                        wi_pre_company_supervisor_given_name: '',
                        wi_pre_employment_started: '',
                        wi_pre_employment_ended: '',
                        wi_pre_company_salary: '',
                        wi_pre_company_address_line_1: '',
                        wi_pre_company_address_line_2: '',
                        wi_pre_company_address_city: '',
                        wi_pre_company_address_state: '',
                        wi_pre_company_address_zip_code: '',
                        wi_pre_company_address_country: '',
                        wi_pre_company_address_telephone: '',
                        wi_pre_company_duties: ''
                    }]
                },
                educationalInfo: {
                    edi_have_attended_secondary_level: false,
                    institutions: [{
                        name: '',
                        course: '',
                        attendanceFrom: '',
                        attendanceTo: '',
                        edi_institution_address_line_1: '',
                        edi_institution_address_line_2: '',
                        edi_institution_address_city: '',
                        edi_institution_address_state: '',
                        edi_institution_address_zip_code: '',
                        edi_institution_address_country: ''
                    }]
                },
                otherInfo: {
                    oi_spoken_language_list: '',
                    oi_have_travel_country_5years: false,
                    oi_travelled_country: [],
                    oi_have_you_belong_orgntion: false,
                    oi_organization_name: [],
                    oi_have_special_skills: false,
                    oi_special_skills: '',
                    oi_have_served_military: false,
                    oi_military_service: [{
                        oi_sm_country_name: '',
                        oi_sm_service_branch: '',
                        oi_sm_rank: '',
                        oi_militay_speciality: '',
                        oi_sm_serve_from: '',
                        oi_sm_serve_to: ''
                    }]
                }
            },
            steps: [
                { name: 'Passport Information',    icon: 'fa-passport',        description: 'Passport details' },
                { name: 'Personal Information',    icon: 'fa-user',            description: 'Personal & identity details' },
                { name: 'Contact Information',     icon: 'fa-address-card',    description: 'Phone, email & address' },
                { name: 'NID Information',         icon: 'fa-id-card',         description: 'National Identity Card details' },
                { name: 'Family Information',      icon: 'fa-users',           description: 'Family members & details' },
                { name: 'Employment Information',  icon: 'fa-briefcase',       description: 'Job & work details' },
                { name: 'Income & Expenditure',    icon: 'fa-chart-line',      description: 'Financial information' },
                { name: 'Travel History',          icon: 'fa-history',         description: 'Previous travel history' },
                { name: 'Educational Information', icon: 'fa-graduation-cap',  description: 'Educational background' },
                { name: 'Other Information',       icon: 'fa-info-circle',     description: 'Languages & additional info' },
            ]
        };

        // Country data
        const countries = [
            { code: 'BD', name: 'Bangladesh' },
            { code: 'USA', name: 'United States' },
            { code: 'UK', name: 'United Kingdom' },
            { code: 'IN', name: 'India' },
            { code: 'CA', name: 'Canada' },
            { code: 'AU', name: 'Australia' },
            { code: 'DE', name: 'Germany' },
            { code: 'FR', name: 'France' },
            { code: 'TH', name: 'Thailand' },
            { code: 'MY', name: 'Malaysia' },
            { code: 'SA', name: 'Saudi Arabia' },
            { code: 'AE', name: 'UAE' },
            { code: 'SG', name: 'Singapore' },
        ];

        // Initialize
        document.addEventListener('DOMContentLoaded', async function() {
            document.getElementById('prev-btn').addEventListener('click', previousStep);
            document.getElementById('next-btn').addEventListener('click', nextStep);
            document.getElementById('submit-btn').addEventListener('click', submitForm);
            document.getElementById('save-exit').addEventListener('click', saveAndExit);

            generateFormSteps();
            generateStepNavigation();
            updateUI();

            // (2026-12-26, pre-existing bug found & fixed during
            // Details<->Information sync project testing) generateFormSteps()
            // above renders the form BEFORE loadFromDB() has populated
            // state.applicant.* from the database — so any field loadFromDB()
            // sets (date_of_birth and everything else loaded there) was never
            // actually reflected in the visible DOM on first page load; only
            // a later user-triggered re-render (e.g. editing some other field)
            // would ever show it. Re-render once loadFromDB() resolves so the
            // initially-displayed form actually reflects the loaded data.
            if (TRAVELER_SYS_ID) {
                await loadFromDB();
                generateFormSteps();
            }
            if (TRAVELER_SYS_ID) await refreshConflictBadge();

            // (2026-12-26, F1) sync path — arriving here right after a
            // blocked commit from smart-upload.php opens the conflicts
            // modal immediately instead of just showing the badge.
            if (new URLSearchParams(window.location.search).get('show_conflicts') === '1') {
                openConflictsModal();
            }
        });

        // Generate step navigation sidebar
        function generateStepNavigation() {
            const stepNavContainer = document.getElementById('step-navigation');
            stepNavContainer.innerHTML = '';

            state.steps.forEach((step, index) => {
                const isCurrent = index === state.currentStep;
                const isCompleted = isStepCompleted(index);

                const stepNavItem = document.createElement('div');
                stepNavItem.className = `step-nav-item p-3 rounded-lg ${isCurrent ? 'active current' : ''} ${isCompleted ? 'completed' : ''}`;
                stepNavItem.dataset.step = index;

                stepNavItem.innerHTML = `
                    <div class="flex items-center">
                        <div class="step-icon w-8 h-8 rounded-full flex items-center justify-center mr-3 ${isCompleted ? 'bg-green-500 text-white' : isCurrent ? 'bg-blue-500 text-white' : 'bg-gray-200 text-gray-600'}">
                            <i class="fas ${step.icon} text-sm"></i>
                        </div>
                        <div class="flex-1">
                            <div class="font-medium text-gray-800">${step.name}</div>
                            <div class="text-xs text-gray-500">${step.description}</div>
                        </div>
                        ${isCompleted ? '<i class="fas fa-check text-green-500 ml-2"></i>' : ''}
                    </div>
                `;

                stepNavItem.addEventListener('click', function() {
                    const stepIndex = parseInt(this.dataset.step);
                    jumpToStep(stepIndex);
                });

                stepNavContainer.appendChild(stepNavItem);
            });
        }

        // Check if a step is completed
        function isStepCompleted(stepIndex) {
            const applicant = state.applicant;

            switch (stepIndex) {
                case 0: return !!(applicant.passportInfo.pp_given_name && applicant.passportInfo.pp_family_name && applicant.passportInfo.pp_number);
                case 1: return !!(applicant.passportInfo.pi_marital_status);
                case 2: return !!(applicant.contactInfo.phones[0] || applicant.contactInfo.emails[0]);
                case 3: return applicant.nidInfo.has_nid !== null;
                case 4: return applicant.familyInfo.familyMembers.length > 0;
                case 5: return !!(applicant.employmentInfo.employmentStatus);
                case 6: return applicant.incomeExpenditure.haveSavings !== null;
                case 7: return true;
                case 8: return applicant.educationalInfo.edi_have_attended_secondary_level !== null;
                case 9: return true;
                default: return false;
            }
        }

        // Jump to a specific step
        function jumpToStep(stepIndex) {
            state.currentStep = stepIndex;
            generateFormSteps();
            generateStepNavigation();
            updateUI();
            saveToLocalStorage();
        }

        // Generate form steps
        function generateFormSteps() {
            const formStepsContainer = document.getElementById('form-steps');
            formStepsContainer.innerHTML = '';

            state.steps.forEach((step, index) => {
                const stepElement = document.createElement('div');
                stepElement.className = `step fade-in ${index === state.currentStep ? 'active' : ''}`;
                stepElement.id = `step-${index}`;

                stepElement.innerHTML = `
                    <h2 class="text-xl font-bold text-gray-800 mb-6">${step.name}</h2>
                    <div class="bg-gray-50 p-6 rounded-lg form-section">
                        ${generateStepContent(index)}
                    </div>
                `;

                formStepsContainer.appendChild(stepElement);
            });

            // Update the total steps display
            document.getElementById('total-steps').textContent = state.totalSteps;
        }

        // Generate content for each step
        function generateStepContent(stepIndex) {
            const applicant = state.applicant;
            switch (stepIndex) {
                case 0: return generatePassportInfoStep(applicant);
                case 1: return generatePersonalStep(applicant);
                case 2: return generateContactInfoStep(applicant);
                case 3: return generateNIDInfoStep(applicant);
                case 4: return generateFamilyInfoStep(applicant);
                case 5: return generateEmploymentInfoStep(applicant);
                case 6: return generateIncomeExpenditureStep(applicant);
                case 7: return generateTravelHistoryStep(applicant);
                case 8: return generateEducationInfoStepForUSA(applicant);
                case 9: return generateOtherInfoStepForUSA(applicant);
                default: return '<p>Step content not defined.</p>';
            }
        }

        // Generate Passport Information step
        function generatePassportInfoStep(applicant) {
            return `
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Given Name *</label>
                        <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.passportInfo.pp_given_name || ''}" 
                               onchange="updateApplicantData('passportInfo', 'pp_given_name', this.value)" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Family Name *</label>
                        <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.passportInfo.pp_family_name || ''}" 
                               onchange="updateApplicantData('passportInfo', 'pp_family_name', this.value)" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Passport Type *</label>
                        <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                onchange="updateApplicantData('passportInfo', 'pp_type', this.value)" required>
                            <option value="">Select Type</option>
                            <option value="Regular" ${(applicant.passportInfo.pp_type === 'Regular') ? 'selected' : ''}>Regular</option>
                            <option value="Official" ${(applicant.passportInfo.pp_type === 'Official') ? 'selected' : ''}>Official</option>
                            <option value="Diplomatic" ${(applicant.passportInfo.pp_type === 'Diplomatic') ? 'selected' : ''}>Diplomatic</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Gender *</label>
                        <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                onchange="updateApplicantData('passportInfo', 'pp_gender', this.value)" required>
                            <option value="">Select</option>
                            <option value="male" ${applicant.passportInfo.pp_gender === 'male' ? 'selected' : ''}>Male</option>
                            <option value="female" ${applicant.passportInfo.pp_gender === 'female' ? 'selected' : ''}>Female</option>
                            <option value="other" ${applicant.passportInfo.pp_gender === 'other' ? 'selected' : ''}>Other</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Place of Birth *</label>
                        <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.passportInfo.pp_pob || ''}" 
                               onchange="updateApplicantData('passportInfo', 'pp_pob', this.value)" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Date of Birth *</label>
                        <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.passportInfo.pp_dob || ''}" 
                               onchange="updateApplicantData('passportInfo', 'pp_dob', this.value)" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Passport Number *</label>
                        <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.passportInfo.pp_number || ''}" 
                               onchange="updateApplicantData('passportInfo', 'pp_number', this.value)" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Issuing Authority *</label>
                        <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.passportInfo.pp_issuing_authority || ''}" 
                               onchange="updateApplicantData('passportInfo', 'pp_issuing_authority', this.value)" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Issue Date *</label>
                        <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.passportInfo.pp_issue_date || ''}" 
                               onchange="updateApplicantData('passportInfo', 'pp_issue_date', this.value)" required>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Expiry Date *</label>
                        <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                               value="${applicant.passportInfo.pp_expiry_date || ''}"
                               onchange="updateApplicantData('passportInfo', 'pp_expiry_date', this.value)" required>
                    </div>
                </div>
                <p class="text-sm text-gray-500 mt-4">* Required fields</p>

                <!-- (2026-12-26, Details<->Information sync project) Emergency
                     Contact previously existed ONLY on the Details tab
                     (passport_info.bio_info.emergency_contact) with no
                     Information-tab UI at all — added here so both tabs can
                     edit the same data. Saved via the passport_info category
                     (same as the rest of this step), nested under
                     emergency_contact, matching update.php's existing
                     special-cased merge for that key. -->
                <div class="mt-8 pt-6 border-t border-gray-200">
                    <h4 class="text-gray-800 font-semibold mb-4">Emergency Contact</h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-gray-700 mb-2">Name</label>
                            <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                   value="${(applicant.passportInfo.pp_emergency_contact || {}).name || ''}"
                                   onchange="updateEmergencyContactField('name', this.value)">
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Relationship</label>
                            <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                   value="${(applicant.passportInfo.pp_emergency_contact || {}).relationship || ''}"
                                   onchange="updateEmergencyContactField('relationship', this.value)">
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Telephone</label>
                            <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                   value="${(applicant.passportInfo.pp_emergency_contact || {}).telephone || ''}"
                                   onchange="updateEmergencyContactField('telephone', this.value)">
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Address</label>
                            <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                   value="${(applicant.passportInfo.pp_emergency_contact || {}).address || ''}"
                                   onchange="updateEmergencyContactField('address', this.value)">
                        </div>
                    </div>
                </div>
            `;
        }

        // (2026-12-26, Details<->Information sync project) helper for the
        // Emergency Contact fields added above — keeps them nested under
        // passportInfo.pp_emergency_contact in state, mirroring how
        // update.php stores/merges emergency_contact as a nested object.
        function updateEmergencyContactField(field, value) {
            if (!state.applicant.passportInfo.pp_emergency_contact) {
                state.applicant.passportInfo.pp_emergency_contact = {};
            }
            state.applicant.passportInfo.pp_emergency_contact[field] = value;
        }

        // ── Step 1: Personal Information ─────────────────────────────────────────
        function generatePersonalStep(applicant) {
            const pi = applicant.passportInfo || {};
            const wi = applicant.workInfoForUSA || {};
            return `
                <div class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 mb-2">Other Name / Nickname?</label>
                            <div class="flex space-x-4">
                                <label class="inline-flex items-center">
                                    <input type="radio" name="pi_have_other_name" value="yes"
                                           ${pi.pi_have_other_name === 'yes' ? 'checked' : ''}
                                           onchange="updateApplicantData('passportInfo', 'pi_have_other_name', 'yes'); generateFormSteps();">
                                    <span class="ml-2">Yes</span>
                                </label>
                                <label class="inline-flex items-center">
                                    <input type="radio" name="pi_have_other_name" value="no"
                                           ${!pi.pi_have_other_name || pi.pi_have_other_name === 'no' ? 'checked' : ''}
                                           onchange="updateApplicantData('passportInfo', 'pi_have_other_name', 'no'); generateFormSteps();">
                                    <span class="ml-2">No</span>
                                </label>
                            </div>
                            ${pi.pi_have_other_name === 'yes' ? `
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <input type="text" placeholder="Other Given Name"
                                       value="${pi.pi_other_given_name || ''}"
                                       class="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                       onchange="updateApplicantData('passportInfo', 'pi_other_given_name', this.value)">
                                <input type="text" placeholder="Other Surname"
                                       value="${pi.pi_other_sur_name || ''}"
                                       class="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                       onchange="updateApplicantData('passportInfo', 'pi_other_sur_name', this.value)">
                            </div>` : ''}
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Marital / Relationship Status *</label>
                            <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                    onchange="updateApplicantData('passportInfo', 'pi_marital_status', this.value)" required>
                                <option value="">Select Marital Status</option>
                                <option value="Single"   ${pi.pi_marital_status === 'Single'   ? 'selected' : ''}>Single</option>
                                <option value="Married"  ${pi.pi_marital_status === 'Married'  ? 'selected' : ''}>Married</option>
                                <option value="Divorced" ${pi.pi_marital_status === 'Divorced' ? 'selected' : ''}>Divorced</option>
                                <option value="Widowed"  ${pi.pi_marital_status === 'Widowed'  ? 'selected' : ''}>Widowed</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Country of Birth *</label>
                            <input type="text" placeholder="e.g. Bangladesh"
                                   value="${pi.pi_cob || ''}"
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                   onchange="updateApplicantData('passportInfo', 'pi_cob', this.value)">
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Occupation Type</label>
                            <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                    onchange="updateApplicantData('workInfoForUSA', 'wi_primary_occupation_type', this.value)">
                                <option value="">Select</option>
                                <option value="Student"        ${wi.wi_primary_occupation_type === 'Student'        ? 'selected' : ''}>Student</option>
                                <option value="Homemaker"      ${wi.wi_primary_occupation_type === 'Homemaker'      ? 'selected' : ''}>Homemaker</option>
                                <option value="Retired"        ${wi.wi_primary_occupation_type === 'Retired'        ? 'selected' : ''}>Retired</option>
                                <option value="Government"     ${wi.wi_primary_occupation_type === 'Government'     ? 'selected' : ''}>Government</option>
                                <option value="Private Sector" ${wi.wi_primary_occupation_type === 'Private Sector' ? 'selected' : ''}>Private Sector</option>
                                <option value="Business"       ${wi.wi_primary_occupation_type === 'Business'       ? 'selected' : ''}>Business</option>
                                <option value="Unemployed"     ${wi.wi_primary_occupation_type === 'Unemployed'     ? 'selected' : ''}>Unemployed</option>
                            </select>
                        </div>
                    </div>
                </div>`;
        }

        // Generate Contact Information step
        function generateContactInfoStep(applicant) {
            const generateCountryOptions = (selectedValue) => {
                return countries.map(country =>
                    `<option value="${country.code}" ${(selectedValue === country.code) ? 'selected' : ''}>${country.name}</option>`
                ).join('');
            };

            let emailsHTML = '';
            applicant.contactInfo.emails.forEach((email, index) => {
                emailsHTML += `
                    <div class="dynamic-field-group flex items-end">
                        <div class="flex-1">
                            <label class="block text-gray-700 mb-2">Email Address ${index > 0 ? index + 1 : ''}</label>
                            <input type="email" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                   value="${email}" 
                                   onchange="updateContactArrayData('emails', ${index}, this.value)" ${index === 0 ? 'required' : ''}>
                        </div>
                        ${index > 0 ? `
                            <button type="button" class="ml-2 bg-red-500 hover:bg-red-600 text-white p-2 rounded-lg" onclick="removeContactField('emails', ${index})">
                                <i class="fas fa-times"></i>
                            </button>
                        ` : ''}
                    </div>
                `;
            });

            let phonesHTML = '';
            applicant.contactInfo.phones.forEach((phone, index) => {
                phonesHTML += `
                    <div class="dynamic-field-group flex items-end mt-4">
                        <div class="flex-1">
                            <label class="block text-gray-700 mb-2">Other Phone Number ${index > 0 ? index + 1 : ''}</label>
                            <input type="tel" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                   value="${phone}" 
                                   onchange="updateContactArrayData('phones', ${index}, this.value)" ${index === 0 ? 'required' : ''}>
                        </div>
                        ${index > 0 ? `
                            <button type="button" class="ml-2 bg-red-500 hover:bg-red-600 text-white p-2 rounded-lg" onclick="removeContactField('phones', ${index})">
                                <i class="fas fa-times"></i>
                            </button>
                        ` : ''}
                    </div>
                `;
            });

            let addressesHTML = '';
            applicant.contactInfo.addresses.forEach((address, index) => {
                addressesHTML += `
                    <div class="address-group">
                        <div class="flex justify-between items-center mb-4">
                            <h4 class="font-medium text-gray-700">Address ${index + 1}</h4>
                            ${index > 0 ? `
                                <button type="button" class="bg-red-500 hover:bg-red-600 text-white py-1 px-3 rounded-lg text-sm" onclick="removeContactField('addresses', ${index})">
                                    Remove Address
                                </button>
                            ` : ''}
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="md:col-span-2">
                                <label class="block text-gray-700 mb-2">Line 1 *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${address.line1 || ''}" 
                                       onchange="updateContactAddressData(${index}, 'line1', this.value)" required>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-gray-700 mb-2">Line 2</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${address.line2 || ''}" 
                                       onchange="updateContactAddressData(${index}, 'line2', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">City *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${address.city || ''}" 
                                       onchange="updateContactAddressData(${index}, 'city', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">State *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${address.state || ''}" 
                                       onchange="updateContactAddressData(${index}, 'state', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Postal Code *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${address.postalCode || ''}" 
                                       onchange="updateContactAddressData(${index}, 'postalCode', this.value)" required>
                            </div>
                        </div>
                    </div>
                `;
            });

            return `
                <div class="space-y-6">
                    <h3 class="text-xl font-bold text-gray-800 mb-4">Personal Information</h3>
                    
                    <div>
                        <label class="block text-gray-700 mb-2">Do you have other name?</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="pi_have_other_name" value="1" ${applicant.passportInfo.pi_have_other_name ? 'checked' : ''} onchange="toggleConditionalBlock('other-name', true); updateApplicantData('passportInfo', 'pi_have_other_name', true)">
                                <span class="ml-2">Yes</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="pi_have_other_name" value="0" ${!applicant.passportInfo.pi_have_other_name ? 'checked' : ''} onchange="toggleConditionalBlock('other-name', false); updateApplicantData('passportInfo', 'pi_have_other_name', false)">
                                <span class="ml-2">No</span>
                            </label>
                        </div>
                    </div>

                    <div id="other-name" class="conditional-block" style="display: ${applicant.passportInfo.pi_have_other_name ? 'block' : 'none'};">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-gray-700 mb-2">Other Surname</label>
                                <input type="text" name="pi_other_sur_name" value="${applicant.passportInfo.pi_other_sur_name || ''}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" onchange="updateApplicantData('passportInfo', 'pi_other_sur_name', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Other Given Name</label>
                                <input type="text" name="pi_other_given_name" value="${applicant.passportInfo.pi_other_given_name || ''}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" onchange="updateApplicantData('passportInfo', 'pi_other_given_name', this.value)">
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 mb-2">Marital/Relationship Status *</label>
                            <select name="pi_marital_status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" onchange="updateApplicantData('passportInfo', 'pi_marital_status', this.value)" required>
                                <option value="">Select Marital Status</option>
                                <option value="Single" ${(applicant.passportInfo.pi_marital_status === 'Single') ? 'selected' : ''}>Single</option>
                                <option value="Married" ${(applicant.passportInfo.pi_marital_status === 'Married') ? 'selected' : ''}>Married</option>
                                <option value="Divorced" ${(applicant.passportInfo.pi_marital_status === 'Divorced') ? 'selected' : ''}>Divorced</option>
                                <option value="Widowed" ${(applicant.passportInfo.pi_marital_status === 'Widowed') ? 'selected' : ''}>Widowed</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Country of Birth *</label>
                            <select name="pi_cob" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" onchange="updateApplicantData('passportInfo', 'pi_cob', this.value)" required>
                                <option value="">Select Country</option>
                                ${generateCountryOptions(applicant.passportInfo.pi_cob)}
                            </select>
                        </div>
                    </div>

                    <div class="border-t pt-6">
                        <h3 class="text-xl font-bold text-gray-800 mb-4">Contact Details</h3>
                        
                        <div>
                            <h3 class="text-lg font-medium text-gray-800 mb-4">Email Addresses</h3>
                            ${emailsHTML}
                            <button type="button" class="mt-2 bg-blue-500 hover:bg-blue-600 text-white py-2 px-4 rounded-lg flex items-center" onclick="addContactField('emails')">
                                <i class="fas fa-plus mr-2"></i> Add Another Email
                            </button>
                        </div>
                        
                        <div>
                            <h3 class="text-lg font-medium text-gray-800 mb-4">Phone Numbers</h3>
                            <div>
                                <label class="block text-gray-700 mb-2">Primary Phone Number *</label>
                                <input type="tel" name="pi_primary_no" value="${applicant.contactInfo.primary_no || ''}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" onchange="updateApplicantData('contactInfo', 'pi_primary_no', this.value)" required>
                            </div>
                            <div class="mt-4">
                                <label class="block text-gray-700 mb-2">Secondary Phone Number</label>
                                <input type="tel" name="pi_secondary_no" value="${applicant.contactInfo.secondary_no || ''}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" onchange="updateApplicantData('contactInfo', 'pi_secondary_no', this.value)">
                            </div>
                            ${phonesHTML}
                            <button type="button" class="mt-2 bg-blue-500 hover:bg-blue-600 text-white py-2 px-4 rounded-lg flex items-center" onclick="addContactField('phones')">
                                <i class="fas fa-plus mr-2"></i> Add Other Phone
                            </button>
                        </div>
                        
                        <div>
                            <h3 class="text-lg font-medium text-gray-800 mb-4">Addresses</h3>
                            ${addressesHTML}
                            <button type="button" class="mt-2 bg-blue-500 hover:bg-blue-600 text-white py-2 px-4 rounded-lg flex items-center" onclick="addContactField('addresses')">
                                <i class="fas fa-plus mr-2"></i> Add Another Address
                            </button>
                        </div>
                    </div>
                </div>
            `;
        }

        // Generate NID Information step
        function generateNIDInfoStep(applicant) {
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Do you have a valid national identity card? *</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="has_nid" value="yes" class="h-4 w-4 text-blue-600" 
                                       ${applicant.nidInfo.has_nid === true ? 'checked' : ''}
                                       onchange="updateApplicantData('nidInfo', 'has_nid', this.value === 'yes')" required>
                                <span class="ml-2">Yes</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="has_nid" value="no" class="h-4 w-4 text-blue-600"
                                       ${applicant.nidInfo.has_nid === false ? 'checked' : ''}
                                       onchange="updateApplicantData('nidInfo', 'has_nid', this.value === 'yes')" required>
                                <span class="ml-2">No</span>
                            </label>
                        </div>
                    </div>
                    
                    <div id="nid-details" class="${applicant.nidInfo.has_nid ? 'block' : 'hidden'}">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-gray-700 mb-2">NID Number *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.nidInfo.nid_number || ''}" 
                                       onchange="updateApplicantData('nidInfo', 'nid_number', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Issuing Authority *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.nidInfo.nid_issuing_authority || ''}" 
                                       onchange="updateApplicantData('nidInfo', 'nid_issuing_authority', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Issue Date (If applicable)</label>
                                <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.nid_isue_date || ''}"
                                       onchange="updateApplicantData('nidInfo', 'nid_isue_date', this.value)">
                            </div>
                        </div>

                        <!-- (2026-12-26, Details<->Information sync project)
                             these fields previously existed ONLY on the
                             Details tab's NID card — added here so both tabs
                             share the same data. Stored under their canonical
                             (Details-tab) key names directly, matching
                             NID_CANONICAL_MAP's pass-through for
                             unrecognized keys in server/info_merge.php. -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-6">
                            <div>
                                <label class="block text-gray-700 mb-2">PIN</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.pin || ''}"
                                       onchange="updateApplicantData('nidInfo', 'pin', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Name (Bangla)</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.name_bn || ''}"
                                       onchange="updateApplicantData('nidInfo', 'name_bn', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Name (English)</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.name_en || ''}"
                                       onchange="updateApplicantData('nidInfo', 'name_en', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Father's Name</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.father_name || ''}"
                                       onchange="updateApplicantData('nidInfo', 'father_name', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Mother's Name</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.mother_name || ''}"
                                       onchange="updateApplicantData('nidInfo', 'mother_name', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Date of Birth</label>
                                <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.date_of_birth || ''}"
                                       onchange="updateApplicantData('nidInfo', 'date_of_birth', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Blood Group</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.blood_group || ''}"
                                       onchange="updateApplicantData('nidInfo', 'blood_group', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Address</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       value="${applicant.nidInfo.address || ''}"
                                       onchange="updateApplicantData('nidInfo', 'address', this.value)">
                            </div>
                        </div>
                    </div>
                </div>
                <p class="text-sm text-gray-500 mt-4">* Required fields</p>
            `;
        }

        // Generate Family Information step
        function generateFamilyInfoStep(applicant) {
            let familyMembersHTML = '';
            applicant.familyInfo.familyMembers.forEach((member, index) => {
                familyMembersHTML += `
                    <div class="family-member-group">
                        <div class="flex justify-between items-center mb-4">
                            <h4 class="font-medium text-gray-700">Family Member ${index + 1}</h4>
                            <button type="button" class="bg-red-500 hover:bg-red-600 text-white py-1 px-3 rounded-lg text-sm" onclick="removeFamilyMember(${index})">
                                Remove Member
                            </button>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-gray-700 mb-2">Relation *</label>
                                <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                        onchange="updateFamilyMemberData(${index}, 'relation', this.value)" required>
                                    <option value="">Select</option>
                                    <option value="father" ${member.relation === 'father' ? 'selected' : ''}>Father</option>
                                    <option value="mother" ${member.relation === 'mother' ? 'selected' : ''}>Mother</option>
                                    <option value="spouse" ${member.relation === 'spouse' ? 'selected' : ''}>Spouse</option>
                                    <option value="son" ${member.relation === 'son' ? 'selected' : ''}>Son</option>
                                    <option value="daughter" ${member.relation === 'daughter' ? 'selected' : ''}>Daughter</option>
                                    <option value="brother" ${member.relation === 'brother' ? 'selected' : ''}>Brother</option>
                                    <option value="sister" ${member.relation === 'sister' ? 'selected' : ''}>Sister</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Given Name *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${member.givenName || ''}" 
                                       onchange="updateFamilyMemberData(${index}, 'givenName', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Family Name *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${member.familyName || ''}" 
                                       onchange="updateFamilyMemberData(${index}, 'familyName', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Date of Birth</label>
                                <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${member.dob || ''}" 
                                       onchange="updateFamilyMemberData(${index}, 'dob', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Country of Nationality</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${member.nationality || ''}" 
                                       onchange="updateFamilyMemberData(${index}, 'nationality', this.value)">
                            </div>
                        </div>
                    </div>
                `;
            });

            return `
                <div class="space-y-6">
                    <div>
                        <h3 class="text-lg font-medium text-gray-800 mb-4">Family Members</h3>
                        ${familyMembersHTML || '<p class="text-gray-500">No family members added yet.</p>'}
                        <button type="button" class="mt-2 bg-blue-500 hover:bg-blue-600 text-white py-2 px-4 rounded-lg flex items-center" onclick="addFamilyMember()">
                            <i class="fas fa-plus mr-2"></i> Add Family Member
                        </button>
                    </div>
                    

                </div>
            `;
        }

        // Generate Accommodation Details step
        function generateAccommodationDetailsStep(applicant) {
            if (!applicant.accommodationDetails.hotels) {
                applicant.accommodationDetails.hotels = [''];
            }
            if (!applicant.accommodationDetails.addresses) {
                applicant.accommodationDetails.addresses = [{
                    line1: '',
                    line2: '',
                    city: '',
                    state: '',
                    postalCode: ''
                }];
            }

            let addressesHTML = '';
            applicant.accommodationDetails.addresses.forEach((address, index) => {
                const hotelValue = applicant.accommodationDetails.hotels[index] || '';

                addressesHTML += `
                    <div class="address-group">
                        <div class="flex justify-between items-center mb-4">
                            <h4 class="font-medium text-gray-700">Accommodation Address ${index + 1}</h4>
                            ${index > 0 ? `
                                <button type="button" class="bg-red-500 hover:bg-red-600 text-white py-1 px-3 rounded-lg text-sm" onclick="removeAccommodationAddress(${index})">
                                    Remove Address
                                </button>
                            ` : ''}
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="md:col-span-2">
                                <label class="block text-gray-700 mb-2">Hotel Name (if applicable)</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                    value="${hotelValue}" 
                                    onchange="updateAccommodationHotel(${index}, this.value)">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-gray-700 mb-2">Address Line 1 *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                    value="${address.line1 || ''}" 
                                    onchange="updateAccommodationAddressData(${index}, 'line1', this.value)" ${applicant.accommodationDetails.hasAddress ? 'required' : ''}>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-gray-700 mb-2">Address Line 2</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                    value="${address.line2 || ''}" 
                                    onchange="updateAccommodationAddressData(${index}, 'line2', this.value)">
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">City *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                    value="${address.city || ''}" 
                                    onchange="updateAccommodationAddressData(${index}, 'city', this.value)" ${applicant.accommodationDetails.hasAddress ? 'required' : ''}>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">State/Province *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                    value="${address.state || ''}" 
                                    onchange="updateAccommodationAddressData(${index}, 'state', this.value)" ${applicant.accommodationDetails.hasAddress ? 'required' : ''}>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Postal Code *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                    value="${address.postalCode || ''}" 
                                    onchange="updateAccommodationAddressData(${index}, 'postalCode', this.value)" ${applicant.accommodationDetails.hasAddress ? 'required' : ''}>
                            </div>
                        </div>
                    </div>
                `;
            });

            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Do you have accommodation arranged in the UK? *</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="ad_have_address" value="yes" class="h-4 w-4 text-blue-600" 
                                    ${applicant.accommodationDetails.hasAddress === true ? 'checked' : ''}
                                    onchange="updateApplicantData('accommodationDetails', 'hasAddress', this.value === 'yes')" required>
                                <span class="ml-2">Yes</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="ad_have_address" value="no" class="h-4 w-4 text-blue-600"
                                    ${applicant.accommodationDetails.hasAddress === false ? 'checked' : ''}
                                    onchange="updateApplicantData('accommodationDetails', 'hasAddress', this.value === 'yes')" required>
                                <span class="ml-2">No</span>
                            </label>
                        </div>
                    </div>
                    
                    ${applicant.accommodationDetails.hasAddress === true ? `
                        <div>
                            <h3 class="text-lg font-medium text-gray-800 mb-4">Accommodation Details</h3>
                            ${addressesHTML}
                            <button type="button" class="mt-2 bg-blue-500 hover:bg-blue-600 text-white py-2 px-4 rounded-lg flex items-center" onclick="addAccommodationAddress()">
                                <i class="fas fa-plus mr-2"></i> Add Another Accommodation
                            </button>
                        </div>
                    ` : ''}
                    
                    ${applicant.accommodationDetails.hasAddress === false ? `
                        <div>
                            <h3 class="text-lg font-medium text-gray-800 mb-4">Accommodation Plans</h3>
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <label class="block text-gray-700 mb-2">Please describe your accommodation plans in the UK:</label>
                                <textarea 
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                    rows="4"
                                    placeholder="Example: I plan to stay in hotels and will book accommodation upon arrival..."
                                    onchange="updateApplicantData('accommodationDetails', 'custom_accommodation', this.value)"
                                >${applicant.accommodationDetails.custom_accommodation || ''}</textarea>
                            </div>
                        </div>
                    ` : ''}
                </div>
                <p class="text-sm text-gray-500 mt-4">* Required fields</p>
            `;
        }

        // Generate Employment Information step
        function generateEmploymentInfoStep(applicant) {
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">What is your employment status? *</label>
                        <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                onchange="updateApplicantData('employmentInfo', 'employmentStatus', this.value)" required>
                            <option value="">Select</option>
                            <option value="business-man" ${applicant.employmentInfo.employmentStatus === 'business-man' ? 'selected' : ''}>Businessman</option>
                            <option value="employed" ${applicant.employmentInfo.employmentStatus === 'employed' ? 'selected' : ''}>Employed</option>
                            <option value="self-employed" ${applicant.employmentInfo.employmentStatus === 'self-employed' ? 'selected' : ''}>Self-Employed</option>
                            <option value="student" ${applicant.employmentInfo.employmentStatus === 'student' ? 'selected' : ''}>Student</option>
                            <option value="unemployed" ${applicant.employmentInfo.employmentStatus === 'unemployed' ? 'selected' : ''}>Unemployed</option>
                            <option value="retired" ${applicant.employmentInfo.employmentStatus === 'retired' ? 'selected' : ''}>Retired</option>
                        </select>
                    </div>
                    
                    <div id="employment-details">
                        ${applicant.employmentInfo.employmentStatus === 'business-man' ? `
                            <div>
                                <label class="block text-gray-700 mb-2">What is your business title? *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.employmentInfo.businessTitle || ''}" 
                                       onchange="updateApplicantData('employmentInfo', 'businessTitle', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">What is your business details? *</label>
                                <textarea type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       onchange="updateApplicantData('employmentInfo', 'businessDetails', this.value)" required>${applicant.employmentInfo.businessDetails || ''}</textarea>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">How much do you earn from this business in a year? *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.employmentInfo.yearlyEarning || ''}" 
                                       onchange="updateApplicantData('employmentInfo', 'yearlyEarning', this.value)" required>
                            </div>
                        ` : ''}

                        ${applicant.employmentInfo.employmentStatus === 'self-employed' ? `
                            <div>
                                <label class="block text-gray-700 mb-2">What is your job? *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.employmentInfo.jobDetails || ''}" 
                                       onchange="updateApplicantData('employmentInfo', 'jobDetails', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">How much do you earn from this job in a year? *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.employmentInfo.yearlyEarning || ''}" 
                                       onchange="updateApplicantData('employmentInfo', 'yearlyEarning', this.value)" required>
                            </div>
                        ` : ''}
                        
                        ${applicant.employmentInfo.employmentStatus === 'employed' ? `
                            <div>
                                <label class="block text-gray-700 mb-2">Job Title *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.employmentInfo.jobTitle || ''}" 
                                       onchange="updateApplicantData('employmentInfo', 'jobTitle', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">How much do you earn each month - after tax? *</label>
                                <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       value="${applicant.employmentInfo.monthlyIncome || ''}" 
                                       onchange="updateApplicantData('employmentInfo', 'monthlyIncome', this.value)" required>
                            </div>
                            <div>
                                <label class="block text-gray-700 mb-2">Job Description</label>
                                <textarea class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" rows="3"
                                          onchange="updateApplicantData('employmentInfo', 'jobDescription', this.value)">${applicant.employmentInfo.jobDescription || ''}</textarea>
                            </div>
                        ` : ''}
                    </div>
                </div>
                <p class="text-sm text-gray-500 mt-4">* Required fields</p>
            `;
        }

        // Generate Income & Expenditure step
        function generateIncomeExpenditureStep(applicant) {
            let paymentInfoHTML = '';
            if (applicant.incomeExpenditure.paymentInfo) {
                applicant.incomeExpenditure.paymentInfo.forEach((payment, index) => {
                    paymentInfoHTML += `
                        <div class="dynamic-field-group">
                            <div class="flex justify-between items-center mb-4">
                                <h4 class="font-medium text-gray-700">Payment Source ${index + 1}</h4>
                                ${index > 0 ? `
                                    <button type="button" class="bg-red-500 hover:bg-red-600 text-white py-1 px-3 rounded-lg text-sm" onclick="removePaymentInfo(${index})">
                                        Remove Payment
                                    </button>
                                ` : ''}
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-gray-700 mb-2">Currency</label>
                                    <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                           value="${payment.currency || ''}" 
                                           onchange="updatePaymentInfoData(${index}, 'currency', this.value)">
                                </div>
                                <div>
                                    <label class="block text-gray-700 mb-2">Amount</label>
                                    <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                           value="${payment.amount || ''}" 
                                           onchange="updatePaymentInfoData(${index}, 'amount', this.value)">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-gray-700 mb-2">What are you being paid for</label>
                                    <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                           value="${payment.paidFor || ''}" 
                                           onchange="updatePaymentInfoData(${index}, 'paidFor', this.value)">
                                </div>
                            </div>
                        </div>
                    `;
                });
            }

            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Do you have another or any savings?</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="have_savings" value="yes" class="h-4 w-4 text-blue-600" 
                                       ${applicant.incomeExpenditure.haveSavings === true ? 'checked' : ''}
                                       onchange="updateApplicantData('incomeExpenditure', 'haveSavings', this.value === 'yes')">
                                <span class="ml-2">Yes</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="have_savings" value="no" class="h-4 w-4 text-blue-600"
                                       ${applicant.incomeExpenditure.haveSavings === false ? 'checked' : ''}
                                       onchange="updateApplicantData('incomeExpenditure', 'haveSavings', this.value === 'yes')">
                                <span class="ml-2">No</span>
                            </label>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 mb-2">How much money are you personally planning to spend on your visit to the UK? *</label>
                        <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.incomeExpenditure.planningToExpense || ''}" 
                               onchange="updateApplicantData('incomeExpenditure', 'planningToExpense', this.value)" required>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 mb-2">What is the total amount of money you spend each month?</label>
                        <input type="text" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                               value="${applicant.incomeExpenditure.totalExpenseInBd || ''}" 
                               onchange="updateApplicantData('incomeExpenditure', 'totalExpenseInBd', this.value)">
                    </div>
                    
                    <div>
                        <h3 class="text-lg font-medium text-gray-800 mb-4">Payment Information</h3>
                        ${paymentInfoHTML}
                        <button type="button" class="mt-2 bg-blue-500 hover:bg-blue-600 text-white py-2 px-4 rounded-lg flex items-center" onclick="addPaymentInfo()">
                            <i class="fas fa-plus mr-2"></i> Add Payment Source
                        </button>
                    </div>
                </div>
            `;
        }

        // Generate Travel Information step
        function generateTravelInfoStep(applicant) {
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">What is the main reason for your visit to the UK? *</label>
                        <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                onchange="updateApplicantData('travelInfo', 'visitMainReason', this.value)" required>
                            <option value="">Select</option>
                            <option value="tourism" ${applicant.travelInfo.visitMainReason === 'tourism' ? 'selected' : ''}>Tourism</option>
                            <option value="business" ${applicant.travelInfo.visitMainReason === 'business' ? 'selected' : ''}>Business</option>
                            <option value="study" ${applicant.travelInfo.visitMainReason === 'study' ? 'selected' : ''}>Study</option>
                            <option value="family" ${applicant.travelInfo.visitMainReason === 'family' ? 'selected' : ''}>Family Visit</option>
                            <option value="medical" ${applicant.travelInfo.visitMainReason === 'medical' ? 'selected' : ''}>Medical Treatment</option>
                        </select>
                    </div>
                    
                    <div id="travel-reason-details">
                        ${applicant.travelInfo.visitMainReason === 'business' ? `
                            <div>
                                <label class="block text-gray-700 mb-2">What is the main reason for your business visit to the UK?</label>
                                <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                        onchange="updateApplicantData('travelInfo', 'businessReasonToVisitUk', this.value)">
                                    <option value="">Select</option>
                                    <option value="meetings" ${applicant.travelInfo.businessReasonToVisitUk === 'meetings' ? 'selected' : ''}>Attend business meetings</option>
                                    <option value="training" ${applicant.travelInfo.businessReasonToVisitUk === 'training' ? 'selected' : ''}>Business-related training</option>
                                    <option value="conference" ${applicant.travelInfo.businessReasonToVisitUk === 'conference' ? 'selected' : ''}>Attend conference</option>
                                    <option value="negotiations" ${applicant.travelInfo.businessReasonToVisitUk === 'negotiations' ? 'selected' : ''}>Business negotiations</option>
                                </select>
                            </div>
                        ` : ''}
                        
                        ${applicant.travelInfo.visitMainReason === 'tourism' ? `
                            <div>
                                <label class="block text-gray-700 mb-2">What is the main reason for your holiday visit to the UK?</label>
                                <select class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                        onchange="updateApplicantData('travelInfo', 'tourismReasonToVisitUk', this.value)">
                                    <option value="">Select</option>
                                    <option value="tourist" ${applicant.travelInfo.tourismReasonToVisitUk === 'tourist' ? 'selected' : ''}>Tourist</option>
                                    <option value="family" ${applicant.travelInfo.tourismReasonToVisitUk === 'family' ? 'selected' : ''}>Visiting family</option>
                                    <option value="friends" ${applicant.travelInfo.tourismReasonToVisitUk === 'friends' ? 'selected' : ''}>Visiting friends</option>
                                </select>
                            </div>
                        ` : ''}
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 mb-2">Give details of the main purpose of your visit and anything else you plan to do on your trip.</label>
                        <textarea class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" rows="3"
                                  maxlength="500"
                                  onchange="updateApplicantData('travelInfo', 'activities', this.value)">${applicant.travelInfo.activities || ''}</textarea>
                        <p class="text-sm text-gray-500 mt-1">Maximum 500 characters</p>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-gray-700 mb-2">Date you plan to arrive in the UK *</label>
                            <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                   value="${applicant.travelInfo.arrivalDate || ''}" 
                                   onchange="updateApplicantData('travelInfo', 'arrivalDate', this.value)" required>
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Date you plan to leave the UK *</label>
                            <input type="date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                   value="${applicant.travelInfo.leaveDate || ''}" 
                                   onchange="updateApplicantData('travelInfo', 'leaveDate', this.value)" required>
                        </div>
                    </div>
                </div>
            `;
        }

        // Generate Travel History step
        function generateTravelHistoryStep(applicant) {
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Travel History</label>
                        <textarea class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" rows="25"
                                  placeholder="Please provide details of your travel history including countries visited, dates, and purpose of visit"
                                  onchange="updateApplicantData('travelHistory', 'history', this.value)">${applicant.travelHistory.history || ''}</textarea>
                        <p class="text-sm text-gray-500 mt-1">Provide details of countries visited, dates, and purpose of visit</p>
                    </div>
                </div>
            `;
        }

        // USA Steps (Simplified versions)
        function generatetravelInfoForUSAStep(applicant) {
            const ti = applicant.travelInfoForUSA || {};
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Purpose of Travel *</label>
                        <input type="text" name="ti_travel_purpose" 
                            value="${ti.ti_travel_purpose || ''}" 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            onchange="updateApplicantData('travelInfoForUSA', 'ti_travel_purpose', this.value)" required>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 mb-2">Date of Arrival in the USA</label>
                            <input type="date" 
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                value="${ti.ti_arrival_date || ''}" 
                                onchange="updateApplicantData('travelInfoForUSA', 'ti_arrival_date', this.value)">
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Date of Departure</label>
                            <input type="date" 
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                value="${ti.ti_departure_date || ''}" 
                                onchange="updateApplicantData('travelInfoForUSA', 'ti_departure_date', this.value)">
                        </div>
                    </div>
                </div>
            `;
        }

        function generateTravelCompanionStepForUSA(applicant) {
            const tci = applicant.travelInfoForUSA || {};
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Are you traveling with anyone?</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="tci_have_anyone" value="1" 
                                    ${tci.tci_have_anyone ? 'checked' : ''}
                                    onchange="updateApplicantData('travelInfoForUSA', 'tci_have_anyone', true)">
                                <span class="ml-2">Yes</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="tci_have_anyone" value="0" 
                                    ${!tci.tci_have_anyone ? 'checked' : ''}
                                    onchange="updateApplicantData('travelInfoForUSA', 'tci_have_anyone', false)">
                                <span class="ml-2">No</span>
                            </label>
                        </div>
                    </div>
                </div>
            `;
        }

        function generatePreviousTravelStepForUSA(applicant) {
            const pust = applicant.travelHistoryForUSA || {};
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Have you ever issued a visa to the USA?</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="pust_have_ever_issued" value="1" 
                                    ${pust.pust_have_ever_issued ? 'checked' : ''}
                                    onchange="updateApplicantData('travelHistoryForUSA', 'pust_have_ever_issued', true)">
                                <span class="ml-2">Yes</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="pust_have_ever_issued" value="0" 
                                    ${!pust.pust_have_ever_issued ? 'checked' : ''}
                                    onchange="updateApplicantData('travelHistoryForUSA', 'pust_have_ever_issued', false)">
                                <span class="ml-2">No</span>
                            </label>
                        </div>
                    </div>
                </div>
            `;
        }

        function generateUSContactStep(applicant) {
            const usci = applicant.usContactInfo || {};
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Contact Type</label>
                        <select name="usci_contact_type" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                onchange="updateApplicantData('usContactInfo', 'usci_contact_type', this.value)">
                            <option value="">Select Type</option>
                            <option value="Person" ${(usci.usci_contact_type === 'Person') ? 'selected' : ''}>Person</option>
                            <option value="Company" ${(usci.usci_contact_type === 'Company') ? 'selected' : ''}>Company</option>
                            <option value="Hotel" ${(usci.usci_contact_type === 'Hotel') ? 'selected' : ''}>Hotel</option>
                        </select>
                    </div>
                </div>
            `;
        }

        function generateWorkInfoStepForUSA(applicant) {
            const wi = applicant.workInfoForUSA || {};
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Primary Occupation Type *</label>
                        <select name="wi_primary_occupation_type" 
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                onchange="updateApplicantData('workInfoForUSA', 'wi_primary_occupation_type', this.value)" required>
                            <option value="">Select Category</option>
                            <option value="Student" ${(wi.wi_primary_occupation_type === 'Student') ? 'selected' : ''}>Student</option>
                            <option value="Homemaker" ${(wi.wi_primary_occupation_type === 'Homemaker') ? 'selected' : ''}>Homemaker</option>
                            <option value="Retired" ${(wi.wi_primary_occupation_type === 'Retired') ? 'selected' : ''}>Retired</option>
                            <option value="Government" ${(wi.wi_primary_occupation_type === 'Government') ? 'selected' : ''}>Government</option>
                            <option value="Private Sector" ${(wi.wi_primary_occupation_type === 'Private Sector') ? 'selected' : ''}>Private Sector</option>
                        </select>
                    </div>
                </div>
            `;
        }

        function generateEducationInfoStepForUSA(applicant) {
            const edi = applicant.educationalInfo || {};
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">Have you attended any educational institution at a secondary level or above?</label>
                        <div class="flex space-x-4">
                            <label class="inline-flex items-center">
                                <input type="radio" name="edi_have_attended_secondary_level" value="1" 
                                       ${edi.edi_have_attended_secondary_level ? 'checked' : ''}
                                       onchange="updateApplicantData('educationalInfo', 'edi_have_attended_secondary_level', true)">
                                <span class="ml-2">Yes</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="edi_have_attended_secondary_level" value="0" 
                                       ${!edi.edi_have_attended_secondary_level ? 'checked' : ''}
                                       onchange="updateApplicantData('educationalInfo', 'edi_have_attended_secondary_level', false)">
                                <span class="ml-2">No</span>
                            </label>
                        </div>
                    </div>
                </div>
            `;
        }

        function generateOtherInfoStepForUSA(applicant) {
            const oi = applicant.otherInfo || {};
            return `
                <div class="space-y-6">
                    <div>
                        <label class="block text-gray-700 mb-2">List of Languages Spoken</label>
                        <textarea name="oi_spoken_language_list" 
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                rows="3"
                                onchange="updateApplicantData('otherInfo', 'oi_spoken_language_list', this.value)">${oi.oi_spoken_language_list || ''}</textarea>
                    </div>
                </div>
            `;
        }

        // ========== FORM FIELD FUNCTIONS ==========

        // Contact field functions
        function addContactField(type) {
            if (type === 'emails') {
                state.applicant.contactInfo.emails.push('');
            } else if (type === 'phones') {
                state.applicant.contactInfo.phones.push('');
            } else if (type === 'addresses') {
                state.applicant.contactInfo.addresses.push({
                    line1: '',
                    line2: '',
                    city: '',
                    state: '',
                    postalCode: '',
                    isCorrespondence: false,
                    livedInFor: '',
                    ownershipStatus: ''
                });
            }
            generateFormSteps();
            saveToLocalStorage();
        }

        function removeContactField(type, index) {
            if (type === 'emails') {
                state.applicant.contactInfo.emails.splice(index, 1);
            } else if (type === 'phones') {
                state.applicant.contactInfo.phones.splice(index, 1);
            } else if (type === 'addresses') {
                state.applicant.contactInfo.addresses.splice(index, 1);
            }
            generateFormSteps();
            saveToLocalStorage();
        }

        function updateContactArrayData(field, index, value) {
            state.applicant.contactInfo[field][index] = value;
            saveToLocalStorage();
        }

        function updateContactAddressData(addressIndex, field, value) {
            state.applicant.contactInfo.addresses[addressIndex][field] = value;
            saveToLocalStorage();
        }

        // Family member functions
        function addFamilyMember() {
            if (!state.applicant.familyInfo.familyMembers) {
                state.applicant.familyInfo.familyMembers = [];
            }
            state.applicant.familyInfo.familyMembers.push({
                relation: '',
                givenName: '',
                familyName: '',
                dob: '',
                nationality: '',
                liveWith: false,
                travellingUK: false,
                passportNo: ''
            });
            generateFormSteps();
            saveToLocalStorage();
        }

        function removeFamilyMember(index) {
            state.applicant.familyInfo.familyMembers.splice(index, 1);
            generateFormSteps();
            saveToLocalStorage();
        }

        function updateFamilyMemberData(memberIndex, field, value) {
            state.applicant.familyInfo.familyMembers[memberIndex][field] = value;
            saveToLocalStorage();
        }

        function updateFamilyRelativeAddress(field, value) {
            state.applicant.familyInfo.relativeAddress[field] = value;
            saveToLocalStorage();
        }

        // Accommodation functions
        function addAccommodationAddress() {
            if (!state.applicant.accommodationDetails.addresses) {
                state.applicant.accommodationDetails.addresses = [];
            }
            if (!state.applicant.accommodationDetails.hotels) {
                state.applicant.accommodationDetails.hotels = [];
            }

            state.applicant.accommodationDetails.addresses.push({
                line1: '',
                line2: '',
                city: '',
                state: '',
                postalCode: ''
            });
            state.applicant.accommodationDetails.hotels.push('');
            generateFormSteps();
            saveToLocalStorage();
        }

        function removeAccommodationAddress(index) {
            state.applicant.accommodationDetails.addresses.splice(index, 1);
            state.applicant.accommodationDetails.hotels.splice(index, 1);
            generateFormSteps();
            saveToLocalStorage();
        }

        function updateAccommodationHotel(index, value) {
            if (!state.applicant.accommodationDetails.hotels) {
                state.applicant.accommodationDetails.hotels = [];
            }
            state.applicant.accommodationDetails.hotels[index] = value;
            saveToLocalStorage();
        }

        function updateAccommodationAddressData(addressIndex, field, value) {
            if (!state.applicant.accommodationDetails.addresses) {
                state.applicant.accommodationDetails.addresses = [];
            }
            state.applicant.accommodationDetails.addresses[addressIndex][field] = value;
            saveToLocalStorage();
        }

        // Payment functions
        function addPaymentInfo() {
            if (!state.applicant.incomeExpenditure.paymentInfo) {
                state.applicant.incomeExpenditure.paymentInfo = [];
            }
            state.applicant.incomeExpenditure.paymentInfo.push({
                currency: '',
                amount: '',
                paidFor: ''
            });
            generateFormSteps();
            saveToLocalStorage();
        }

        function removePaymentInfo(index) {
            state.applicant.incomeExpenditure.paymentInfo.splice(index, 1);
            generateFormSteps();
            saveToLocalStorage();
        }

        function updatePaymentInfoData(paymentIndex, field, value) {
            state.applicant.incomeExpenditure.paymentInfo[paymentIndex][field] = value;
            saveToLocalStorage();
        }

        // ========== CORE APPLICATION FUNCTIONS ==========

        function updateApplicantData(category, field, value) {
            state.applicant[category][field] = value;

            // Special handling for NID info
            if (category === 'nidInfo' && field === 'has_nid') {
                const nidDetails = document.getElementById('nid-details');
                if (value) {
                    nidDetails.classList.remove('hidden');
                    nidDetails.classList.add('block');
                } else {
                    nidDetails.classList.remove('block');
                    nidDetails.classList.add('hidden');
                }
            }

            // Special handling for employment status
            if (category === 'employmentInfo' && field === 'employmentStatus') {
                generateFormSteps();
            }

            // Special handling for travel reason
            if (category === 'travelInfo' && field === 'visitMainReason') {
                generateFormSteps();
            }

            // Special handling for accommodation hasAddress
            if (category === 'accommodationDetails' && field === 'hasAddress') {
                generateFormSteps();
            }

            generateStepNavigation();
            saveToLocalStorage();
            updateProgressIndicators();
        }

        async function nextStep() {
            await saveSectionToDB(state.currentStep);
            if (state.currentStep < state.totalSteps - 1) {
                state.currentStep++;
                generateFormSteps();
                generateStepNavigation();
                updateUI();
            } else {
                document.getElementById('submit-btn').classList.remove('hidden');
                document.getElementById('next-btn').classList.add('hidden');
            }
        }

        function previousStep() {
            if (state.currentStep > 0) {
                state.currentStep--;
                generateFormSteps();
                generateStepNavigation();
                updateUI();
                document.getElementById('submit-btn').classList.add('hidden');
                document.getElementById('next-btn').classList.remove('hidden');
            }
            saveToLocalStorage();
        }

        function updateUI() {
            document.querySelectorAll('.step').forEach((step, index) => {
                if (index === state.currentStep) {
                    step.classList.add('active');
                } else {
                    step.classList.remove('active');
                }
            });

            const progressPercentage = ((state.currentStep + 1) / state.totalSteps) * 100;
            document.getElementById('progress-bar').style.width = `${progressPercentage}%`;
            document.getElementById('current-step').textContent = state.currentStep + 1;

            if (state.currentStep === 0) {
                document.getElementById('prev-btn').classList.add('hidden');
            } else {
                document.getElementById('prev-btn').classList.remove('hidden');
            }

            if (state.currentStep === state.totalSteps - 1) {
                document.getElementById('submit-btn').classList.remove('hidden');
                document.getElementById('next-btn').classList.add('hidden');
            } else {
                document.getElementById('submit-btn').classList.add('hidden');
                document.getElementById('next-btn').classList.remove('hidden');
            }
        }

        function updateProgressIndicators() {
            const completedSteps = state.steps.filter((step, index) => isStepCompleted(index)).length;
            const progressPercentage = (completedSteps / state.totalSteps) * 100;
            document.getElementById('progress-bar').style.width = `${progressPercentage}%`;
        }

        function toggleConditionalBlock(blockId, show) {
            const block = document.getElementById(blockId);
            if (block) {
                if (show) {
                    block.style.display = 'block';
                    block.classList.add('active');
                } else {
                    block.style.display = 'none';
                    block.classList.remove('active');
                }
            }
        }

        function saveToLocalStorage() {}
        function loadFromLocalStorage() {}

        // ── Step → category mapping ────────────────────────────────────────────
        function getStepCategory(stepIndex) {
            const map = {
                0: { category: 'passport_info',   getData: () => {
                        // (2026-12-26, Details<->Information sync project)
                        // rename pp_emergency_contact -> emergency_contact
                        // before sending, matching the key name update.php's
                        // updatePassportInfo() and update_info.php's
                        // savePassportOrNidInfo() both special-case.
                        const pi = { ...state.applicant.passportInfo };
                        if (pi.pp_emergency_contact) {
                            pi.emergency_contact = pi.pp_emergency_contact;
                            delete pi.pp_emergency_contact;
                        }
                        return pi;
                    } },
                1: { category: 'personal_info',   getData: () => ({
                        ...state.applicant.passportInfo,
                        occupation_type: (state.applicant.workInfoForUSA || {}).wi_primary_occupation_type,
                    })},
                2: { category: 'personal_info',   getData: () => ({
                        phone:   state.applicant.contactInfo.phones,
                        email:   state.applicant.contactInfo.emails,
                        address: state.applicant.contactInfo.addresses,
                    })},
                3: { category: 'nid_info',         getData: () => state.applicant.nidInfo },
                4: { category: 'family_info',      getData: () => state.applicant.familyInfo },
                5: { category: 'employment_info',  getData: () => state.applicant.employmentInfo },
                6: { category: 'employment_info',  getData: () => ({
                        ...state.applicant.employmentInfo,
                        ...state.applicant.incomeExpenditure,
                    })},
                7: { category: 'others_info',      getData: () => ({
                        ...state.applicant.otherInfo,
                        travelHistory: state.applicant.travelHistory.history,
                    })},
                8: { category: 'educational_info', getData: () => state.applicant.educationalInfo },
                9: { category: 'others_info',      getData: () => state.applicant.otherInfo },
            };
            return map[stepIndex] || { category: null, getData: () => null };
        }

        // ── saveSectionToDB ────────────────────────────────────────────────────
        async function saveSectionToDB(stepIndex) {
            if (!TRAVELER_SYS_ID) return true;
            const { category, getData } = getStepCategory(stepIndex);
            if (!category) return true;
            const sectionData = getData();
            if (!sectionData) return true;
            setSaveStatus('Saving...', 'blue');
            try {
                const res = await fetch(API_BASE + 'api/travelers/update_info.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ traveler_id: TRAVELER_SYS_ID, category, data: sectionData }),
                });
                const result = await res.json();
                if (result.success) {
                    setSaveStatus('Saved ✓', 'green');
                    setTimeout(() => setSaveStatus('', 'gray'), 1500);
                    // (2026-12-26, Bug B fix) Full Name lives in personal_info here but the
                    // Details-tab header reads travelers.name — the backend now syncs that
                    // column on save (see update_info.php), so mirror it live in the DOM too,
                    // since st-details.php is already present (just hidden) in the same page.
                    if (category === 'personal_info' && sectionData && sectionData.full_name) {
                        const headerEl = document.getElementById('traveler-header-name');
                        if (headerEl) headerEl.textContent = sectionData.full_name;
                    }
                    // (2026-12-26, Details<->Information sync project) push
                    // this save's effect into the Details tab's DOM, live —
                    // it's present in the same page (CSS-toggled), exposing
                    // window.applyDetailsTabFieldSync for exactly this.
                    if (result.details_tab_sync && typeof window.applyDetailsTabFieldSync === 'function') {
                        window.applyDetailsTabFieldSync(category, result.details_tab_sync);
                    }
                    return true;
                }
                setSaveStatus('Save failed', 'red');
                return false;
            } catch(err) {
                setSaveStatus('Error: ' + err.message, 'red');
                return false;
            }
        }

        // (2026-12-26, Details<->Information sync project) public entry
        // point the Details tab's doUpdate() calls with the fields it just
        // saved, translated into THIS tab's wizard key names (see
        // server/info_merge.php's syncPassportFieldsToWizardKeys /
        // syncNidFieldsToWizardKeys on the PHP side). Updates in-memory
        // state and re-renders only if that step is the one currently shown
        // (re-rendering a hidden step would be wasted work and could reset
        // any in-progress edit on the visible step).
        window.applyInfoTabFieldSync = function (category, fieldMap) {
            if (!fieldMap) return;
            let targetStep = null;
            let targetCategory = null;
            if (category === 'passport_info') {
                targetStep = 0; targetCategory = 'passportInfo';
            } else if (category === 'nid_info') {
                targetStep = 3; targetCategory = 'nidInfo';
            }
            if (!targetCategory) return;
            if (!state.applicant[targetCategory]) state.applicant[targetCategory] = {};
            Object.keys(fieldMap).forEach(key => {
                if (fieldMap[key] !== undefined && fieldMap[key] !== null) {
                    state.applicant[targetCategory][key] = fieldMap[key];
                }
            });
            if (state.currentStep === targetStep) {
                generateFormSteps();
            }
        };

        // ── setSaveStatus ──────────────────────────────────────────────────────
        function setSaveStatus(msg, color) {
            const el = document.getElementById('save-status');
            if (!el) return;
            const colors = { green:'text-green-600', red:'text-red-600', blue:'text-blue-600', gray:'text-gray-500' };
            el.className = 'text-sm ' + (colors[color] || 'text-gray-500');
            el.textContent = msg;
        }

        // ════════════════════════════════════════════════════════════════════
        // (2026-12-26, Feature F1 / Issue #12) Conflict badge + History modal
        // ════════════════════════════════════════════════════════════════════
        async function refreshConflictBadge() {
            if (!TRAVELER_SYS_ID) return;
            try {
                const res = await fetch(`${API_BASE}api/travelers/info-conflicts.php?traveler_id=${encodeURIComponent(TRAVELER_SYS_ID)}`);
                const data = await res.json();
                const badge = document.getElementById('conflict-badge');
                if (!badge) return;
                if (data.success && data.count > 0) {
                    document.getElementById('conflict-badge-count').textContent = data.count;
                    document.getElementById('conflict-badge-plural').textContent = data.count === 1 ? '' : 's';
                    badge.classList.remove('hidden');
                } else {
                    badge.classList.add('hidden');
                }
            } catch (err) {
                console.warn('refreshConflictBadge error:', err);
            }
        }

        function fieldLabel(columnName, fieldPath) {
            const col = columnName.replace('_info', '').replace('_', ' ');
            return `${col.charAt(0).toUpperCase() + col.slice(1)} — ${fieldPath}`;
        }

        async function openConflictsModal() {
            const modal = document.getElementById('conflicts-modal');
            const list = document.getElementById('conflicts-list');
            modal.classList.remove('hidden');
            list.innerHTML = 'Loading...';

            try {
                const res = await fetch(`${API_BASE}api/travelers/info-conflicts.php?traveler_id=${encodeURIComponent(TRAVELER_SYS_ID)}`);
                const data = await res.json();
                if (!data.success || !data.conflicts.length) {
                    list.innerHTML = '<p class="text-gray-500 text-sm">No pending conflicts.</p>';
                    return;
                }
                list.innerHTML = data.conflicts.map(c => `
                    <div class="border rounded-lg p-3" data-uuid="${c.uuid}">
                        <p class="font-medium text-gray-800 text-sm mb-1">${fieldLabel(c.column_name, c.field_path)}</p>
                        <p class="text-xs text-gray-500 mb-2">
                            From ${c.source_doc_type || 'document'} upload on ${new Date(c.created_at).toLocaleString()}
                        </p>
                        <div class="grid grid-cols-2 gap-2 mb-3 text-sm">
                            <div class="bg-gray-50 rounded p-2">
                                <span class="text-xs text-gray-400 block">Current value</span>
                                <span class="font-mono">${escapeHtml(c.old_value ?? '—')}</span>
                            </div>
                            <div class="bg-amber-50 rounded p-2">
                                <span class="text-xs text-gray-400 block">New (from document)</span>
                                <span class="font-mono">${escapeHtml(c.new_value ?? '—')}</span>
                            </div>
                        </div>
                        <div class="flex space-x-2">
                            <button onclick="resolveConflict('${c.uuid}', true)" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-medium py-1.5 px-3 rounded">Accept new value</button>
                            <button onclick="resolveConflict('${c.uuid}', false)" class="bg-gray-200 hover:bg-gray-300 text-gray-700 text-xs font-medium py-1.5 px-3 rounded">Keep current value</button>
                        </div>
                    </div>
                `).join('');
            } catch (err) {
                list.innerHTML = `<p class="text-red-500 text-sm">Error: ${err.message}</p>`;
            }
        }

        function closeConflictsModal() {
            document.getElementById('conflicts-modal').classList.add('hidden');
        }

        async function resolveConflict(uuid, accept) {
            try {
                const res = await fetch(API_BASE + 'api/travelers/resolve-info-conflict.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ uuid, accept }),
                });
                const data = await res.json();
                if (data.success) {
                    const card = document.querySelector(`#conflicts-list [data-uuid="${uuid}"]`);
                    if (card) card.remove();
                    await refreshConflictBadge();
                    if (accept) {
                        // Re-load the form so the accepted value shows immediately
                        await loadFromDB();
                    }
                    const remaining = document.querySelectorAll('#conflicts-list [data-uuid]').length;
                    if (remaining === 0) {
                        document.getElementById('conflicts-list').innerHTML = '<p class="text-gray-500 text-sm">No more pending conflicts.</p>';
                    }
                } else {
                    alert('Could not resolve conflict: ' + (data.message || 'unknown error'));
                }
            } catch (err) {
                alert('Error resolving conflict: ' + err.message);
            }
        }

        async function openHistoryModal() {
            const modal = document.getElementById('history-modal');
            const list = document.getElementById('history-list');
            modal.classList.remove('hidden');
            list.innerHTML = 'Loading...';

            try {
                const res = await fetch(`${API_BASE}api/travelers/info-history.php?traveler_id=${encodeURIComponent(TRAVELER_SYS_ID)}`);
                const data = await res.json();
                if (!data.success || !data.history.length) {
                    list.innerHTML = '<p class="text-gray-500 text-sm">No history yet.</p>';
                    return;
                }
                const typeColors = {
                    update: 'text-gray-600', renewal: 'text-blue-600',
                    conflict_pending: 'text-amber-600', conflict_accepted: 'text-emerald-600',
                    conflict_rejected: 'text-red-500',
                };
                list.innerHTML = data.history.map(h => `
                    <div class="border-b pb-2 text-sm">
                        <div class="flex justify-between">
                            <span class="font-medium text-gray-800">${fieldLabel(h.column_name, h.field_path)}</span>
                            <span class="text-xs ${typeColors[h.change_type] || 'text-gray-500'}">${h.change_type.replace(/_/g,' ')}</span>
                        </div>
                        <div class="text-xs text-gray-500">
                            ${escapeHtml(h.old_value ?? '—')} → ${escapeHtml(h.new_value ?? '—')}
                            · ${h.source_type.replace('_',' ')} · ${new Date(h.created_at).toLocaleString()}
                        </div>
                    </div>
                `).join('');
            } catch (err) {
                list.innerHTML = `<p class="text-red-500 text-sm">Error: ${err.message}</p>`;
            }
        }

        function closeHistoryModal() {
            document.getElementById('history-modal').classList.add('hidden');
        }

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = String(str ?? '');
            return div.innerHTML;
        }

        // ── toInputDate helper ─────────────────────────────────────────────────
        function toInputDate(raw) {
            if (!raw) return '';
            raw = String(raw).trim();
            if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) return raw;
            const m = raw.match(/^(\d{2})-(\d{2})-(\d{4})$/);
            if (m) return `${m[3]}-${m[2]}-${m[1]}`;
            return '';
        }

        // ── loadFromDB ─────────────────────────────────────────────────────────
        async function loadFromDB() {
            setSaveStatus('Loading...', 'gray');
            try {
                const res  = await fetch(`${API_BASE}api/travelers/get_info.php?traveler_id=${TRAVELER_SYS_ID}`);
                const data = await res.json();
                if (!data.success) { setSaveStatus('Load failed', 'red'); return; }

                const nameEl = document.getElementById('traveler-name-display');
                if (nameEl && data.name) nameEl.textContent = data.name;

                // passport_info bio_info → Step 0
                const bio = (Array.isArray(data.passport_info) && data.passport_info.length)
                    ? (data.passport_info[0].bio_info || {}) : {};
                // (2026-12-29 fix) Gemini extraction sometimes emits given_name/first_name
                // instead of the canonical given_names key — fallback added so the field
                // doesn't silently stay blank when only the alias key is present.
                if (bio.given_names || bio.given_name || bio.first_name)
                                           state.applicant.passportInfo.pp_given_name       = bio.given_names || bio.given_name || bio.first_name;
                if (bio.surname || bio.family_name || bio.last_name)
                                           state.applicant.passportInfo.pp_family_name       = bio.surname || bio.family_name || bio.last_name;
                if (bio.passport_number)   state.applicant.passportInfo.pp_number            = bio.passport_number;
                if (bio.date_of_birth)     state.applicant.passportInfo.pp_dob              = toInputDate(bio.date_of_birth);
                if (bio.date_of_issue)     state.applicant.passportInfo.pp_issue_date        = toInputDate(bio.date_of_issue);
                if (bio.date_of_expiry)    state.applicant.passportInfo.pp_expiry_date       = toInputDate(bio.date_of_expiry);
                if (bio.place_of_birth)    state.applicant.passportInfo.pp_pob              = bio.place_of_birth;
                if (bio.issuing_authority) state.applicant.passportInfo.pp_issuing_authority = bio.issuing_authority;
                if (bio.sex) {
                    const s = bio.sex.toLowerCase();
                    state.applicant.passportInfo.pp_gender = s === 'm' ? 'male' : s === 'f' ? 'female' : s;
                }
                // (2026-12-26, Details<->Information sync project) load the
                // Emergency Contact fields added to this step's UI.
                if (bio.emergency_contact) {
                    state.applicant.passportInfo.pp_emergency_contact = { ...bio.emergency_contact };
                }

                // personal_info → Step 1
                const pi = data.personal_info || {};
                if (pi.gender)         state.applicant.passportInfo.pp_gender         = pi.gender;
                if (pi.place_of_birth) state.applicant.passportInfo.pp_pob            = pi.place_of_birth;
                if (pi.marital_status) state.applicant.passportInfo.pi_marital_status = pi.marital_status;
                if (pi.country_of_birth) state.applicant.passportInfo.pi_cob          = pi.country_of_birth;
                else if (bio.nationality) state.applicant.passportInfo.pi_cob = bio.nationality === 'BANGLADESHI' ? 'Bangladesh' : (bio.nationality || '');
                if (pi.occupation_type) {
                    if (!state.applicant.workInfoForUSA) state.applicant.workInfoForUSA = {};
                    state.applicant.workInfoForUSA.wi_primary_occupation_type = pi.occupation_type;
                }

                // Contact → Step 2
                const phoneData = data.phone || {};
                if (phoneData.primary_no) state.applicant.contactInfo.phones[0] = phoneData.primary_no;
                const emailData = data.email || {};
                if (emailData.primary) state.applicant.contactInfo.emails[0] = emailData.primary;
                const addr = data.address || {};
                if (addr.present) state.applicant.contactInfo.addresses[0].line1 = addr.present;
                else if (addr.permanent) state.applicant.contactInfo.addresses[0].line1 = addr.permanent;

                // nid_info → Step 3
                if (Array.isArray(data.nid_info) && data.nid_info.length) {
                    const nid = data.nid_info[0].bio_info || {};
                    state.applicant.nidInfo.has_nid = true;
                    // (2026-12-26, Details<->Information sync project)
                    // storage now uses "national_id" as the canonical key
                    // (matching the Details tab) — fall back to the old
                    // "nid_number" key for data saved before this fix.
                    if (nid.national_id) state.applicant.nidInfo.nid_number = nid.national_id;
                    else if (nid.nid_number) state.applicant.nidInfo.nid_number = nid.nid_number;
                    if (nid.nid_issuing_authority) state.applicant.nidInfo.nid_issuing_authority = nid.nid_issuing_authority;
                    if (nid.issue_date) state.applicant.nidInfo.nid_isue_date = toInputDate(nid.issue_date);
                    else if (nid.nid_isue_date) state.applicant.nidInfo.nid_isue_date = nid.nid_isue_date;
                    // (2026-12-26, Details<->Information sync project) load
                    // the NID extra fields added to this step's UI.
                    if (nid.pin) state.applicant.nidInfo.pin = nid.pin;
                    if (nid.name_bn) state.applicant.nidInfo.name_bn = nid.name_bn;
                    if (nid.name_en) state.applicant.nidInfo.name_en = nid.name_en;
                    if (nid.father_name) state.applicant.nidInfo.father_name = nid.father_name;
                    if (nid.mother_name) state.applicant.nidInfo.mother_name = nid.mother_name;
                    if (nid.date_of_birth) state.applicant.nidInfo.date_of_birth = toInputDate(nid.date_of_birth);
                    if (nid.blood_group) state.applicant.nidInfo.blood_group = nid.blood_group;
                    if (nid.address) state.applicant.nidInfo.address = nid.address;
                }

                // family_info → Step 4
                const fi = data.family_info || {};
                const members = Array.isArray(fi.familyMembers) ? fi.familyMembers : [];
                function splitName(full) {
                    if (!full) return { givenName: '', familyName: '' };
                    const parts = full.trim().split(/\s+/);
                    const fn = parts.length > 1 ? parts.pop() : '';
                    return { givenName: parts.join(' '), familyName: fn };
                }
                [['father', fi.father_name || bio.father_name],
                 ['mother', fi.mother_name || bio.mother_name],
                 ['spouse', fi.spouse_name || bio.spouse_name]].forEach(([rel, name]) => {
                    if (name && !members.find(m => m.relation === rel)) {
                        const n = splitName(name);
                        members.push({ relation: rel, givenName: n.givenName, familyName: n.familyName, dob: '', nationality: 'Bangladeshi' });
                    }
                });
                if (members.length) state.applicant.familyInfo.familyMembers = members;

                // employment_info → Step 5
                const ei = data.employment_info || {};
                if (ei.employmentStatus) state.applicant.employmentInfo.employmentStatus = ei.employmentStatus;
                if (ei.jobTitle)         state.applicant.employmentInfo.jobTitle          = ei.jobTitle;
                if (ei.jobDetails)       state.applicant.employmentInfo.jobDetails        = ei.jobDetails;
                if (ei.monthlyIncome)    state.applicant.employmentInfo.monthlyIncome     = ei.monthlyIncome;
                if (ei.yearlyEarning)    state.applicant.employmentInfo.yearlyEarning     = ei.yearlyEarning;

                // educational_info → Step 8
                const edi = data.educational_info || {};
                if (Array.isArray(edi) && edi.length) {
                    state.applicant.educationalInfo.edi_have_attended_secondary_level = true;
                    state.applicant.educationalInfo.institutions = edi;
                } else if (edi.institutions) {
                    state.applicant.educationalInfo.institutions = edi.institutions;
                    state.applicant.educationalInfo.edi_have_attended_secondary_level = true;
                }

                // others_info → Step 7, 9
                const oi = data.others_info || {};
                if (oi.travelHistory) state.applicant.travelHistory.history = oi.travelHistory;
                Object.assign(state.applicant.otherInfo, oi);

                generateFormSteps();
                generateStepNavigation();
                updateUI();
                setSaveStatus('Loaded ✓', 'green');
                setTimeout(() => setSaveStatus('', 'gray'), 2000);
            } catch(err) {
                setSaveStatus('Error: ' + err.message, 'red');
                console.error('loadFromDB error:', err);
            }
        }

        // ── Helpers ───────────────────────────────────────────────────────────
        function setSaveStatus(msg, color) {
            const el = document.getElementById('save-status');
            if (!el) return;
            const colors = { green:'text-green-600', red:'text-red-600', blue:'text-blue-600', gray:'text-gray-500' };
            el.className = 'text-sm ' + (colors[color] || 'text-gray-500');
            el.textContent = msg;
        }

        function toInputDate(raw) {
            if (!raw) return '';
            raw = raw.trim();
            if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) return raw;
            const m = raw.match(/^(\d{2})-(\d{2})-(\d{4})$/);
            if (m) return `${m[3]}-${m[2]}-${m[1]}`;
            return '';
        }

        // ── loadFromDB ────────────────────────────────────────────────────────
        async function loadFromDB() {
            setSaveStatus('Loading...', 'gray');
            try {
                const res  = await fetch(`${API_BASE}api/travelers/get_info.php?traveler_id=${TRAVELER_SYS_ID}`);
                const data = await res.json();
                if (!data.success) { setSaveStatus('Load failed', 'red'); return; }

                const nameEl = document.getElementById('traveler-name-display');
                if (nameEl && data.name) nameEl.textContent = data.name;

                // passport_info bio_info → Step 0
                const bio = (Array.isArray(data.passport_info) && data.passport_info.length)
                    ? (data.passport_info[0].bio_info || {}) : {};
                // (2026-12-29 fix) Gemini extraction sometimes emits given_name/first_name
                // instead of the canonical given_names key — fallback added so the field
                // doesn't silently stay blank when only the alias key is present.
                if (bio.given_names || bio.given_name || bio.first_name)
                                           state.applicant.passportInfo.pp_given_name       = bio.given_names || bio.given_name || bio.first_name;
                if (bio.surname || bio.family_name || bio.last_name)
                                           state.applicant.passportInfo.pp_family_name       = bio.surname || bio.family_name || bio.last_name;
                if (bio.passport_number)   state.applicant.passportInfo.pp_number            = bio.passport_number;
                if (bio.date_of_birth)     state.applicant.passportInfo.pp_dob              = toInputDate(bio.date_of_birth);
                if (bio.date_of_issue)     state.applicant.passportInfo.pp_issue_date        = toInputDate(bio.date_of_issue);
                if (bio.date_of_expiry)    state.applicant.passportInfo.pp_expiry_date       = toInputDate(bio.date_of_expiry);
                if (bio.place_of_birth)    state.applicant.passportInfo.pp_pob              = bio.place_of_birth;
                if (bio.issuing_authority) state.applicant.passportInfo.pp_issuing_authority = bio.issuing_authority;
                if (bio.sex) {
                    const s = bio.sex.toLowerCase();
                    state.applicant.passportInfo.pp_gender = s === 'm' ? 'male' : s === 'f' ? 'female' : s;
                }
                // (2026-12-26, Details<->Information sync project) load the
                // Emergency Contact fields added to this step's UI.
                if (bio.emergency_contact) {
                    state.applicant.passportInfo.pp_emergency_contact = { ...bio.emergency_contact };
                }

                // personal_info → Step 1
                const pi = data.personal_info || {};
                if (pi.gender)         state.applicant.passportInfo.pp_gender         = pi.gender;
                if (pi.place_of_birth) state.applicant.passportInfo.pp_pob            = pi.place_of_birth;
                if (pi.marital_status) state.applicant.passportInfo.pi_marital_status = pi.marital_status;
                if (pi.country_of_birth || bio.nationality) {
                    state.applicant.passportInfo.pi_cob = pi.country_of_birth || (bio.nationality === 'BANGLADESHI' ? 'Bangladesh' : bio.nationality || '');
                }
                if (pi.occupation_type) {
                    state.applicant.workInfoForUSA = state.applicant.workInfoForUSA || {};
                    state.applicant.workInfoForUSA.wi_primary_occupation_type = pi.occupation_type;
                }

                // Contact → Step 2
                const phoneData = data.phone || {};
                if (phoneData.primary_no) state.applicant.contactInfo.phones[0] = phoneData.primary_no;
                const emailData = data.email || {};
                if (emailData.primary)    state.applicant.contactInfo.emails[0] = emailData.primary;
                const addr = data.address || {};
                if (addr.present) {
                    state.applicant.contactInfo.addresses[0].line1 = addr.present;
                }
                if (addr.permanent && !addr.present) {
                    state.applicant.contactInfo.addresses[0].line1 = addr.permanent;
                }

                // nid_info → Step 3
                if (Array.isArray(data.nid_info) && data.nid_info.length) {
                    const nid = data.nid_info[0].bio_info || {};
                    state.applicant.nidInfo.has_nid = true;
                    // (2026-12-26, Details<->Information sync project)
                    // storage now uses "national_id" as the canonical key
                    // (matching the Details tab) — fall back to the old
                    // "nid_number" key for data saved before this fix.
                    if (nid.national_id) state.applicant.nidInfo.nid_number = nid.national_id;
                    else if (nid.nid_number) state.applicant.nidInfo.nid_number = nid.nid_number;
                    if (nid.nid_issuing_authority) state.applicant.nidInfo.nid_issuing_authority = nid.nid_issuing_authority;
                    if (nid.issue_date) state.applicant.nidInfo.nid_isue_date = toInputDate(nid.issue_date);
                    else if (nid.nid_isue_date) state.applicant.nidInfo.nid_isue_date = nid.nid_isue_date;
                    // (2026-12-26, Details<->Information sync project) load
                    // the NID extra fields added to this step's UI.
                    if (nid.pin) state.applicant.nidInfo.pin = nid.pin;
                    if (nid.name_bn) state.applicant.nidInfo.name_bn = nid.name_bn;
                    if (nid.name_en) state.applicant.nidInfo.name_en = nid.name_en;
                    if (nid.father_name) state.applicant.nidInfo.father_name = nid.father_name;
                    if (nid.mother_name) state.applicant.nidInfo.mother_name = nid.mother_name;
                    if (nid.date_of_birth) state.applicant.nidInfo.date_of_birth = toInputDate(nid.date_of_birth);
                    if (nid.blood_group) state.applicant.nidInfo.blood_group = nid.blood_group;
                    if (nid.address) state.applicant.nidInfo.address = nid.address;
                }

                // family_info → Step 4
                const fi = data.family_info || {};
                const familyMembers = Array.isArray(fi.familyMembers) ? fi.familyMembers : [];
                function splitName(full) {
                    if (!full) return { givenName: '', familyName: '' };
                    const parts = full.trim().split(/\s+/);
                    const familyName = parts.length > 1 ? parts.pop() : '';
                    return { givenName: parts.join(' '), familyName };
                }
                if (fi.father_name || bio.father_name) {
                    const n = splitName(fi.father_name || bio.father_name);
                    if (!familyMembers.find(m => m.relation === 'father'))
                        familyMembers.push({ relation:'father', givenName:n.givenName, familyName:n.familyName, dob:'', nationality:'Bangladeshi' });
                }
                if (fi.mother_name || bio.mother_name) {
                    const n = splitName(fi.mother_name || bio.mother_name);
                    if (!familyMembers.find(m => m.relation === 'mother'))
                        familyMembers.push({ relation:'mother', givenName:n.givenName, familyName:n.familyName, dob:'', nationality:'Bangladeshi' });
                }
                if (fi.spouse_name || bio.spouse_name) {
                    const n = splitName(fi.spouse_name || bio.spouse_name);
                    if (!familyMembers.find(m => m.relation === 'spouse'))
                        familyMembers.push({ relation:'spouse', givenName:n.givenName, familyName:n.familyName, dob:'', nationality:'Bangladeshi' });
                }
                if (familyMembers.length) state.applicant.familyInfo.familyMembers = familyMembers;
                if (fi.marital_status) state.applicant.familyInfo.relationshipStatus = fi.marital_status;

                // employment_info → Step 5
                const ei = data.employment_info || {};
                if (ei.employmentStatus) state.applicant.employmentInfo.employmentStatus = ei.employmentStatus;
                if (ei.jobTitle)         state.applicant.employmentInfo.jobTitle          = ei.jobTitle;
                if (ei.jobDetails)       state.applicant.employmentInfo.jobDetails        = ei.jobDetails;
                if (ei.monthlyIncome)    state.applicant.employmentInfo.monthlyIncome     = ei.monthlyIncome;
                if (ei.yearlyEarning)    state.applicant.employmentInfo.yearlyEarning     = ei.yearlyEarning;

                // educational_info → Step 8
                const edi = data.educational_info || {};
                if (Array.isArray(edi) && edi.length) {
                    state.applicant.educationalInfo.edi_have_attended_secondary_level = true;
                    state.applicant.educationalInfo.institutions = edi;
                } else if (edi.institutions) {
                    state.applicant.educationalInfo.institutions = edi.institutions;
                    state.applicant.educationalInfo.edi_have_attended_secondary_level = true;
                }

                // others_info → Step 7, 9
                const oi = data.others_info || {};
                if (oi.travelHistory) state.applicant.travelHistory.history = oi.travelHistory;
                Object.assign(state.applicant.otherInfo, oi);

                // documents_data fallback
                const docs = data.documents_data || {};
                if (docs.passport && docs.passport.doc_data && !state.applicant.passportInfo.pp_number) {
                    const db = docs.passport.doc_data;
                    if (db.given_names)    state.applicant.passportInfo.pp_given_name  = db.given_names;
                    if (db.surname)        state.applicant.passportInfo.pp_family_name = db.surname;
                    if (db.passport_number) state.applicant.passportInfo.pp_number     = db.passport_number;
                }

                generateFormSteps();
                generateStepNavigation();
                updateUI();
                setSaveStatus('Data loaded ✓', 'green');
                setTimeout(() => setSaveStatus('', 'gray'), 2000);
            } catch(err) {
                setSaveStatus('Load error: ' + err.message, 'red');
            }
        }

        // ── saveSectionToDB ───────────────────────────────────────────────────
        async function saveSectionToDB(stepIndex) {
            if (!TRAVELER_SYS_ID) return true;
            const { category, getData } = getStepCategory(stepIndex);
            if (!category) return true;
            const sectionData = getData();
            if (!sectionData) return true;
            setSaveStatus('Saving...', 'blue');
            try {
                const res = await fetch(API_BASE + 'api/travelers/update_info.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ traveler_id: TRAVELER_SYS_ID, category, data: sectionData }),
                });
                const result = await res.json();
                if (result.success) {
                    setSaveStatus('Saved ✓', 'green');
                    setTimeout(() => setSaveStatus('', 'gray'), 1500);
                    // (2026-12-26, Bug B fix) see the other saveSectionToDB copy above for
                    // the full explanation — this is the duplicate definition (pre-existing,
                    // out of scope to merge here), patched identically so both paths work.
                    if (category === 'personal_info' && sectionData && sectionData.full_name) {
                        const headerEl = document.getElementById('traveler-header-name');
                        if (headerEl) headerEl.textContent = sectionData.full_name;
                    }
                    // (2026-12-26, Details<->Information sync project) same
                    // patch as the other saveSectionToDB copy — see there for
                    // the full explanation.
                    if (result.details_tab_sync && typeof window.applyDetailsTabFieldSync === 'function') {
                        window.applyDetailsTabFieldSync(category, result.details_tab_sync);
                    }
                    return true;
                }
                setSaveStatus('Save failed', 'red');
                return false;
            } catch(err) {
                setSaveStatus('Error: ' + err.message, 'red');
                return false;
            }
        }

        async function saveAndExit() {
            await saveSectionToDB(state.currentStep);
            alert('Saved successfully.');
        }

        async function submitForm() {
            await saveSectionToDB(state.currentStep);
            alert('All information saved successfully!');
            if (TRAVELER_SYS_ID) {
                window.location.href = `show-travelers.php?traveler_id=${TRAVELER_SYS_ID}`;
            }
        }
    </script>