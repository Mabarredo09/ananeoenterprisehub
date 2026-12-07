<?php
// index.php - ANANEO Hub Authentication
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Connection
require_once 'conn/conn.php';
global $conn;

// Schema Self-Healing
if (file_exists(__DIR__ . '/admin/api/solar_workflow_schema.php')) {
    require_once __DIR__ . '/admin/api/solar_workflow_schema.php';
    if (function_exists('ensureSolarWorkflowSchema') && $conn instanceof mysqli) {
        ensureSolarWorkflowSchema($conn);
    }
}

// Redirect if already authenticated
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: staff/dashboard.php");
    }
    exit;
}

$error = '';
$success = '';
$redirect_url = '';

// Remembered user cookie
$rememberedUser = $_COOKIE['ananeo_remember_user'] ?? '';

// Process Login
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $identifier = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']) && ($_POST['remember'] === 'on' || $_POST['remember'] === '1');

    if (empty($identifier) || empty($password)) {
        $error = "Please enter your username/email and password.";
    } else {
        // Inspect available columns
        $uCols = $conn->query("SHOW COLUMNS FROM users");
        $uFields = [];
        if ($uCols) {
            while ($r = $uCols->fetch_assoc()) $uFields[] = $r['Field'];
        }
        $hasStatus = in_array('status', $uFields);
        $hasEmail  = in_array('email', $uFields);

        if ($hasEmail) {
            $sql = "SELECT id, username, email, " . (in_array('first_name', $uFields) ? "first_name, last_name, " : "") . 
                   ($hasStatus ? "status, " : "") . "password, role FROM users WHERE (username = ? OR email = ?) LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ss", $identifier, $identifier);
        } else {
            $sql = "SELECT id, username, " . ($hasStatus ? "status, " : "") . "password, role FROM users WHERE username = ? LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $identifier);
        }

        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {
                $row = $result->fetch_assoc();

                if ($hasStatus && isset($row['status']) && $row['status'] === 'archived') {
                    $error = "This account is inactive. Please contact your administrator.";
                } elseif (password_verify($password, $row['password'])) {
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int)$row['id'];
                    $_SESSION['username'] = $row['username'];
                    $_SESSION['role'] = $row['role'];
                    $_SESSION['email'] = $row['email'] ?? '';
                    
                    $fName = $row['first_name'] ?? '';
                    $lName = $row['last_name'] ?? '';
                    $fullName = trim($fName . ' ' . $lName);
                    $_SESSION['full_name'] = !empty($fullName) ? $fullName : $row['username'];

                    if ($remember) {
                        setcookie('ananeo_remember_user', $row['username'], time() + (86400 * 30), "/");
                    } else {
                        if (isset($_COOKIE['ananeo_remember_user'])) {
                            setcookie('ananeo_remember_user', '', time() - 3600, "/");
                        }
                    }

                    $displayName = !empty($_SESSION['full_name']) ? $_SESSION['full_name'] : $row['username'];
                    $success = "Welcome back, {$displayName}!";
                    $redirect_url = ($row['role'] === 'admin') ? "admin/dashboard.php" : "staff/dashboard.php";
                } else {
                    $error = "Invalid password.";
                }
            } else {
                $error = "No account found with those credentials.";
            }
            $stmt->close();
        } else {
            $error = "Database error. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Sign In | ANANEO</title>
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'monospace'],
                    }
                }
            }
        }
    </script>

    <!-- ANANEO Enterprise Design System -->
    <link rel="stylesheet" href="assets/css/anane-design-system.css?v=<?php echo file_exists(__DIR__ . '/assets/css/anane-design-system.css') ? filemtime(__DIR__ . '/assets/css/anane-design-system.css') : time(); ?>">
    
    <!-- Notifications -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="assets/js/anane-alerts.js"></script>

    <style>
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background-color: #0b1120;
            background-image: 
                radial-gradient(at 0% 0%, rgba(0, 200, 83, 0.12) 0px, transparent 40%),
                radial-gradient(at 100% 0%, rgba(0, 145, 234, 0.14) 0px, transparent 40%),
                radial-gradient(at 50% 100%, rgba(15, 23, 42, 0.9) 0px, transparent 60%);
        }

        .auth-card {
            background: #ffffff;
            border: 1px solid rgba(226, 232, 240, 0.9);
            box-shadow: 
                0 20px 40px -15px rgba(0, 0, 0, 0.3),
                0 0 0 1px rgba(255, 255, 255, 0.1);
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-5px); }
            40%, 80% { transform: translateX(5px); }
        }
        .animate-shake {
            animation: shake 0.4s cubic-bezier(0.36, 0.07, 0.19, 0.97) both;
        }

        .auth-input {
            transition: all 0.18s ease;
        }
        .auth-input:focus {
            background-color: #ffffff;
            border-color: #0091ea;
            box-shadow: 0 0 0 3px rgba(0, 145, 234, 0.12);
        }
    </style>
</head>
<body class="min-h-screen min-h-[100dvh] flex flex-col items-center justify-center p-4 antialiased selection:bg-[#00c853] selection:text-white relative">

    <!-- Ambient Glow (Subtle) -->
    <div class="fixed -top-32 -left-32 w-80 h-80 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>
    <div class="fixed -bottom-32 -right-32 w-80 h-80 bg-sky-500/10 rounded-full blur-3xl pointer-events-none"></div>

    <!-- Main Container -->
    <div class="w-full max-w-[420px] relative z-10">

        <!-- Card Container -->
        <div id="loginCard" class="auth-card rounded-2xl overflow-hidden <?php echo !empty($error) ? 'animate-shake' : ''; ?>">
            
            <!-- Top Subtle Brand Line -->
            <div class="h-1 w-full bg-gradient-to-r from-[#00c853] via-teal-400 to-[#0091ea]"></div>

            <div class="p-7 sm:p-8">
                
                <!-- Brand Header -->
                <div class="text-center mb-7">
                    <!-- Brand Emblem with Luminous Solar Halo -->
                    <div class="relative inline-block mb-3.5">
                        <div class="absolute inset-0 bg-gradient-to-tr from-[#00c853]/30 via-emerald-400/20 to-[#0091ea]/30 rounded-full blur-xl scale-125 pointer-events-none"></div>
                        <img src="assets/logo.png" alt="ANANEO Logo" class="h-16 sm:h-20 w-auto mx-auto relative drop-shadow-[0_10px_22px_rgba(0,200,83,0.25)] hover:scale-105 transition-transform duration-300">
                    </div>
                    
                    <!-- Prominent ANANEO Title & Solar Badge -->
                    <div class="flex items-center justify-center gap-2 mb-1">
                        <h1 class="text-2xl sm:text-3xl font-black tracking-tight text-slate-900">
                            ANANEO
                        </h1>
                        <span class="text-[11px] font-black uppercase tracking-widest px-2.5 py-0.5 rounded-lg bg-emerald-50 text-[#00c853] border border-emerald-200 shadow-2xs">
                            SOLAR HUB
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 font-medium">Sign in to access your operations dashboard</p>
                </div>

                <!-- Form -->
                <form id="loginForm" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" class="space-y-4">
                    
                    <!-- Username or Email -->
                    <div>
                        <label for="username" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Username or email
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                            </span>
                            <input 
                                type="text" 
                                name="username" 
                                id="username" 
                                required 
                                autocomplete="username"
                                value="<?php echo htmlspecialchars($rememberedUser); ?>"
                                class="auth-input w-full pl-10 pr-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-900 placeholder:text-slate-400 outline-none"
                                placeholder="Username or email address">
                        </div>
                    </div>

                    <!-- Password with Toggle & Caps Lock Indicator -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="password" class="block text-xs font-semibold text-slate-700">
                                Password
                            </label>
                            <span id="capsLockIndicator" class="hidden text-[10px] font-semibold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200">
                                Caps Lock is on
                            </span>
                        </div>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 pointer-events-none">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                            </span>
                            <input 
                                type="password" 
                                name="password" 
                                id="password" 
                                required 
                                autocomplete="current-password"
                                class="auth-input w-full pl-10 pr-10 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-900 placeholder:text-slate-400 outline-none"
                                placeholder="Enter password">
                            
                            <button 
                                type="button" 
                                id="togglePasswordBtn" 
                                aria-label="Toggle password visibility"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600 transition-colors">
                                <svg id="eyeSlashIcon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg id="eyeOpenIcon" class="w-4 h-4 hidden text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Remember Me -->
                    <div class="flex items-center text-xs pt-0.5">
                        <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-600 select-none">
                            <input 
                                type="checkbox" 
                                name="remember" 
                                id="remember" 
                                <?php echo !empty($rememberedUser) ? 'checked' : ''; ?>
                                class="w-4 h-4 rounded text-[#00c853] focus:ring-[#00c853] border-slate-300">
                            <span>Remember me</span>
                        </label>
                    </div>

                    <!-- Submit Button -->
                    <div class="pt-1">
                        <button 
                            type="submit" 
                            id="submitBtn"
                            class="w-full py-2.5 px-4 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b047] hover:to-[#007cc7] text-white font-bold text-sm rounded-xl shadow-sm hover:shadow transition-all btn-press flex items-center justify-center gap-2">
                            
                            <span id="btnLabel">Sign In</span>

                            <span id="btnSpinner" class="hidden flex items-center gap-2">
                                <svg class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                <span>Authenticating...</span>
                            </span>
                        </button>
                    </div>
                </form>

            </div>

            <!-- Card Bottom Bar -->
            <div class="px-7 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500 font-medium">
                <span class="inline-flex items-center gap-1.5 text-slate-400">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    <span>System online</span>
                </span>
                <a href="mailto:support@ananeo.com.ph" class="hover:text-slate-800 transition-colors">ANANEO Support</a>
            </div>

        </div>

        <!-- Outside Footer Note -->
        <div class="text-center mt-5 text-[11px] text-slate-500">
            <span>&copy; <?php echo date('Y'); ?> ANANEO Solar Hub. All rights reserved.</span>
        </div>

    </div>

    <!-- Scripts -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Password Visibility Toggle
            const togglePasswordBtn = document.getElementById('togglePasswordBtn');
            const passwordInput = document.getElementById('password');
            const eyeSlashIcon = document.getElementById('eyeSlashIcon');
            const eyeOpenIcon = document.getElementById('eyeOpenIcon');

            if (togglePasswordBtn && passwordInput) {
                togglePasswordBtn.addEventListener('click', () => {
                    const isPass = passwordInput.getAttribute('type') === 'password';
                    passwordInput.setAttribute('type', isPass ? 'text' : 'password');
                    eyeSlashIcon.classList.toggle('hidden', isPass);
                    eyeOpenIcon.classList.toggle('hidden', !isPass);
                    passwordInput.focus();
                });
            }

            // Caps Lock Indicator
            const capsLockIndicator = document.getElementById('capsLockIndicator');
            if (passwordInput && capsLockIndicator) {
                const checkCapsLock = (e) => {
                    if (e.getModifierState && e.getModifierState('CapsLock')) {
                        capsLockIndicator.classList.remove('hidden');
                    } else {
                        capsLockIndicator.classList.add('hidden');
                    }
                };
                passwordInput.addEventListener('keydown', checkCapsLock);
                passwordInput.addEventListener('keyup', checkCapsLock);
            }

            // Form Submit Loading State
            const loginForm = document.getElementById('loginForm');
            const submitBtn = document.getElementById('submitBtn');
            const btnLabel = document.getElementById('btnLabel');
            const btnSpinner = document.getElementById('btnSpinner');

            if (loginForm && submitBtn) {
                loginForm.addEventListener('submit', () => {
                    submitBtn.disabled = true;
                    btnLabel.classList.add('hidden');
                    btnSpinner.classList.remove('hidden');
                });
            }

            // Initial Focus
            const usernameInput = document.getElementById('username');
            if (usernameInput) {
                if (usernameInput.value.trim() !== '') {
                    passwordInput && passwordInput.focus();
                } else {
                    usernameInput.focus();
                }
            }
        });
    </script>

    <!-- Error/Success Handling -->
    <?php if (!empty($error)): ?>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                AnaneAlert.error('Authentication Error', '<?php echo addslashes($error); ?>');
            });
        </script>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                AnaneAlert.toast('<?php echo addslashes($success); ?>', 'success');
                setTimeout(() => {
                    window.location.href = '<?php echo $redirect_url; ?>';
                }, 800);
            });
        </script>
    <?php endif; ?>

</body>
</html>
