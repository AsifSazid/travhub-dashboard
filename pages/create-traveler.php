<?php
include_once('./authenticate.php');

$ip_port = @file_get_contents('../ippath.txt');
if (empty($ip_port)) {
    $ip_port = "http://103.104.219.3:898";
}
$storeTravelerApi = $ip_port . "api/travelers/store.php";
$extractApi = $ip_port . "api/travelers/extract-document.php";
$checkDuplicateApi = $ip_port . "api/travelers/check-duplicate.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Traveler - Smart Extraction</title>
    <link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                        }
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-gray-50 font-sans">
    <?php include '../elements/header.php'; ?>
    <?php include '../elements/aside.php'; ?>

    <main id="mainContent" class="pt-16 pl-64 transition-all duration-300">
        <div class="p-6">
            <div class="max-w-4xl mx-auto">
                
                <!-- Header -->
                <div class="mb-6">
                    <h1 class="text-2xl font-bold text-gray-800">Add New Traveler</h1>
                    <p class="text-gray-600 mt-1">Upload document for smart extraction or enter details manually</p>
                </div>

                <!-- Mode Selection Tabs -->
                <div class="bg-white rounded-lg shadow mb-6">
                    <div class="border-b border-gray-200">
                        <nav class="flex -mb-px">
                            <button onclick="switchMode('upload')" id="uploadTab" 
                                class="mode-tab active px-6 py-3 text-sm font-medium text-blue-600 border-b-2 border-blue-600">
                                <i class="fas fa-file-upload mr-2"></i>Upload & Extract
                            </button>
                            <button onclick="switchMode('manual')" id="manualTab"
                                class="mode-tab px-6 py-3 text-sm font-medium text-gray-500 border-b-2 border-transparent hover:text-gray-700 hover:border-gray-300">
                                <i class="fas fa-keyboard mr-2"></i>Manual Entry
                            </button>
                        </nav>
                    </div>

                    <!-- Upload & Extract Mode -->
                    <div id="uploadMode" class="p-6">
                        <!-- Document Type Selection -->
                        <div class="mb-6">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Document Type *</label>
                            <div class="flex gap-4">
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" name="uploadDocType" value="passport" checked 
                                        class="w-4 h-4 text-blue-600" onchange="onDocumentTypeChange()">
                                    <span class="ml-2"><i class="fas fa-passport mr-1"></i>Passport</span>
                                </label>
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" name="uploadDocType" value="nid"
                                        class="w-4 h-4 text-blue-600" onchange="onDocumentTypeChange()">
                                    <span class="ml-2"><i class="fas fa-id-card mr-1"></i>NID</span>
                                </label>
                            </div>
                        </div>

                        <!-- File Upload Area -->
                        <div class="mb-6">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Upload Document</label>
                            <div id="dropZone" 
                                class="border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-blue-500 transition-colors cursor-pointer bg-gray-50">
                                <input type="file" id="fileInput" accept=".jpg,.jpeg,.png,.pdf,.webp" class="hidden">
                                <div id="uploadPrompt">
                                    <i class="fas fa-cloud-upload-alt text-4xl text-gray-400 mb-3"></i>
                                    <p class="text-sm text-gray-600">Drag & drop file here or click to browse</p>
                                    <p class="text-xs text-gray-400 mt-1">Supports JPG, PNG, PDF, WebP</p>
                                </div>
                                <div id="uploadPreview" class="hidden">
                                    <img id="previewImage" class="max-h-48 mx-auto rounded-lg shadow mb-3" alt="Preview">
                                    <p id="fileName" class="text-sm text-gray-700 font-medium"></p>
                                    <button type="button" onclick="removeFile()" class="mt-2 text-xs text-red-600 hover:text-red-800">
                                        <i class="fas fa-times mr-1"></i>Remove
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Extract Button -->
                        <button type="button" onclick="extractDocument()" id="extractBtn"
                            class="w-full bg-blue-600 text-white px-6 py-3 rounded-lg font-medium hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">
                            <i class="fas fa-magic mr-2"></i>Extract Information
                        </button>

                        <!-- Extraction Status -->
                        <div id="extractionStatus" class="hidden mt-4">
                            <div id="extractingLoader" class="hidden flex items-center gap-2 text-blue-600">
                                <div class="animate-spin rounded-full h-5 w-5 border-b-2 border-blue-600"></div>
                                <span>Extracting information from document...</span>
                            </div>
                            <div id="extractionSuccess" class="hidden bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                                <i class="fas fa-check-circle mr-2"></i><span id="extractionSuccessText"></span>
                            </div>
                            <!-- Extra fields after extraction -->
                            <div id="extraFieldsAfterExtract" class="hidden mt-4 space-y-4">
                                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">Additional Info <span class="text-gray-400 font-normal normal-case">(optional)</span></p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                                        <input type="text" id="phoneExtract"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                            placeholder="+880 1XXX-XXXXXX">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                        <input type="email" id="emailExtract"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                            placeholder="email@example.com">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Present Address</label>
                                        <textarea id="presentAddressExtract" rows="2"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 resize-none"
                                            placeholder="House, Road, Area, City"></textarea>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Father's Name</label>
                                        <input type="text" id="fatherNameExtract"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                            placeholder="Father's full name">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Mother's Name</label>
                                        <input type="text" id="motherNameExtract"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                            placeholder="Mother's full name">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Emergency Contact</label>
                                        <input type="text" id="emergencyContactExtract"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                            placeholder="Name & Phone">
                                    </div>
                                    <!-- (2026-12-24, Issue #31 fix) Upload mode আগে gender, blood
                                    group, permanent address, spouse নিতেই পারতো না — backend
                                    (personal_info/family_info) সাপোর্ট করলেও এই ৪টা field শুধু
                                    Manual Entry mode-এ ছিল। এখন Upload mode-এও আছে। -->
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Permanent Address</label>
                                        <textarea id="permanentAddressExtract" rows="2"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 resize-none"
                                            placeholder="House, Road, Area, City"></textarea>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Spouse Name <span class="text-gray-400 text-xs">(if married)</span></label>
                                        <input type="text" id="spouseNameExtract"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                            placeholder="Spouse's full name">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Gender</label>
                                        <select id="genderExtract" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                                            <option value="">Select</option>
                                            <option value="male">Male</option>
                                            <option value="female">Female</option>
                                            <option value="other">Other</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Blood Group</label>
                                        <select id="bloodGroupExtract" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                                            <option value="">Select</option>
                                            <option>A+</option><option>A-</option>
                                            <option>B+</option><option>B-</option>
                                            <option>AB+</option><option>AB-</option>
                                            <option>O+</option><option>O-</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div id="extractionError" class="hidden bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                                <i class="fas fa-exclamation-circle mr-2"></i><span id="extractionErrorText"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Manual Entry Mode -->
                    <div id="manualMode" class="hidden p-6">
                        <div class="mb-6">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Document Type</label>
                            <div class="flex gap-4">
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" name="manualDocType" value="passport" checked
                                        class="w-4 h-4 text-blue-600" onchange="onDocumentTypeChange()">
                                    <span class="ml-2"><i class="fas fa-passport mr-1"></i>Passport</span>
                                </label>
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" name="manualDocType" value="nid"
                                        class="w-4 h-4 text-blue-600" onchange="onDocumentTypeChange()">
                                    <span class="ml-2"><i class="fas fa-id-card mr-1"></i>NID</span>
                                </label>
                            </div>
                        </div>

                        <!-- Section: Identity -->
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Identity</p>
                        <!-- (2026-12-29 fix) আগে শুধু একটাই "Full Name" input ছিল — ফলে
                             manual-entry traveler-দের given_name/surname কখনো আলাদাভাবে
                             সেভ হতো না, পরে passport upload-এ surname এলেও given name
                             মার্জ করার মতো কোনো existing field-ই থাকতো না। এখন Given Name
                             + Surname আলাদা input, আর Full Name থেকেই (readonly) এই দুটো
                             জোড়া দিয়ে live-এ auto-compute হয় (syncFullNameFromParts) —
                             ফর্ম submit-এ আগের মতোই শুধু fullName.value (full_name) যায়,
                             তাই বাকি সব existing submit/duplicate-check/reset লজিক
                             অপরিবর্তিত থাকে। -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label for="givenName" class="block text-sm font-medium text-gray-700 mb-1">
                                    Given Name <span class="text-red-500">*</span>
                                </label>
                                <input type="text" id="givenName" name="given_name"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="e.g., Asif Mostofa" oninput="syncFullNameFromParts()">
                            </div>
                            <div>
                                <label for="surname" class="block text-sm font-medium text-gray-700 mb-1">
                                    Surname <span class="text-red-500">*</span>
                                </label>
                                <input type="text" id="surname" name="surname"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="e.g., Sazid" oninput="syncFullNameFromParts()">
                            </div>
                            <div class="md:col-span-2">
                                <label for="fullName" class="block text-sm font-medium text-gray-700 mb-1">
                                    Full Name <span class="text-red-500">*</span>
                                    <span class="text-xs text-gray-400 font-normal">(Given Name + Surname থেকে auto-তৈরি)</span>
                                </label>
                                <input type="text" id="fullName" name="full_name"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 focus:ring-2 focus:ring-blue-500"
                                    placeholder="Given Name ও Surname লিখলে এখানে auto আসবে" readonly required>
                            </div>
                            <div>
                                <label for="dateOfBirth" class="block text-sm font-medium text-gray-700 mb-1">
                                    Date of Birth
                                </label>
                                <input type="text" id="dateOfBirth" name="date_of_birth"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="DD MMM YYYY (e.g., 31 DEC 1983)">
                            </div>
                            <div>
                                <label id="documentNumberLabel" class="block text-sm font-medium text-gray-700 mb-1">
                                    Passport Number
                                </label>
                                <input type="text" id="documentNumber" name="document_number"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="Enter document number">
                            </div>
                            <div id="previousPassportNoWrap">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Previous Passport No. <span class="text-xs text-gray-400">(optional — renewal হলে)</span>
                                </label>
                                <input type="text" id="previousPassportNo" name="previous_passport_no"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="আগের পাসপোর্ট নম্বর যদি জানা থাকে">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Gender</label>
                                <select id="gender" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                                    <option value="">Select</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Blood Group</label>
                                <select id="bloodGroup" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                                    <option value="">Select</option>
                                    <option>A+</option><option>A-</option>
                                    <option>B+</option><option>B-</option>
                                    <option>AB+</option><option>AB-</option>
                                    <option>O+</option><option>O-</option>
                                </select>
                            </div>
                        </div>

                        <!-- Section: Contact -->
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2 mt-4">Contact</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                                <input type="text" id="phone"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="+880 1XXX-XXXXXX">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                <input type="email" id="email"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="email@example.com">
                            </div>
                        </div>

                        <!-- Section: Address -->
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2 mt-4">Address</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Present Address</label>
                                <textarea id="presentAddress" rows="2"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 resize-none"
                                    placeholder="House, Road, Area, City"></textarea>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Permanent Address</label>
                                <textarea id="permanentAddress" rows="2"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 resize-none"
                                    placeholder="House, Road, Area, City"></textarea>
                            </div>
                        </div>

                        <!-- Section: Family -->
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2 mt-4">Family</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Father's Name</label>
                                <input type="text" id="fatherName"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="Father's full name">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Mother's Name</label>
                                <input type="text" id="motherName"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="Mother's full name">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Spouse Name <span class="text-gray-400 text-xs">(if married)</span></label>
                                <input type="text" id="spouseName"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="Spouse's full name">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Emergency Contact</label>
                                <input type="text" id="emergencyContact"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                                    placeholder="Name & Phone">
                            </div>
                        </div>

                        <!-- Check Duplicate Button -->
                        <button type="button" onclick="checkDuplicate()" id="checkDuplicateBtn"
                            class="mt-2 px-4 py-2 border border-yellow-300 bg-yellow-50 text-yellow-700 rounded-md hover:bg-yellow-100">
                            <i class="fas fa-search mr-2"></i>Check for Duplicates
                        </button>
                    </div>
                </div>

                <!-- Duplicate Results Section -->
                <div id="duplicateResults" class="hidden bg-white rounded-lg shadow mb-6 p-6">
                    <h3 id="duplicateResultsHeading" class="text-lg font-semibold text-gray-800 mb-1">
                        <i id="duplicateResultsIcon" class="fas fa-exclamation-triangle text-yellow-600 mr-2"></i><span id="duplicateResultsHeadingText">Potential Duplicates Found</span>
                    </h3>
                    <p id="duplicateResultsSubtext" class="text-sm text-gray-500 mb-4"></p>
                    <div id="duplicateList" class="space-y-3 mb-4"></div>
                    
                    <div class="border-t pt-4">
                        <p id="duplicateActionPrompt" class="text-sm text-gray-600 mb-3">What would you like to do?</p>
                        <div class="flex gap-3 flex-wrap">
                            <button onclick="proceedWithCreation()" 
                                class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 flex items-center gap-2">
                                <i class="fas fa-check"></i>Yes, Create Anyway
                            </button>
                            <button onclick="modifyDetails()" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center gap-2">
                                <i class="fas fa-edit"></i>Modify Details
                            </button>
                            <button onclick="cancelDuplicates()" 
                                class="px-4 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 flex items-center gap-2">
                                <i class="fas fa-times"></i>No, Cancel
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Create Button -->
                <div class="flex justify-end space-x-3">
                    <button onclick="resetForm()" class="px-6 py-2 border border-gray-300 rounded-md text-gray-700 bg-white hover:bg-gray-50">
                        Reset
                    </button>
                    <button onclick="createTraveler()" id="createBtn"
                        class="px-6 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 disabled:opacity-50">
                        <i class="fas fa-user-plus mr-2"></i>Create Traveler
                    </button>
                </div>

                <!-- Messages -->
                <!-- (2026-12-24, Issue #35 fix) আগে warning-এর নিজস্ব div ছিল না
                — errorMessage div-ই class পরিবর্তন করে ধার করা হতো, ফলে
                একইসাথে error আর warning আসলে একটা আরেকটাকে overwrite করে ফেলতো।
                এখন warningMessage একটা আলাদা, dedicated div। -->
                <div id="messageContainer" class="hidden mt-4 space-y-2">
                    <div id="successMessage" class="hidden bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative">
                        <span id="successText"></span>
                    </div>
                    <div id="warningMessage" class="hidden bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-3 rounded relative">
                        <span id="warningText"></span>
                        <button type="button" onclick="dismissMessage('warning')" class="absolute top-2 right-2 text-lg leading-none opacity-70 hover:opacity-100" aria-label="Close">&times;</button>
                    </div>
                    <div id="errorMessage" class="hidden bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative">
                        <span id="errorText"></span>
                        <button type="button" onclick="dismissMessage('error')" class="absolute top-2 right-2 text-lg leading-none opacity-70 hover:opacity-100" aria-label="Close">&times;</button>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <div class="pt-16 pl-64 lg:mt-16 m-4 transition-all duration-300">
        <div class="p-6 bg-yellow-50">
            <p><i class="fas fa-info-circle mr-2 text-yellow-600"></i><strong>Running WorkFlow:</strong> Upload a Passport/Nid or Form Fillup->Extract Data->Find in DB->Create Traveler->Open Traveler->Info Update->Files Upload->Rename Files by Human->File Organizations by Human</p>
            <p><i class="fas fa-info-circle mr-2 text-yellow-600"></i><strong>Upcoming WorkFlow:</strong> Upload a Passport/Nid or Form Fillup->Extract Data->Find in DB->Create Traveler->Open Traveler->Info Update->Files Upload->Suggested File Name and Rename Files by System->File Organizations by System</p>
        </div>
    </div>

    <script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>
    <script>
        const EXTRACT_API = "<?php echo $extractApi; ?>";
        const STORE_API = "<?php echo $storeTravelerApi; ?>";
        const CHECK_DUPLICATE_API = "<?php echo $checkDuplicateApi; ?>";
    
        let currentMode = 'upload';
        let extractedData = null;
        let fullExtractedData = null;
        let uploadedFile = null;
        let uploadedFilePath = null;
        let isExtractionDone = false;
        let duplicateFound = false;
        let duplicateData = null;
        let forceCreate = false;
        // (2026-12-22, Issue #4 fix) true while an auto-triggered or manual
        // duplicate-check request is in flight. createTraveler() must never
        // run while this is true — otherwise the 500ms setTimeout()+network
        // gap before checkDuplicate() resolves is a race: duplicateFound is
        // still false (its initial value) and a real duplicate can slip
        // through uncaught. The Create button is kept disabled for the same
        // window as a UX guard, but this flag is the actual guard.
        let isDuplicateCheckRunning = false;

        // (2026-12-29 fix) Given Name + Surname -> Full Name (readonly, auto-computed).
        // Mirrors server/info_merge.php's joinGivenFamily() convention (given + " " + family,
        // trimmed) so the two sides agree on the same join rule.
        function syncFullNameFromParts() {
            const given   = (document.getElementById('givenName')?.value || '').trim();
            const surname = (document.getElementById('surname')?.value || '').trim();
            const fullNameEl = document.getElementById('fullName');
            if (fullNameEl) fullNameEl.value = (given + ' ' + surname).trim();
        }

        // Update labels based on document type
        function onDocumentTypeChange() {
            const docType = getSelectedDocumentType();
            const label = document.getElementById('documentNumberLabel');
            const input = document.getElementById('documentNumber');
            const prevWrap = document.getElementById('previousPassportNoWrap');
            
            if (docType === 'passport') {
                label.textContent = 'Passport Number';
                input.placeholder = 'Enter passport number';
                if (prevWrap) prevWrap.classList.remove('hidden');
            } else {
                label.textContent = 'NID Number';
                input.placeholder = 'Enter NID number';
                // NID-তে "previous passport" প্রাসঙ্গিক না
                if (prevWrap) prevWrap.classList.add('hidden');
            }
        }
    
        function getSelectedDocumentType() {
            if (currentMode === 'upload') {
                return document.querySelector('input[name="uploadDocType"]:checked').value;
            } else {
                return document.querySelector('input[name="manualDocType"]:checked').value;
            }
        }
    
        // Mode switching
        function switchMode(mode) {
            currentMode = mode;
            document.getElementById('uploadMode').classList.toggle('hidden', mode !== 'upload');
            document.getElementById('manualMode').classList.toggle('hidden', mode !== 'manual');
            
            const uploadTab = document.getElementById('uploadTab');
            const manualTab = document.getElementById('manualTab');
            
            if (mode === 'upload') {
                uploadTab.classList.add('text-blue-600', 'border-blue-600', 'active');
                uploadTab.classList.remove('text-gray-500', 'border-transparent');
                manualTab.classList.add('text-gray-500', 'border-transparent');
                manualTab.classList.remove('text-blue-600', 'border-blue-600', 'active');
            } else {
                manualTab.classList.add('text-blue-600', 'border-blue-600', 'active');
                manualTab.classList.remove('text-gray-500', 'border-transparent');
                uploadTab.classList.add('text-gray-500', 'border-transparent');
                uploadTab.classList.remove('text-blue-600', 'border-blue-600', 'active');
            }
            
            onDocumentTypeChange();
        }
    
        // File handling
        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('fileInput');
    
        dropZone.addEventListener('click', () => fileInput.click());
        dropZone.addEventListener('dragover', (e) => { e.preventDefault(); dropZone.classList.add('border-blue-500', 'bg-blue-50'); });
        dropZone.addEventListener('dragleave', () => { dropZone.classList.remove('border-blue-500', 'bg-blue-50'); });
        dropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropZone.classList.remove('border-blue-500', 'bg-blue-50');
            if (e.dataTransfer.files.length > 0) handleFile(e.dataTransfer.files[0]);
        });
        fileInput.addEventListener('change', (e) => { if (e.target.files.length > 0) handleFile(e.target.files[0]); });
    
        function handleFile(file) {
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'application/pdf'];
            if (!allowedTypes.includes(file.type)) {
                showMessage('Unsupported file type. Please upload JPG, PNG, PDF, or WebP.', 'error');
                return;
            }
    
            uploadedFile = file;
            isExtractionDone = false;
            extractedData = null;
            fullExtractedData = null;
    
            document.getElementById('uploadPrompt').classList.add('hidden');
            document.getElementById('uploadPreview').classList.remove('hidden');
            document.getElementById('fileName').textContent = file.name;
    
            if (file.type !== 'application/pdf') {
                const reader = new FileReader();
                reader.onload = (e) => { document.getElementById('previewImage').src = e.target.result; };
                reader.readAsDataURL(file);
            }
    
            hideExtractionMessages();
            document.getElementById('extractionStatus').classList.add('hidden');
        }
    
        function removeFile() {
            uploadedFile = null;
            uploadedFilePath = null;
            extractedData = null;
            fullExtractedData = null;
            isExtractionDone = false;
            fileInput.value = '';
            document.getElementById('uploadPrompt').classList.remove('hidden');
            document.getElementById('uploadPreview').classList.add('hidden');
            document.getElementById('extractionStatus').classList.add('hidden');
            hideExtractionMessages();
        }
    
        function hideExtractionMessages() {
            document.getElementById('extractingLoader').classList.add('hidden');
            document.getElementById('extractionSuccess').classList.add('hidden');
            document.getElementById('extractionError').classList.add('hidden');
        }
    
        // Extract document
        async function extractDocument() {
            if (!uploadedFile) { showMessage('Please upload a document first.', 'error'); return; }
    
            const btn = document.getElementById('extractBtn');
            btn.disabled = true;
            btn.innerHTML = '<div class="animate-spin rounded-full h-5 w-5 border-b-2 border-white inline-block mr-2"></div>Extracting...';
    
            document.getElementById('extractionStatus').classList.remove('hidden');
            hideExtractionMessages();
            document.getElementById('extractingLoader').classList.remove('hidden');
    
            const formData = new FormData();
            formData.append('file', uploadedFile);
            formData.append('document_type', getSelectedDocumentType());
    
            try {
                const response = await fetch(EXTRACT_API, { method: 'POST', body: formData });
                const result = await response.json();
    
                document.getElementById('extractingLoader').classList.add('hidden');
    
                if (result.success) {
                    extractedData = result.data;
                    fullExtractedData = result.full_extracted_data;
                    uploadedFilePath = result.file_path;
                    isExtractionDone = true;
    
                    // Populate form fields
                    document.getElementById('fullName').value = result.data.full_name || '';
                    document.getElementById('dateOfBirth').value = result.data.date_of_birth || '';
                    document.getElementById('documentNumber').value = result.data.document_number || '';
    
                    document.getElementById('extractionSuccess').classList.remove('hidden');
                    document.getElementById('extractionSuccessText').textContent = 
                        `Extracted: ${result.data.full_name || 'N/A'} | ${result.data.document_number || 'N/A'} | DOB: ${result.data.date_of_birth || 'N/A'}`;
                    
                    showMessage('Document extracted successfully! Review details below.', 'success');

                    // (2026-12-22, Issue #4 fix) Lock the Create button the
                    // instant extraction finishes, not just when
                    // checkDuplicate() itself starts — this closes the race
                    // window during the 500ms delay below too. isDuplicateCheckRunning
                    // is the real guard (checked inside createTraveler()); the
                    // disabled button is a UX reinforcement of the same guard.
                    isDuplicateCheckRunning = true;
                    const createBtnEl = document.getElementById('createBtn');
                    if (createBtnEl) {
                        createBtnEl.disabled = true;
                        createBtnEl.dataset.pendingDupCheck = '1';
                    }

                    // Auto-check duplicates after extraction
                    setTimeout(() => checkDuplicate(), 500);
                } else {
                    document.getElementById('extractionError').classList.remove('hidden');
                    document.getElementById('extractionErrorText').textContent = result.message;
                    showMessage(result.message || 'Extraction failed', 'error');
                }
            } catch (error) {
                document.getElementById('extractingLoader').classList.add('hidden');
                document.getElementById('extractionError').classList.remove('hidden');
                document.getElementById('extractionErrorText').textContent = 'Network error: ' + error.message;
                showMessage('Network error: ' + error.message, 'error');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-magic mr-2"></i>Extract Information';
            }
        }
    
        // Check for duplicates
        async function checkDuplicate() {
            const fullName = document.getElementById('fullName').value.trim();
            const documentNumber = document.getElementById('documentNumber').value.trim();
            const dateOfBirth = document.getElementById('dateOfBirth').value.trim();
            const documentType = getSelectedDocumentType();
            const previousPassportNo = document.getElementById('previousPassportNo')?.value.trim() || '';
    
            if (!fullName && !documentNumber && !dateOfBirth) {
                showMessage('Please enter at least one field to check for duplicates.', 'warning');
                // (Issue #4) nothing to check, so release any lock the
                // extraction-finished handler may have placed on the Create button.
                isDuplicateCheckRunning = false;
                releaseCreateButtonDupCheckLock();
                return;
            }

            // (2026-12-22, Issue #4 fix) mark a check as in-flight and lock
            // the Create button for the duration — this covers both the
            // auto-triggered check after extraction and a manual
            // "Check for Duplicates" click.
            isDuplicateCheckRunning = true;
            const createBtnDup = document.getElementById('createBtn');
            if (createBtnDup) {
                createBtnDup.disabled = true;
                createBtnDup.dataset.pendingDupCheck = '1';
            }

            const btn = document.getElementById('checkDuplicateBtn');
            btn.disabled = true;
            btn.innerHTML = '<div class="animate-spin rounded-full h-4 w-4 border-b-2 border-yellow-600 inline-block mr-2"></div>Checking...';

            try {
                const response = await fetch(CHECK_DUPLICATE_API, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        full_name: fullName,
                        document_number: documentNumber,
                        document_type: documentType,
                        date_of_birth: dateOfBirth,
                        previous_passport_no: previousPassportNo
                    })
                });
    
                const result = await response.json();
    
                if (result.has_duplicates) {
                    duplicateFound = true;
                    duplicateData = result.duplicates;
                    showDuplicateResults(result.duplicates);
                    
                    const renewalMatches = result.duplicates.filter(d => d.match_type === 'confirmed_renewal');
                    const exactMatches = result.duplicates.filter(d => d.match_type === 'exact');
                    const partialMatches = result.duplicates.filter(d => d.match_type === 'partial');
                    
                    if (renewalMatches.length > 0) {
                        showMessage(`✅ Previous Passport No. মিলেছে — এটা একটা confirmed renewal, নতুন traveler বানানোর দরকার নেই।`, 'success');
                    } else if (exactMatches.length > 0) {
                        showMessage(`⚠️ Found ${exactMatches.length} exact match(es)! This traveler already exists.`, 'warning');
                    } else if (partialMatches.length > 0) {
                        showMessage(`🔍 Found ${partialMatches.length} partial match(es). Please verify if this is the same person.`, 'info');
                    }
                } else {
                    duplicateFound = false;
                    document.getElementById('duplicateResults').classList.add('hidden');
                    showMessage('✅ No duplicates found. Ready to create traveler!', 'success');
                }
            } catch (error) {
                showMessage('Error checking duplicates: ' + error.message, 'error');
                // (Issue #4) on a network/error failure we don't know either
                // way, so don't leave the user stuck — but duplicateFound
                // keeps its previous value (safer default: if it was already
                // true, stay blocked; createTraveler() will still show the
                // normal "review duplicates" message rather than silently creating).
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-search mr-2"></i>Check for Duplicates';

                // (2026-12-22, Issue #4 fix) the check is no longer in-flight.
                isDuplicateCheckRunning = false;
                // Only actually unlock the Create button if no duplicate is
                // pending review — if one is, createTraveler()'s existing
                // duplicateFound guard keeps it blocked until the user picks
                // Proceed/Cancel/Modify, same as before this fix.
                if (!duplicateFound) {
                    releaseCreateButtonDupCheckLock();
                }
            }
        }

        // (2026-12-22, Issue #4 fix) re-enables the Create button only if we
        // were the one who locked it for a duplicate-check (dataset marker),
        // so we never accidentally re-enable a button disabled for some
        // other reason (e.g. mid-submit).
        function releaseCreateButtonDupCheckLock() {
            const createBtnEl = document.getElementById('createBtn');
            if (createBtnEl && createBtnEl.dataset.pendingDupCheck === '1') {
                createBtnEl.disabled = false;
                delete createBtnEl.dataset.pendingDupCheck;
            }
        }

        // Show duplicate results
        function showDuplicateResults(duplicates) {
            const container = document.getElementById('duplicateResults');
            const list = document.getElementById('duplicateList');

            // Heading, subtext, action-prompt — match type অনুযায়ী পরিষ্কার ভাষায়
            // বলে দেওয়া হচ্ছে ইউজারকে কী করতে হবে, শুধু "duplicate found" বলে
            // ছেড়ে দেওয়া হচ্ছে না
            const confirmedRenewal = duplicates.find(d => d.match_type === 'confirmed_renewal');
            const hasExact = duplicates.some(d => d.match_type === 'exact');
            const hasPartial = duplicates.some(d => d.match_type === 'partial');

            const icon = document.getElementById('duplicateResultsIcon');
            const headingText = document.getElementById('duplicateResultsHeadingText');
            const subtext = document.getElementById('duplicateResultsSubtext');
            const actionPrompt = document.getElementById('duplicateActionPrompt');

            if (confirmedRenewal) {
                // এটা অনুমান না — document-এ ছাপা Previous Passport No. সরাসরি
                // এই traveler-এর current passport-এর সাথে মিলেছে, তাই স্পষ্ট করে
                // সেই নাম্বারটাই দেখিয়ে দেওয়া হচ্ছে
                icon.className = 'fas fa-check-circle text-green-600 mr-2';
                headingText.textContent = '✅ একই ব্যক্তি — Previous Passport No. মিলে গেছে';
                subtext.textContent = `আপনার দেওয়া Previous Passport No. (${confirmedRenewal.document_number || ''}) সরাসরি এই traveler-এর বর্তমান passport number-এর সাথে হুবহু মিলেছে — এটা অনুমান না, নিশ্চিত প্রমাণ যে এটা একই ব্যক্তির passport renewal। নিচের কার্ডে "এই মানুষটাই" বাটন চাপুন — নতুন প্রোফাইল বানাবেন না।`;
                actionPrompt.textContent = 'অন্য কেউ হলে (খুবই অসম্ভাব্য) নিচে থেকে option বেছে নিন:';
            } else if (hasExact) {
                icon.className = 'fas fa-exclamation-triangle text-red-600 mr-2';
                headingText.textContent = 'এই Traveler ইতিমধ্যে সিস্টেমে আছে';
                subtext.textContent = 'নাম ও document number হুবহু মিলে গেছে — একই ব্যক্তির জন্য দ্বিতীয় প্রোফাইল বানানোর দরকার নেই।';
                actionPrompt.textContent = 'নিচে থেকে একটা option বেছে নিন:';
            } else if (hasPartial) {
                icon.className = 'fas fa-passport text-yellow-600 mr-2';
                headingText.textContent = 'এটা কি Passport Renewal?';
                subtext.textContent = 'নাম ও জন্মতারিখ আগের একজন traveler-এর সাথে মিলেছে কিন্তু passport number আলাদা — এটা শুধু সম্ভাবনা, নিশ্চিত না (Previous Passport No. দেওয়া হয়নি বা মেলেনি)। সাধারণত এর মানে passport renewal, নতুন মানুষ না। যদি তাই মনে হয়, নিচের কার্ডে "এই মানুষটাই" বাটন চাপুন। সত্যিই আলাদা মানুষ হলে "Yes, Create Anyway" চাপুন।';
                actionPrompt.textContent = 'একই মানুষ না হলে নিচে থেকে option বেছে নিন:';
            } else {
                icon.className = 'fas fa-exclamation-triangle text-yellow-600 mr-2';
                headingText.textContent = 'Potential Duplicates Found';
                subtext.textContent = '';
                actionPrompt.textContent = 'What would you like to do?';
            }
            
            list.innerHTML = duplicates.map(dup => `
                <div class="border ${
                    dup.match_type === 'confirmed_renewal' ? 'border-green-300 bg-green-50' :
                    dup.match_type === 'exact' ? 'border-red-300 bg-red-50' : 'border-yellow-300 bg-yellow-50'
                } rounded-lg p-4">
                    <div class="flex justify-between items-start">
                        <div class="flex-1">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="text-xs font-bold uppercase px-2 py-1 rounded-full ${
                                    dup.match_type === 'confirmed_renewal' ? 'bg-green-200 text-green-800' :
                                    dup.match_type === 'exact' 
                                        ? 'bg-red-200 text-red-800' 
                                        : 'bg-yellow-200 text-yellow-800'
                                }">
                                    ${dup.match_type === 'confirmed_renewal' ? '✅ Confirmed Renewal' :
                                      dup.match_type === 'exact' ? '⚠️ Exact Match' : '🔍 Partial Match'}
                                </span>
                                <span class="text-xs text-gray-500">${dup.match_reason || ''}</span>
                            </div>
                            
                            <div class="grid grid-cols-2 gap-2 text-sm">
                                <div>
                                    <span class="text-gray-500">Name:</span>
                                    <span class="font-semibold text-gray-800">${dup.name || 'N/A'}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500">${dup.column === 'passport_no' ? 'Passport' : 'NID'}:</span>
                                    <span class="font-semibold text-gray-800">${dup.document_number || 'N/A'}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500">DOB:</span>
                                    <span class="font-semibold text-gray-800">${dup.date_of_birth || 'N/A'}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500">Status:</span>
                                    <span class="font-semibold ${
                                        dup.status === 'active' ? 'text-green-600' : 'text-gray-600'
                                    }">${dup.status || 'N/A'}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500">Created By:</span>
                                    <span class="text-gray-700">${dup.created_by || 'system'}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500">Created At:</span>
                                    <span class="text-gray-700">${dup.created_at || 'N/A'}</span>
                                </div>
                            </div>
                            
                            <div class="mt-2 text-xs text-gray-400">
                                Sys ID: ${dup.sys_id}
                            </div>

                            ${(dup.match_type === 'partial' || dup.match_type === 'confirmed_renewal') ? `
                            <div class="mt-3 pt-3 border-t ${dup.match_type === 'confirmed_renewal' ? 'border-green-200' : 'border-yellow-200'}">
                                <button type="button" onclick="goToRenewalUpload('${dup.sys_id}')"
                                    class="text-xs ${dup.match_type === 'confirmed_renewal' ? 'bg-green-600 hover:bg-green-700' : 'bg-blue-600 hover:bg-blue-700'} text-white px-3 py-1.5 rounded-lg font-medium">
                                    <i class="fas fa-id-card mr-1"></i> এই মানুষটাই — নতুন Passport Upload করো
                                </button>
                                <span class="text-xs text-gray-400 ml-2">নতুন traveler না বানিয়ে এই প্রোফাইলেই renewed passport যোগ হবে</span>
                            </div>
                            ` : ''}
                        </div>
                    </div>
                </div>
            `).join('');
            
            container.classList.remove('hidden');
        }

        // Partial-match কে renewal ধরে নিয়ে সরাসরি সেই existing traveler এর
        // Smart Upload এ পাঠিয়ে দেওয়া — Smart Upload এ already কাজ করা
        // renewal-demote logic (analyzePassport / demoteOldPassport) নিজে থেকেই
        // পুরনো passport কে 'previous' আর নতুনটাকে 'current' করে দেবে
        function goToRenewalUpload(travelerSysId) {
            window.location.href = `smart-upload.php?traveler=${encodeURIComponent(travelerSysId)}`;
        }
    
        // Proceed with creation despite duplicates
        function proceedWithCreation() {
            forceCreate = true;
            document.getElementById('duplicateResults').classList.add('hidden');
            showMessage('Creating traveler with force override...', 'info');
            createTraveler();
        }
    
        // Cancel due to duplicates
        function cancelDuplicates() {
            document.getElementById('duplicateResults').classList.add('hidden');
            duplicateFound = false;
            // (Issue #4) duplicate situation resolved (cancelled) — release the Create button.
            releaseCreateButtonDupCheckLock();
            showMessage('Creation cancelled. You can modify details and try again.', 'info');
        }

        // Modify details (keep form data, just hide duplicate results)
        function modifyDetails() {
            document.getElementById('duplicateResults').classList.add('hidden');
            duplicateFound = false;
            // (Issue #4) user chose to edit and retry — release the Create button.
            // A fresh checkDuplicate() call (manual or next auto-check) will re-lock it if needed.
            releaseCreateButtonDupCheckLock();
            showMessage('You can now modify the details. The duplicate results have been hidden.', 'info');

            // Scroll back to the form
            document.getElementById('fullName').focus();
            document.getElementById('fullName').scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        // Create traveler
        async function createTraveler() {
            // (2026-12-22, Issue #4 fix) the real guard: never submit while a
            // duplicate-check is in flight, whether that's the 500ms
            // auto-triggered check after extraction or a manual
            // "Check for Duplicates" click. The disabled Create button
            // prevents a normal click from reaching here at all, but this
            // guard also covers any programmatic call path.
            if (isDuplicateCheckRunning) {
                showMessage('Duplicate check চলছে, একটু অপেক্ষা করুন...', 'warning');
                return;
            }

            if (duplicateFound && !forceCreate) {
                showMessage('Please review duplicates first. Choose an action below.', 'warning');
                return;
            }

            // (2026-12-24, Issue #33 fix) আগে শুধু full_name থাকলেই Create চলে
            // যেত — Upload mode-এ file upload করা থাকলেও extraction শেষ না
            // হওয়া বা fail হওয়া অবস্থায়ও (full_name manually বসিয়ে দিলে) submit
            // করা যেত। এখন Upload mode-এ: একটা file upload করা থাকলে, সেটার
            // extraction সফলভাবে শেষ না হওয়া পর্যন্ত Create ব্লক থাকবে।
            if (currentMode === 'upload' && uploadedFile && !isExtractionDone) {
                showMessage('আগে "Extract Information" বাটনে ক্লিক করে document extract করুন, তারপর Create করুন।', 'warning');
                return;
            }

            const fullName = document.getElementById('fullName').value.trim();
            const dateOfBirth = document.getElementById('dateOfBirth').value.trim();
            const documentNumber = document.getElementById('documentNumber').value.trim();
            const documentType = getSelectedDocumentType();
    
            if (!fullName) {
                // (2026-12-29 fix) Manual mode-এ fullName এখন readonly/auto-computed
                // (Given Name + Surname থেকে), তাই user-কে সরাসরি সেই দুটো ফিল্ড পূরণ
                // করতে বলা হচ্ছে — Upload mode-এ fullName extraction থেকে আসে।
                showMessage(
                    currentMode === 'upload'
                        ? 'Full name is required.'
                        : 'Given Name ও Surname দুটোই পূরণ করুন।',
                    'error'
                );
                return;
            }
    
            const btn = document.getElementById('createBtn');
            btn.disabled = true;
            btn.innerHTML = '<div class="animate-spin rounded-full h-5 w-5 border-b-2 border-white inline-block mr-2"></div>Creating...';
    
            // Extra fields — mode অনুযায়ী নাও
            // (2026-12-24, Issue #34 note) Upload mode আর Manual Entry mode
            // দুটোই DOM-এ একসাথে থাকে (শুধু CSS দিয়ে hidden) — তাই "mode"
            // আসলে শুধু কোন set of input-id পড়া হবে সেটাই ঠিক করে, কোনো mode-ই
            // অন্য mode-এর hidden field-এর ওপর নির্ভর করে না (প্রতিটার নিজস্ব
            // id আছে: xExtract বনাম x)। resolveField() helper দিয়ে এই id-bySuffix
            // resolution-টা একটা জায়গায় explicit করে দেওয়া হলো, যাতে ভবিষ্যতে
            // markup পরিবর্তন হলে এই mapping miss হওয়ার ঝুঁকি কম থাকে।
            const isUpload = currentMode === 'upload';
            function resolveField(baseId) {
                const el = document.getElementById(isUpload ? (baseId + 'Extract') : baseId);
                return el ? el.value.trim() : '';
            }
            const phone            = resolveField('phone');
            const email             = resolveField('email');
            const presentAddress    = resolveField('presentAddress');
            const permanentAddress  = resolveField('permanentAddress');
            const fatherName        = resolveField('fatherName');
            const motherName        = resolveField('motherName');
            const spouseName        = resolveField('spouseName');
            const emergencyContact  = resolveField('emergencyContact');
            const gender            = resolveField('gender');
            const bloodGroup        = resolveField('bloodGroup');
            // (2026-12-29 fix) Manual Entry mode-এ নতুন Given Name/Surname field —
            // Upload mode-এ এই id গুলো নেই (resolveField খালি string দেবে, যা ঠিক আছে)।
            // Canonical key নাম (given_names/surname) info_merge.php-এর
            // PASSPORT_CANONICAL_MAP/GEMINI_PASSPORT_KEY_ALIASES-এর সাথে মিলিয়ে, যাতে
            // পরে passport upload হলে একই key-তে merge/conflict-detect হয়।
            const givenNames        = !isUpload ? (document.getElementById('givenName')?.value.trim() || '') : '';
            const surnamePart       = !isUpload ? (document.getElementById('surname')?.value.trim() || '') : '';

            const travelerData = {
                full_name: fullName.toUpperCase(),
                date_of_birth: dateOfBirth || null,
                document_type: documentType,
                document_number: documentNumber || null,
                file_path: null,
                extracted_data: null,
                force_create: forceCreate,
                // Extra fields
                phone: phone || null,
                email: email || null,
                address: presentAddress ? { present: presentAddress, permanent: permanentAddress } : null,
                personal_info: (gender || bloodGroup || givenNames || surnamePart) ? {
                    gender, blood_group: bloodGroup,
                    ...(givenNames ? { given_names: givenNames } : {}),
                    ...(surnamePart ? { surname: surnamePart } : {}),
                } : null,
                family_info: (fatherName || motherName || spouseName || emergencyContact) ? {
                    father_name: fatherName,
                    mother_name: motherName,
                    spouse_name: spouseName,
                    emergency_contact: emergencyContact,
                } : null,
            };
    
            if (currentMode === 'upload' && isExtractionDone && uploadedFilePath) {
                travelerData.file_path = uploadedFilePath;
                travelerData.extracted_data = fullExtractedData;
            }
    
            try {
                const response = await fetch(STORE_API, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(travelerData)
                });
    
                const result = await response.json();
    
                if (result.success) {
                    showMessage('Traveler created successfully! Redirecting...', 'success');
                    setTimeout(() => {
                        window.location.href = result.traveler_id ? `show-travelers.php?traveler_id=${result.traveler_id}` : 'index-travelers.php';
                    }, 1500);
                } else {
                    showMessage(result.message || 'Failed to create traveler', 'error');
                }
            } catch (error) {
                showMessage('Network error: ' + error.message, 'error');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-user-plus mr-2"></i>Create Traveler';
                forceCreate = false;
            }
        }
    
        // Reset form
        // (2026-12-24, Issue #32 fix) আগে শুধু fullName/dateOfBirth/documentNumber
        // clear হতো — document-type radio (uploadDocType/manualDocType) এবং সব
        // extra field (phone, email, address, gender, blood group, family info,
        // emergency contact — উভয় mode-এর id, Extract-suffix সহ) আগের ভরা
        // অবস্থাতেই থেকে যেত। এখন সব text/textarea/select input (fullName,
        // dateOfBirth, documentNumber বাদে, যেগুলো নিচে mode-ভিত্তিক ভাবে
        // handle হয়) আর document-type radio দুটোই default-এ reset হয়।
        function resetForm() {
            if (confirm('Are you sure you want to reset the form? All data will be lost.')) {
                const textFieldIds = [
                    'givenName', 'surname', 'fullName', 'dateOfBirth', 'documentNumber', 'previousPassportNo',
                    'phone', 'email', 'presentAddress', 'permanentAddress',
                    'fatherName', 'motherName', 'spouseName', 'emergencyContact',
                    'phoneExtract', 'emailExtract', 'presentAddressExtract', 'permanentAddressExtract',
                    'fatherNameExtract', 'motherNameExtract', 'spouseNameExtract', 'emergencyContactExtract',
                ];
                textFieldIds.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.value = '';
                });
                const selectFieldIds = ['gender', 'bloodGroup', 'genderExtract', 'bloodGroupExtract'];
                selectFieldIds.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.value = '';
                });

                // Document-type radio দুটো group-ই (upload ও manual) প্রথম
                // option (passport)-এ ফিরিয়ে দেওয়া হচ্ছে
                const uploadPassportRadio = document.querySelector('input[name="uploadDocType"][value="passport"]');
                if (uploadPassportRadio) uploadPassportRadio.checked = true;
                const manualPassportRadio = document.querySelector('input[name="manualDocType"][value="passport"]');
                if (manualPassportRadio) manualPassportRadio.checked = true;
                onDocumentTypeChange();

                removeFile();
                extractedData = null;
                fullExtractedData = null;
                isExtractionDone = false;
                duplicateFound = false;
                forceCreate = false;
                document.getElementById('duplicateResults').classList.add('hidden');
                document.getElementById('messageContainer').classList.add('hidden');
                showMessage('Form reset successfully.', 'success');
            }
        }
    
        // Messages
        // NOTE (2026-12-22): error/warning messages (e.g. the duplicate-key
        // conflict message from store.php) used to auto-hide after a flat
        // 6s along with success/info messages — too fast for a user to read
        // an error. Now only success/info auto-dismiss; error/warning stay
        // visible until the user closes them with the × button.
        // (2026-12-24, Issue #35 fix) warning আগে errorMessage div পুনর্ব্যবহার
        // করতো (class বদলে) — এখন success/warning/error/info প্রতিটার নিজস্ব
        // div ও নিজস্ব auto-hide timer, তাই একসাথে একাধিক message এলেও একটা
        // আরেকটাকে overwrite/hide করে না।
        const messageAutoHideTimers = { success: null, info: null };

        function dismissMessage(type) {
            const divId = type === 'warning' ? 'warningMessage' : 'errorMessage';
            document.getElementById(divId).classList.add('hidden');
        }

        function showMessage(message, type) {
            const container = document.getElementById('messageContainer');
            container.classList.remove('hidden');

            const divByType = {
                success: 'successMessage',
                info:    'infoMessage', // reuses successDiv-style via class override below if not present
                warning: 'warningMessage',
                error:   'errorMessage',
            };
            const textByType = {
                success: 'successText',
                info:    'successText',
                warning: 'warningText',
                error:   'errorText',
            };

            if (type === 'success' || type === 'info') {
                const div = document.getElementById('successMessage');
                const text = document.getElementById('successText');
                div.className = (type === 'info')
                    ? 'bg-blue-100 border border-blue-400 text-blue-700 px-4 py-3 rounded relative'
                    : 'bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative';
                text.textContent = message;
                div.classList.remove('hidden');

                if (messageAutoHideTimers[type]) clearTimeout(messageAutoHideTimers[type]);
                messageAutoHideTimers[type] = setTimeout(() => {
                    div.classList.add('hidden');
                    messageAutoHideTimers[type] = null;
                }, 6000);
            } else if (type === 'warning') {
                document.getElementById('warningText').textContent = message;
                document.getElementById('warningMessage').classList.remove('hidden');
            } else if (type === 'error') {
                document.getElementById('errorText').textContent = message;
                document.getElementById('errorMessage').classList.remove('hidden');
            }
        }
    
        // Initialize
        onDocumentTypeChange();
    </script>
</body>
</html>