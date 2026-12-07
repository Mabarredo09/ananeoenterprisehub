<?php
// admin/bookkeeping.php
// Backwards compatibility router for separated General Ledger and Margin Matrix
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}

$view = $_GET['view'] ?? $_GET['tab'] ?? 'ledger';
if (in_array(strtolower($view), ['margin', 'matrix', 'margins', 'margin_matrix'])) {
    header("Location: margin_matrix.php");
    exit;
}

header("Location: general_ledger.php");
exit;
