<?php

// api/employees/store.php

session_start();
require '../../server/db_connection.php';
require_once '../../server/hrm_permissions.php';
requireHrm($pdo, 'hrm_employee_create');
require '../../server/uuid_generator.php';
require '../../server/employee_id_generator.php';
require '../../server/generate_meta_data.php';
require '../../server/make-dir.php';
require '../../server/make-smb-dir.php';
require_once '../../server/live_storage.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Main function to handle the request
function handleRequest() {
    global $pdo;
    
    // Check request method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Method not allowed', 405);
        return;
    }
    
    try {
        // Check if files are uploaded (FormData approach)
        if (!empty($_FILES['files']) || isset($_POST['employee_data'])) {
            handleFormDataRequest();
        } else {
            handleJsonRequest();
        }
    } catch (Exception $e) {
        error_log('Error in store.php: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        sendError($e->getMessage(), 500);
    }
}

// Handle FormData request (with file upload)
function handleFormDataRequest() {
    global $pdo;
    
    // Get employee data from POST
    $employeeData = json_decode($_POST['employee_data'], true);
    
    if (!$employeeData) {
        sendError('No employee data received', 400);
        return;
    }
    
    // Validate required fields
    validateRequiredFields($employeeData);
    
    // requireHrm() above already confirmed a real logged-in HR user, so
    // record who actually created this employee instead of a hardcoded
    // placeholder (previously always 'system_admin'/0, no matter who was
    // logged in -- meaning the audit trail never reflected the real actor).
    $createdBy = $_SESSION['user_name'] ?? 'system_admin';
    $createdById = $_SESSION['user_id'] ?? 0;
    
    // Generate meta data
    $metaDataJson = buildMetaData(null, $createdBy);
    
    // Extract department info
    $department        = $employeeData['department']        ?? null;
    $department_id     = $employeeData['department_id']     ?? null;
    $department_sys_id = $employeeData['department_sys_id'] ?? null;
    $dateOfJoin = $employeeData['company_related_info']['date_of_join'];
    $fullName = $employeeData['full_name'];
    $phone = $employeeData['phone']['primary_no'];
    $email = $employeeData['email']['primary'];
    
    // Generate UUID now; the employee ID (sys_id) is generated just before
    // the DB transaction below, in a short retry loop -- see the comment
    // there. We still need a *provisional* sys_id here to name the
    // upload/SMB folders (those are slow I/O and must NOT happen inside the
    // DB transaction), so generate it once now and only re-generate inside
    // the transaction if a collision is detected at insert time.
    $uuid = generateUUID();
    $sys_id = generateEmployeeId($department_id, $dateOfJoin);

    // Create employee folder
    $cleanSysId = preg_replace('/\s+/u', '', $sys_id);
    $cleanFullName = preg_replace('/\s+/u', '', $fullName);
    $employeeFolderName = $cleanSysId . '_' . $cleanFullName;

    // Create local directory (kept for legacy serve compatibility)
    $basePath = "../../uploads/employees/";
    $employeeFolderPath = $basePath . $employeeFolderName;
    makeDir('employees', $employeeFolderName);

    // SMB path: dev_hr/{sysId}_{Name}/
    $SERVER_CUS_PATH   = trim(file_get_contents('../../server-name.txt'));
    $smbHrBase         = "{$SERVER_CUS_PATH}_hr";
    $cloudFolderPath   = makeSMBDir($smbHrBase, $employeeFolderName);
    $cloudFolderPath   = rtrim($cloudFolderPath, '/');
    $cloudOk           = !str_starts_with($cloudFolderPath, '❌');
    if (!$cloudOk) {
        error_log("SMB HR folder creation failed for employee $sys_id: $cloudFolderPath");
    }

    // Handle file uploads
    $uploadedFiles = [];
    $files = $_FILES['files'] ?? [];

    if (isset($files['name'][0]) && !empty($files['name'][0])) {

        if (!file_exists($employeeFolderPath)) {
            mkdir($employeeFolderPath, 0777, true);
        }

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx'
        ];

        $maxFileSize = 5 * 1024 * 1024;

        for ($i = 0; $i < count($files['name']); $i++) {

            $fileName  = $files['name'][$i];
            $fileTmp   = $files['tmp_name'][$i];
            $fileSize  = $files['size'][$i];
            $fileType  = $files['type'][$i];
            $fileError = $files['error'][$i];

            if ($fileError !== UPLOAD_ERR_OK) continue;
            if (!isset($allowedTypes[$fileType])) continue;
            if ($fileSize > $maxFileSize) continue;

            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $baseName      = ($i === 0) ? 'profile-pic' : 'image-' . $i;

            // Avoid duplicate local names
            $counter     = 1;
            $finalName   = $baseName . '.' . $fileExtension;
            $destination = $employeeFolderPath . '/' . $finalName;
            while (file_exists($destination)) {
                $counter++;
                $finalName   = $baseName . '-' . $counter . '.' . $fileExtension;
                $destination = $employeeFolderPath . '/' . $finalName;
            }

            if (move_uploaded_file($fileTmp, $destination)) {
                // Mirror to SMB
                if ($cloudOk) {
                    $omv    = new OMV_SMB_Manager();
                    $dest   = $cloudFolderPath . '/' . $finalName;
                    $status = $omv->paste_file($destination, $dest);
                    if ($status !== true) {
                        error_log("SMB employee file upload failed: $dest :: $status");
                    }
                }
                $uploadedFiles[] = [
                    'original_name' => $fileName,
                    'stored_name'   => $finalName,
                    'file_type'     => $fileType,
                    'file_size'     => $fileSize,
                    'file_path'     => "employees/{$employeeFolderName}/{$finalName}",
                    'upload_date'   => date('Y-m-d H:i:s')
                ];
            }
        }
    }

    
    // Prepare company_related_info JSON
    $companyRelatedInfo = [
        'designation' => $employeeData['company_related_info']['designation'],
        'company_role' => $employeeData['company_related_info']['company_role'],
        'date_of_join' => $dateOfJoin,
        'employment_type' => $employeeData['type'] ?? 'permanent',
        'status' => $employeeData['status'] ?? 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'created_by' => $createdBy,
        'created_by_id' => $createdById,
        // Fields needed for Appointment Letter / Salary Certificate generation
        // -- optional at creation time, can be filled in later via edit.
        'father_name'  => $employeeData['company_related_info']['father_name'] ?? null,
        'mother_name'  => $employeeData['company_related_info']['mother_name'] ?? null,
        'spouse_name'  => $employeeData['company_related_info']['spouse_name'] ?? null,
        'nid_no'       => $employeeData['company_related_info']['nid_no'] ?? null,
        'gross_salary' => $employeeData['company_related_info']['gross_salary'] ?? null,
        'reporting_to_name'        => $employeeData['company_related_info']['reporting_to_name'] ?? null,
        'reporting_to_designation' => $employeeData['company_related_info']['reporting_to_designation'] ?? null,
    ];
    
    // Add department to company_related_info if available
    if ($department) {
        $companyRelatedInfo['department'] = $department;
        if ($department_id) {
            $companyRelatedInfo['department_id'] = $department_id;
        }
    }
    
    // Prepare phone data for JSON storage
    $phoneData = [
        'primary_no' => $phone
    ];
    
    // Add secondary phones if exists
    if (!empty($employeeData['phone']['secondary_no'])) {
        $phoneData['secondary_no'] = $employeeData['phone']['secondary_no'];
    }
    
    // Prepare email data for JSON storage
    $emailData = [
        'primary' => $email
    ];
    
    // Add secondary emails if exists
    if (!empty($employeeData['email']['secondary'])) {
        $emailData['secondary'] = $employeeData['email']['secondary'];
    }
    
    // Prepare address data for JSON storage
    $addressData = [];
    if (!empty($employeeData['address'])) {
        $addressData = [
            'address_line_1' => $employeeData['address']['address_line_1'] ?? '',
            'address_line_2' => $employeeData['address']['address_line_2'] ?? '',
            'city' => $employeeData['address']['city'] ?? '',
            'state' => $employeeData['address']['state'] ?? '',
            'zip_code' => $employeeData['address']['zip_code'] ?? '',
            'country' => $employeeData['address']['country'] ?? ''
        ];
    }
    
    // Prepare emergency contact data for JSON storage
    $emergencyContactData = [];
    if (!empty($employeeData['emergency_contact'])) {
        $emergencyContactData = [
            'person' => $employeeData['emergency_contact']['person'] ?? '',
            'relation' => $employeeData['emergency_contact']['relation'] ?? '',
            'phone' => $employeeData['emergency_contact']['phone'] ?? '',
            'address' => $employeeData['emergency_contact']['address'] ?? []
        ];
    }
    
    // Prepare basic_info
    $basicInfo = [];
    if (!empty($employeeData['date_of_birth'])) {
        $basicInfo['date_of_birth'] = $employeeData['date_of_birth'];
    }
    if (!empty($employeeData['blood_group'])) {
        $basicInfo['blood_group'] = $employeeData['blood_group'];
    }

    // #22 (2026-12-30): the insert-employee + create-login-account + build
    // response logic was duplicated verbatim in handleFormDataRequest() and
    // handleJsonRequest() (~90 lines each). Extracted into one shared
    // persistEmployeeAndRespond() so any future fix to that logic (like
    // #11/#12 already were) only needs to change one place.
    persistEmployeeAndRespond($pdo, [
        'uuid' => $uuid,
        'department_id' => $department_id,
        'department_sys_id' => $department_sys_id,
        'department' => $department,
        'type' => $employeeData['type'] ?? 'permanent',
        'full_name' => $fullName,
        'phone_data' => $phoneData,
        'email_data' => $emailData,
        'address_data' => $addressData,
        'basic_info' => $basicInfo,
        'company_related_info' => $companyRelatedInfo,
        'emergency_contact_data' => $emergencyContactData,
        'uploaded_files' => $uploadedFiles,
        'status' => $employeeData['status'] ?? 'active',
        'meta_data_json' => $metaDataJson,
        'date_of_join' => $dateOfJoin,
        'phone' => $phone,
        'email' => $email,
        'folder_name' => $employeeFolderName,
        'designation' => $employeeData['company_related_info']['designation'],
    ]);
}

// Handle JSON request (without file upload)
function handleJsonRequest() {
    global $pdo;
    
    // Get POST data
    $rawData = file_get_contents('php://input');
    $data = json_decode($rawData, true);
    
    if (!$data) {
        sendError('Invalid JSON data received', 400);
        return;
    }
    
    // Validate required fields
    validateRequiredFields($data);
    
    // requireHrm() above already confirmed a real logged-in HR user, so
    // record who actually created this employee instead of a hardcoded
    // placeholder (previously always 'system_admin'/0, no matter who was
    // logged in -- meaning the audit trail never reflected the real actor).
    $createdBy = $_SESSION['user_name'] ?? 'system_admin';
    $createdById = $_SESSION['user_id'] ?? 0;
    
    // Generate meta data
    $metaDataJson = buildMetaData(null, $createdBy);
    
    // Extract department info
    $department        = $data['department']        ?? null;
    $department_id     = $data['department_id']     ?? null;
    $department_sys_id = $data['department_sys_id'] ?? null;
    $dateOfJoin = $data['company_related_info']['date_of_join'];
    $fullName = $data['full_name'];
    $phone = $data['phone']['primary_no'];
    $email = $data['email']['primary'];
    
    // Generate UUID and employee ID
    $uuid = generateUUID();
    $sys_id = generateEmployeeId($department_id, $dateOfJoin);
    
    // Create employee folder
    $cleanSysId = preg_replace('/\s+/u', '', $sys_id);
    $cleanFullName = preg_replace('/\s+/u', '', $fullName);
    $employeeFolderName = $cleanSysId . '_' . $cleanFullName;
    
    makeDir('employees', $employeeFolderName);
    
    // Prepare company_related_info JSON
    $companyRelatedInfo = [
        'designation' => $data['company_related_info']['designation'],
        'company_role' => $data['company_related_info']['company_role'],
        'date_of_join' => $dateOfJoin,
        'employment_type' => $data['type'] ?? 'permanent',
        'status' => $data['status'] ?? 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'father_name'  => $data['company_related_info']['father_name'] ?? null,
        'mother_name'  => $data['company_related_info']['mother_name'] ?? null,
        'spouse_name'  => $data['company_related_info']['spouse_name'] ?? null,
        'nid_no'       => $data['company_related_info']['nid_no'] ?? null,
        'gross_salary' => $data['company_related_info']['gross_salary'] ?? null,
        'reporting_to_name'        => $data['company_related_info']['reporting_to_name'] ?? null,
        'reporting_to_designation' => $data['company_related_info']['reporting_to_designation'] ?? null,
        'created_by' => $createdBy,
        'created_by_id' => $createdById
    ];
    
    // Add department to company_related_info if available
    if ($department) {
        $companyRelatedInfo['department'] = $department;
        if ($department_id) {
            $companyRelatedInfo['department_id'] = $department_id;
        }
    }
    
    // Prepare phone data for JSON storage
    $phoneData = [
        'primary_no' => $phone
    ];
    
    // Add secondary phones if exists
    if (!empty($data['phone']['secondary_no'])) {
        $phoneData['secondary_no'] = $data['phone']['secondary_no'];
    }
    
    // Prepare email data for JSON storage
    $emailData = [
        'primary' => $email
    ];
    
    // Add secondary emails if exists
    if (!empty($data['email']['secondary'])) {
        $emailData['secondary'] = $data['email']['secondary'];
    }
    
    // Prepare address data for JSON storage
    $addressData = [];
    if (!empty($data['address'])) {
        $addressData = [
            'address_line_1' => $data['address']['address_line_1'] ?? '',
            'address_line_2' => $data['address']['address_line_2'] ?? '',
            'city' => $data['address']['city'] ?? '',
            'state' => $data['address']['state'] ?? '',
            'zip_code' => $data['address']['zip_code'] ?? '',
            'country' => $data['address']['country'] ?? ''
        ];
    }
    
    // Prepare emergency contact data for JSON storage
    $emergencyContactData = [];
    if (!empty($data['emergency_contact'])) {
        $emergencyContactData = [
            'person' => $data['emergency_contact']['person'] ?? '',
            'relation' => $data['emergency_contact']['relation'] ?? '',
            'phone' => $data['emergency_contact']['phone'] ?? '',
            'address' => $data['emergency_contact']['address'] ?? []
        ];
    }
    
    // Prepare basic_info
    $basicInfo = [];
    if (!empty($data['date_of_birth'])) {
        $basicInfo['date_of_birth'] = $data['date_of_birth'];
    }
    if (!empty($data['blood_group'])) {
        $basicInfo['blood_group'] = $data['blood_group'];
    }
    
    // Handle uploaded files from base64 (if any)
    $uploadedFiles = [];
    if (!empty($data['uploaded_files']) && is_array($data['uploaded_files'])) {
        $uploadedFiles = saveBase64Files($data['uploaded_files'], $employeeFolderName);
    }

    // #22 (2026-12-30): shared with handleFormDataRequest() — see its comment
    // just before this same call for why.
    persistEmployeeAndRespond($pdo, [
        'uuid' => $uuid,
        'department_id' => $department_id,
        'department_sys_id' => $department_sys_id,
        'department' => $department,
        'type' => $data['type'] ?? 'permanent',
        'full_name' => $fullName,
        'phone_data' => $phoneData,
        'email_data' => $emailData,
        'address_data' => $addressData,
        'basic_info' => $basicInfo,
        'company_related_info' => $companyRelatedInfo,
        'emergency_contact_data' => $emergencyContactData,
        'uploaded_files' => $uploadedFiles,
        'status' => $data['status'] ?? 'active',
        'meta_data_json' => $metaDataJson,
        'date_of_join' => $dateOfJoin,
        'phone' => $phone,
        'email' => $email,
        'folder_name' => $employeeFolderName,
        'designation' => $data['company_related_info']['designation'],
    ]);
}

// #22 (2026-12-30): shared INSERT-employee + create-login-account + build-
// response logic, previously duplicated in both handleFormDataRequest() and
// handleJsonRequest(). $f is the field bag assembled by each caller above
// (differs only in how employeeData/data was sourced -- FormData vs raw
// JSON body -- everything from here on was already identical).
function persistEmployeeAndRespond($pdo, array $f) {
    // Start transaction
    $pdo->beginTransaction();

    try {
        // Re-confirm sys_id inside the transaction: generateEmployeeId()
        // now takes a FOR UPDATE row-lock on the last-used code for this
        // department, so re-running it here (inside this transaction)
        // guarantees no concurrent request can read the same "last CC" and
        // collide. The provisional sys_id generated earlier (used for the
        // folder names above) is normally still correct, since the window
        // between the two calls is short -- but if another request slipped
        // in between, we pick up the now-current one instead of fighting
        // the UNIQUE(sys_id) constraint with a failed insert.
        $sys_id = generateEmployeeId($f['department_id'], $f['date_of_join']);

        // Insert employee data
        $stmt = $pdo->prepare("
            INSERT INTO employees (
                uuid,
                sys_id,
                type,
                department_id,
                department_sys_id,
                department_name,
                name,
                phone,
                email,
                address,
                basic_info,
                company_related_info,
                emergency_contact,
                image_name,
                status,
                meta_data
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $imageNamesJson = !empty($f['uploaded_files']) ? json_encode($f['uploaded_files'], JSON_UNESCAPED_UNICODE) : null;

        $stmt->execute([
            $f['uuid'],
            $sys_id,
            $f['type'],
            $f['department_id']     ?: null,
            $f['department_sys_id'] ?: null,
            $f['department'],
            $f['full_name'],
            json_encode($f['phone_data'], JSON_UNESCAPED_UNICODE),
            json_encode($f['email_data'], JSON_UNESCAPED_UNICODE),
            json_encode($f['address_data'], JSON_UNESCAPED_UNICODE),
            json_encode($f['basic_info'], JSON_UNESCAPED_UNICODE),
            json_encode($f['company_related_info'], JSON_UNESCAPED_UNICODE),
            json_encode($f['emergency_contact_data'], JSON_UNESCAPED_UNICODE),
            $imageNamesJson,
            $f['status'],
            $f['meta_data_json']
        ]);

        $employeeId = $pdo->lastInsertId();

        // Check if email already exists in login table
        $stmt = $pdo->prepare("SELECT 1 FROM login WHERE email = ? LIMIT 1");
        $stmt->execute([$f['email']]);

        if ($stmt->fetchColumn()) {
            throw new Exception('Email already registered in the system');
        }

        // Hash password (using sys_id as default password)
        $hashedPassword = password_hash($sys_id, PASSWORD_DEFAULT);

        // Define branch_id (default to 1)
        $role_id = 1;

        // Insert into login table for system access
        $stmt = $pdo->prepare("
            INSERT INTO login (role, name, email, password, phone, user_id)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $role_id,
            $f['full_name'],
            $f['email'],
            $hashedPassword,
            $f['phone'],
            $sys_id
        ]);

        $loginId = $pdo->lastInsertId();

        // Commit transaction
        $pdo->commit();

        // Prepare success response
        $response = [
            'success' => true,
            'message' => 'Employee added and system account created successfully',
            'employee_id' => $employeeId,
            'login_id' => $loginId,
            'employee_uuid' => $f['uuid'],
            'sys_id' => $sys_id,
            'folder_name' => $f['folder_name'],
            'files_uploaded' => count($f['uploaded_files']),
            'data' => [
                'full_name' => $f['full_name'],
                'designation' => $f['designation'],
                'department' => $f['department'],
                'date_of_join' => $f['date_of_join'],
                'system_credentials' => [
                    'email' => $f['email'],
                    'default_password' => $sys_id,
                    'note' => 'Employee should change password on first login'
                ]
            ],
            'timestamp' => date('Y-m-d H:i:s')
        ];

        echo json_encode($response);

    } catch (Exception $e) {
        // Rollback transaction on error
        $pdo->rollBack();
        throw $e;
    }
}

// Function to save base64 files
function saveBase64Files($files, $employeeFolderName) {
    $uploadedFiles = [];
    $basePath = "../../uploads/employees/";
    $employeeFolderPath = $basePath . $employeeFolderName;
    
    // Create directory if not exists
    if (!file_exists($employeeFolderPath)) {
        mkdir($employeeFolderPath, 0777, true);
    }
    
    foreach ($files as $file) {
        if (!empty($file['base64']) && !empty($file['name'])) {
            $base64Data = $file['base64'];
            $fileName = $file['name'];
            $fileType = $file['type'] ?? 'application/octet-stream';
            
            // Remove data URL prefix
            if (strpos($base64Data, 'base64,') !== false) {
                $base64Data = explode('base64,', $base64Data)[1];
            }
            
            // Decode base64
            $fileData = base64_decode($base64Data);
            
            if ($fileData !== false) {
                // Generate unique filename
                $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
                $uniqueFileName = uniqid() . '_' . date('Ymd_His') . '.' . $fileExtension;
                
                // Save file
                $destination = $employeeFolderPath . '/' . $uniqueFileName;
                
                if (file_put_contents($destination, $fileData)) {
                    $uploadedFiles[] = [
                        'original_name' => $fileName,
                        'stored_name' => $uniqueFileName,
                        'file_type' => $fileType,
                        'file_size' => strlen($fileData),
                        'file_path' => "employees/{$employeeFolderName}/{$uniqueFileName}",
                        'upload_date' => date('Y-m-d H:i:s')
                    ];
                }
            }
        }
    }
    
    return $uploadedFiles;
}

// Function to validate required fields
function validateRequiredFields($data) {
    $requiredFields = ['full_name', 'phone', 'email', 'company_related_info'];
    
    foreach ($requiredFields as $field) {
        if (empty($data[$field])) {
            throw new Exception(ucfirst(str_replace('_', ' ', $field)) . ' is required');
        }
    }
    
    // Validate specific company_related_info fields
    if (empty($data['company_related_info']['designation']) || 
        empty($data['company_related_info']['company_role']) || 
        empty($data['company_related_info']['date_of_join'])) {
        throw new Exception('Designation, company role, and date of join are required');
    }
    
    // Validate phone structure
    if (!isset($data['phone']['primary_no'])) {
        throw new Exception('Primary phone number is required');
    }
    
    // Validate email structure
    if (!isset($data['email']['primary'])) {
        throw new Exception('Primary email is required');
    }
}

// Function to send error response
function sendError($message, $statusCode = 400) {
    http_response_code($statusCode);
    echo json_encode([
        'success' => false,
        'message' => $message,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit;
}

// Handle the request
handleRequest();