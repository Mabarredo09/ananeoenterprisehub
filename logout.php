<?php
// logout.php
session_start();

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Logging Out | ANANE</title>
    <!-- Modern Anane Alert & Toast Notification System -->
    <script src="assets/js/anane-alerts.js"></script>
</head>
<body class="bg-gray-100">
    <script>
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 1500,
            timerProgressBar: true,
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer)
                toast.addEventListener('mouseleave', Swal.resumeTimer)
            }
        });

        Toast.fire({
            icon: 'success',
            title: 'Logged out successfully',
            iconColor: '#0091ea' // ANANE Blue
        }).then(() => {
            window.location.href = 'index.php';
        });
    </script>
</body>
</html>