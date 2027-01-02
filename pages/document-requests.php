<?php
// PATH: /pages/document-requests.php
// F1 — Employee Document Request System: employee-facing request form +
// own request list/download. Every logged-in employee can access this for
// themselves (no HR permission needed to request their own documents).

include_once('./authenticate.php');

$myId   = $_SESSION['user_id'] ?? '';
$myName = $_SESSION['user_name'] ?? '';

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
<title>My Document Requests</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-gray-50 font-sans min-h-screen">
<?php include '../elements/header.php'; ?>
<?php include '../elements/aside.php'; ?>

<main id="mainContent" class="pt-16 pl-64 transition-all duration-300">
<?php include __DIR__ . '/document-requests-widget.php'; ?>
</main>
<?php include '../elements/floating-menus.php'; ?>

<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
