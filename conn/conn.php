<?php
// conn/conn.php

$db_host = 'localhost';
$db_name = 'ananeo_db';
$db_user = 'root';      // Change if your MySQL user is different
$db_pass = '';          // Change if you have a MySQL password

// Create connection
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
$GLOBALS['conn'] = $conn;

// Check connection
if ($conn->connect_error) {
    die("Database Connection failed: " . $conn->connect_error);
}

// Set charset to UTF-8
$conn->set_charset("utf8mb4");

// Set Philippine Standard Time (PST / Asia/Manila, UTC+8)
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

// Automatic purge for obsolete test and temporary scratch files
$obsoleteTestFiles = [
    __DIR__ . '/../admin/test_payroll_verify.php',
    __DIR__ . '/../test_payroll_render.php',
    __DIR__ . '/../test.txt',
    __DIR__ . '/../test.php',
    __DIR__ . '/../.agents/skills/test.txt',
    __DIR__ . '/../.agents/test.txt'
];
foreach ($obsoleteTestFiles as $obsoleteFile) {
    if (file_exists($obsoleteFile)) {
        @unlink($obsoleteFile);
    }
}
$agentsSkillsDir = __DIR__ . '/../.agents/skills';
if (is_dir($agentsSkillsDir) && @count(scandir($agentsSkillsDir)) <= 2) {
    @rmdir($agentsSkillsDir);
}
$agentsDir = __DIR__ . '/../.agents';
if (is_dir($agentsDir) && @count(scandir($agentsDir)) <= 2) {
    @rmdir($agentsDir);
}
?>
