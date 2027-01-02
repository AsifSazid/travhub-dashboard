<?php
// PATH: /pages/generate-experience-certificate.php
//
// Generates a print-ready Experience Certificate for one employee. New file
// (F1, 2026-12-30) -- no prior version of this existed. Follows the same
// conventions as generate-noc.php / generate-salary-certificate.php /
// generate-appointment-letter.php: HR document, login-only via
// authenticate.php, requireHrmOrSelf() for HR-or-self access, and (per F1)
// gated behind an approved document_requests row via document_request_guard.php.

include_once('./authenticate.php');
require_once __DIR__ . '/../server/db_connection.php';
require_once __DIR__ . '/../server/hrm_permissions.php';
require_once __DIR__ . '/../server/document_request_guard.php';

$employeeId = $_GET['employee_id'] ?? '';
if (!$employeeId) {
    die('<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;"><h2>Missing employee</h2></div>');
}
requireHrmOrSelf($pdo, $employeeId, 'hr_docs_generate');

$docRequest = requireApprovedDocumentRequest($pdo, $employeeId, 'experience_certificate');
$reqFields  = $docRequest['request_fields'];

$stmt = $pdo->prepare("SELECT * FROM employees WHERE sys_id = ? LIMIT 1");
$stmt->execute([$employeeId]);
$emp = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$emp) {
    die('<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;"><h2>Employee not found</h2></div>');
}

$company = json_decode($emp['company_related_info'] ?? '{}', true) ?: [];

function alv($v, $fallback = '[                    ]') { $v = trim((string)($v ?? '')); return $v !== '' ? htmlspecialchars($v, ENT_QUOTES, 'UTF-8') : $fallback; }
function fmtDate($v) { if (!$v) return null; try { return (new DateTime($v))->format('d F Y'); } catch (Exception $e) { return null; } }

$fullName    = $emp['name'] ?? '';
$designation = $company['designation'] ?? '';
$department  = $company['department'] ?? ($emp['department_name'] ?? '');
$joinDate    = fmtDate($company['date_of_join'] ?? null);
$issueDate   = fmtDate(date('Y-m-d'));
$refNo       = 'TGL/HR/EXP-CERT/' . date('Y') . '/' . str_pad((string)($emp['id'] ?? 1), 3, '0', STR_PAD_LEFT);

// Last working date: an experience certificate only makes sense for
// someone who has actually left, so this prefers company_related_info's
// last_working_date and falls back to today only if that's genuinely
// missing (matches the same fallback generate-noc.php uses for its
// 'resigned' purpose).
$lastWorkingDate = fmtDate($company['last_working_date'] ?? date('Y-m-d')) ?? $issueDate;

$employmentType = $company['employment_type'] ?? 'permanent';
$roleLabel = $employmentType === 'intern' ? 'Intern' : ($employmentType === 'permanent' ? 'permanent employee' : 'Probationary Employee');

$customBody = $docRequest['custom_template_body'];

// Lets HR-authored custom template text reference dynamic fields via
// {{token}} without needing raw PHP. Deliberately does NOT htmlspecialchars()
// substituted values -- HR is trusted to author HTML/inline-tag template
// text, same trust level as the existing hardcoded body strings.
function fillTemplatePlaceholders(string $template, array $values): string {
    return strtr($template, array_combine(
        array_map(fn($k) => '{{' . $k . '}}', array_keys($values)),
        array_values($values)
    ));
}

$templateValues = [
    'name'              => alv($fullName),
    'designation'       => alv($designation, 'Staff'),
    'department'        => $department ? alv($department) : '',
    'join_date'         => alv($joinDate, '[Date of Joining]'),
    'last_working_date' => alv($lastWorkingDate),
    'role_label'        => alv($roleLabel, 'employee'),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Experience Certificate — <?php echo alv($fullName, ''); ?></title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    @page { size: A4; margin: 20mm 22mm; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 13px; line-height: 1.75; color: #111; background: #fff; max-width: 780px; margin: 0 auto; padding: 30px 20px; }

    .letterhead { text-align: center; border-bottom: 3px double #1b2540; padding-bottom: 14px; margin-bottom: 20px; }
    .letterhead .company-name { font-size: 22px; font-weight: 800; color: #1b2540; letter-spacing: .5px; }
    .letterhead .company-sub { font-size: 11.5px; color: #444; margin-top: 4px; }

    .ref-row { display: flex; justify-content: space-between; font-size: 11.5px; color: #333; margin-bottom: 24px; }

    h2.title { text-align: center; text-decoration: underline; font-size: 15px; font-weight: 800; margin-bottom: 22px; text-transform: uppercase; letter-spacing: .5px; }

    p { margin-bottom: 14px; text-align: justify; }
    b { font-weight: 700; }

    table.details { width: 100%; border-collapse: collapse; margin: 18px 0; font-size: 12.5px; }
    table.details td { padding: 6px 10px; vertical-align: top; }
    table.details td:first-child { width: 180px; font-weight: 700; color: #1b2540; }
    table.details td:nth-child(2) { width: 14px; }
    table.details tr:nth-child(odd) td { background: #f7f8fb; }

    .sign-block { margin-top: 60px; display: flex; justify-content: space-between; font-size: 12.5px; }
    .sign-box { text-align: center; width: 200px; }
    .sign-box .line { border-top: 1px solid #333; margin-bottom: 6px; }
    .sign-box .label { font-weight: 700; font-size: 12px; }
    .sign-box .sub { font-size: 11px; color: #555; }

    .footer-band { margin-top: 40px; border-top: 1px solid #ccc; padding-top: 10px; text-align: center; font-size: 10.5px; color: #666; }

    .no-print { text-align: center; margin-bottom: 20px; }
    @media print { .no-print { display: none; } body { padding: 0; } }
</style>
</head>
<body>

<div class="no-print">
    <button onclick="window.print()" style="padding:9px 24px;background:#1b2540;color:#3ecf8e;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;">🖨 Print / Save as PDF</button>
</div>

<div class="letterhead">
    <div class="company-name">TravHub Global Limited</div>
    <div class="company-sub">House-01, Road-6, Sector-3, Uttara, Dhaka-1230 &nbsp;|&nbsp; Mobile: 01611482773 &nbsp;|&nbsp; info@travhub.com.bd</div>
    <div class="company-sub" style="margin-top:3px;">Reg. No: C-196691/2024</div>
</div>

<div class="ref-row">
    <span>Ref: <b><?php echo alv($refNo); ?></b></span>
    <span>Date: <b><?php echo alv($issueDate, date('d F Y')); ?></b></span>
</div>

<h2 class="title">Experience Certificate</h2>

<p>To Whom It May Concern,</p>

<?php if ($customBody !== null): ?>
<?php echo fillTemplatePlaceholders($customBody, $templateValues); ?>
<?php else: ?>
<p>
    This is to certify that <b><?php echo alv($fullName); ?></b> was employed at
    <b>TravHub Global Limited</b> as <b><?php echo alv($designation, 'Staff'); ?></b><?php echo $department ? ', ' . alv($department) . ' Department' : ''; ?>,
    as a <?php echo alv($roleLabel, 'employee'); ?>, from <b><?php echo alv($joinDate, '[Date of Joining]'); ?></b>
    to <b><?php echo alv($lastWorkingDate); ?></b>.
</p>
<p>
    During the tenure of their employment with us, we found <?php echo alv($fullName, 'the above-named employee'); ?>
    to be sincere, hard-working, and professionally diligent in carrying out their assigned responsibilities.
</p>
<p>
    We wish them continued success in their future career endeavours.
</p>
<?php endif; ?>

<table class="details">
    <tr><td>Employee Name</td><td>:</td><td><b><?php echo alv($fullName); ?></b></td></tr>
    <tr><td>Employee ID</td><td>:</td><td><?php echo alv($emp['sys_id']); ?></td></tr>
    <tr><td>Designation</td><td>:</td><td><?php echo alv($designation); ?></td></tr>
    <?php if ($department): ?>
    <tr><td>Department</td><td>:</td><td><?php echo alv($department); ?></td></tr>
    <?php endif; ?>
    <tr><td>Date of Joining</td><td>:</td><td><?php echo alv($joinDate, '—'); ?></td></tr>
    <tr><td>Last Working Date</td><td>:</td><td><?php echo alv($lastWorkingDate, '—'); ?></td></tr>
</table>

<div class="sign-block">
    <div class="sign-box">
        <div class="line"></div>
        <div class="label">Authorized Signatory</div>
        <div class="sub">TravHub Global Limited</div>
    </div>
    <div class="sign-box">
        <div class="line"></div>
        <div class="label">Managing Director</div>
        <div class="sub">TravHub Global Limited</div>
    </div>
</div>

<div class="footer-band">
    This certificate is computer-generated and valid without a handwritten signature unless required by the receiving authority.
</div>

</body>
</html>
