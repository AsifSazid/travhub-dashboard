<?php
include_once('./authenticate.php');
$ip = rtrim(@file_get_contents('../ippath.txt') ?: 'http://localhost/', '/') . '/';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gateway Charge Rates — TravHub</title>
    <link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png">
    <script src="../assets/tailwind/script.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-gray-50 font-sans">
    <?php include '../elements/header.php'; ?>
    <?php include '../elements/aside.php'; ?>
    <?php include '../elements/preview-model.php'; ?>
    <main id="mainContent" class="pt-16 pb-16 pl-64 md:pb-0 md:pl-16 lg:pl-64 transition-all duration-300"></main>
    <?php include '../elements/floating-menus.php'; ?>
    <script>
        const API_BASE = "<?php echo $ip; ?>";
        const CURRENT_ROLE = "<?php echo addslashes((string)($_SESSION['role'] ?? '')); ?>";
    </script>
    <script src="../assets/js/script.js?t=<?php echo time(); ?>"></script>
    <script src="../assets/js/th-utils.js?t=<?php echo time(); ?>"></script>
    <script src="../assets/js/md-gateway-charges.js?t=<?php echo time(); ?>"></script>
    <script>document.addEventListener('DOMContentLoaded', () => MdGatewayCharges.init());</script>
</body>
</html>
