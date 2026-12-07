<?php
// admin/approved_payroll.php
// Redirect to unified Payroll & Disbursal Hub in payroll.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$queryString = !empty($_SERVER['QUERY_STRING']) ? '&' . $_SERVER['QUERY_STRING'] : '';
header("Location: payroll.php?tab=disbursements" . $queryString);
exit;
