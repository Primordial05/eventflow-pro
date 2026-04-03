<?php
$isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
ini_set('session.use_only_cookies', '1');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 86400,
    'path' => '/',
    'secure' => $isSecure,
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: events.php');
    exit;
}

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/models/User.php';

$error = '';
$success = '';
$db = getDB();
$db->exec("CREATE TABLE IF NOT EXISTS login_attempts (id INT AUTO_INCREMENT PRIMARY KEY, ip_address VARCHAR(45) NOT NULL, attempt_time DATETIME NOT NULL)");

$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$stmt = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempt_time > (NOW() - INTERVAL 15 MINUTE)");
$stmt->execute([$ip]);
$attempts = (int)$stmt->fetchColumn();

$initialView = 'login';

if ($attempts >= 5) {
    $error = 'Too many failed attempts. Please try again in 15 minutes.';
} else {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? 'login';

        if ($action === 'login') {
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if ($email === '' || $password === '') {
                $error = 'Email and password are required.';
            } else {
                try {
                    $user = User::getByEmail($email);
                    if (!$user || !password_verify($password, $user['password_hash'])) {
                        $db->prepare("INSERT INTO login_attempts (ip_address, attempt_time) VALUES (?, NOW())")->execute([$ip]);
                        $attempts++;
                        if ($attempts >= 5) {
                            $error = 'Too many failed attempts. Please try again in 15 minutes.';
                        } else {
                            $error = 'Invalid email or password.';
                        }
                    } else {
                        $db->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([$ip]);
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['name'] = $user['name'];
                        $_SESSION['email'] = $user['email'];
                        header('Location: events.php');
                        exit;
                    }
                } catch (Exception $e) {
                    $error = 'Login Error: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'signup') {
            $initialView = 'signup';
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? 'attendee';

            if (empty($name) || empty($email) || empty($password)) {
                $error = 'All fields are required.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Invalid email address.';
            } elseif (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters.';
            } elseif ($role === 'admin') {
                $error = 'Admin registration is not allowed directly.';
            } else {
                try {
                    if (User::emailExists($email)) {
                        $error = 'Email is already registered.';
                    } else {
                        $userId = User::create(['name' => $name, 'email' => $email, 'role' => $role, 'password' => $password]);
                        if ($userId) {
                            $success = 'Account created successfully! You can now sign in.';
                            $initialView = 'login';
                        } else {
                            $error = 'Failed to create account. Please try again.';
                        }
                    }
                } catch (Exception $e) {
                    $error = 'Signup Error: ' . $e->getMessage();
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EventFlow Pro · Welcome</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 0; font-family: 'Inter', system-ui, sans-serif; display: flex; height: 100vh; overflow: hidden; background: #fff; }
        .split-left { flex: 1; background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); position: relative; color: white; display: flex; flex-direction: column; justify-content: center; padding: 4rem; }
        .split-left::before { content: ""; position: absolute; inset: 0; background: url('https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=1600&q=80') center/cover; opacity: 0.15; mix-blend-mode: overlay; pointer-events: none;}
        .split-left h1 { font-size: 3.5rem; font-weight: 800; margin-bottom: 1rem; position: relative; z-index: 1; line-height: 1.1; }
        .split-left p { font-size: 1.25rem; opacity: 0.9; max-width: 450px; line-height: 1.6; position: relative; z-index: 1;}
        .split-right { width: 100%; max-width: 580px; display: flex; align-items: center; justify-content: center; padding: 2rem; background: #fff; overflow-y: auto; }
        .auth-container { width: 100%; max-width: 400px; }
        .auth-header { margin-bottom: 2rem; }
        .auth-header h2 { font-size: 2rem; font-weight: 800; color: #111827; margin: 0 0 0.5rem 0;}
        .auth-header p { color: #6b7280; margin: 0; font-size: 0.95rem; line-height: 1.5; }
        .role-tabs { display: flex; gap: 0; background: #f3f4f6; border-radius: 8px; padding: 4px; margin-bottom: 1.5rem; }
        .role-tab { flex: 1; text-align: center; padding: 10px 0; font-size: 0.875rem; font-weight: 600; color: #6b7280; cursor: pointer; border-radius: 6px; transition: all 0.2s;}
        .role-tab.active { background: #fff; color: #111827; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .form-group { margin-bottom: 1.25rem; position: relative; }
        .form-label { display: block; font-size: 0.875rem; font-weight: 600; color: #374151; margin-bottom: 0.5rem; }
        .form-input { width: 100%; padding: 0.75rem 1rem; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem; transition: border-color 0.2s, box-shadow 0.2s; color: #111827; }
        .form-input:focus { border-color: #4f46e5; outline: none; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); }
        .btn-submit { width: 100%; padding: 0.875rem; background: #4f46e5; color: white; border: none; border-radius: 8px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: background 0.2s; margin-top: 0.5rem; }
        .btn-submit:hover { background: #4338ca; }
        .sso-divider { display: flex; align-items: center; text-align: center; margin: 1.5rem 0; }
        .sso-divider::before, .sso-divider::after { content: ''; flex: 1; border-bottom: 1px solid #e5e7eb; }
        .sso-divider span { padding: 0 1rem; color: #6b7280; font-size: 0.875rem; font-weight: 500; }
        .btn-google { width: 100%; display: flex; align-items: center; justify-content: center; gap: 0.75rem; padding: 0.875rem; background: #fff; border: 1px solid #d1d5db; border-radius: 8px; font-size: 0.95rem; font-weight: 600; color: #374151; cursor: pointer; transition: background 0.2s; }
        .btn-google:hover { background: #f9fafb; }
        .auth-switch { text-align: center; margin-top: 1.75rem; font-size: 0.9rem; color: #6b7280; }
        .auth-switch a { color: #4f46e5; font-weight: 600; text-decoration: none; cursor: pointer; }
        .auth-switch a:hover { text-decoration: underline; }
        .alert-error { background: #fef2f2; color: #991b1b; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: 0.9rem; font-weight: 500; border: 1px solid #fecaca; }
        .alert-success { background: #ecfdf5; color: #065f46; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: 0.9rem; font-weight: 500; border: 1px solid #a7f3d0; }
        @media (max-width: 768px) {
            body { flex-direction: column; overflow: auto; height: auto; min-height: 100vh;}
            .split-left { padding: 3rem 2rem; flex: none; height: auto; text-align: center; }
            .split-left h1 { font-size: 2.5rem; margin: 0 auto 1rem; }
            .split-left p { margin: 0 auto; }
            .split-right { max-width: 100%; padding: 3rem 1.5rem; align-items: flex-start; justify-content: center; }
        }
    </style>
</head>
<body>
    <div class="split-left">
        <h1>EventFlow Pro</h1>
        <p>The ultimate platform for creating, managing, and discovering incredible events. Join our community today.</p>
    </div>
    
    <div class="split-right">
        <div class="auth-container">
            
            <?php if (!empty($error)): ?>
                <div class="alert-error" id="alertMsg"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if (!empty($success)): ?>
                <div class="alert-success" id="alertMsg"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <!-- LOGIN VIEW -->
            <div id="loginView" style="display: <?php echo $initialView === 'login' ? 'block' : 'none'; ?>;">
                <div class="auth-header">
                    <h2>Welcome back</h2>
                    <p>Enter your details to sign in to your account.</p>
                </div>

                <div class="role-tabs" id="roleTabsLogin">
                    <div class="role-tab active" data-role="admin">Admin</div>
                    <div class="role-tab" data-role="organizer">Organizer</div>
                    <div class="role-tab" data-role="attendee">Attendee</div>
                </div>

                <form method="POST" action="login.php">
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="role" id="roleInputLogin" value="admin">

                    <div class="form-group">
                        <label class="form-label" for="emailLogin">Email address</label>
                        <input class="form-input" type="email" id="emailLogin" name="email" placeholder="admin@example.com" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="passwordLogin">Password</label>
                        <input class="form-input" type="password" id="passwordLogin" name="password" placeholder="••••••••" required>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                        <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; color: #4B5563; cursor: pointer;">
                            <input type="checkbox" name="remember" style="accent-color: #4f46e5;"> Remember me
                        </label>
                        <a href="#" style="font-size: 0.875rem; color: #4f46e5; text-decoration: none; font-weight: 500;">Forgot password?</a>
                    </div>

                    <button type="submit" class="btn-submit">Sign In</button>
                </form>

                <div class="sso-divider"><span>or</span></div>
                <button type="button" class="btn-google">
                    <svg viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.16v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.16C1.43 8.55 1 10.22 1 12s.43 3.45 1.16 4.93l2.85-2.22.83-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.16 7.07l3.68 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>
                    Sign in with Google
                </button>
                
                <div class="auth-switch">
                    Don't have an account? <a onclick="toggleView('signup')">Sign up</a>
                </div>
            </div>

            <!-- SIGNUP VIEW -->
            <div id="signupView" style="display: <?php echo $initialView === 'signup' ? 'block' : 'none'; ?>;">
                <div class="auth-header">
                    <h2>Create an account</h2>
                    <p>Join EventFlow Pro and start managing events.</p>
                </div>

                <div class="role-tabs" id="roleTabsSignup">
                    <div class="role-tab active" data-role="attendee">Attendee</div>
                    <div class="role-tab" data-role="organizer">Organizer</div>
                </div>

                <form method="POST" action="login.php">
                    <input type="hidden" name="action" value="signup">
                    <input type="hidden" name="role" id="roleInputSignup" value="attendee">

                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input class="form-input" type="text" name="name" placeholder="John Doe" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="emailSignup">Email address</label>
                        <input class="form-input" type="email" id="emailSignup" name="email" placeholder="attendee@example.com" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="passwordSignup">Password</label>
                        <input class="form-input" type="password" id="passwordSignup" name="password" placeholder="Min 8 characters" required>
                    </div>

                    <button type="submit" class="btn-submit">Sign Up</button>
                </form>

                <div class="sso-divider"><span>or</span></div>
                <button type="button" class="btn-google">
                    <svg viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.16v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.16C1.43 8.55 1 10.22 1 12s.43 3.45 1.16 4.93l2.85-2.22.83-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.16 7.07l3.68 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>
                    Sign up with Google
                </button>
                
                <div class="auth-switch">
                    Already have an account? <a onclick="toggleView('login')">Sign in</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        const roleTabsLogin = document.querySelectorAll('#roleTabsLogin .role-tab');
        const roleInputLogin = document.getElementById('roleInputLogin');
        const emailLogin = document.getElementById('emailLogin');
        const placeholderByRole = {
            admin: 'admin@example.com',
            organizer: 'organizer@example.com',
            attendee: 'attendee@example.com'
        };

        roleTabsLogin.forEach(tab => {
            tab.addEventListener('click', () => {
                roleTabsLogin.forEach(x => x.classList.remove('active'));
                tab.classList.add('active');
                const role = tab.getAttribute('data-role');
                roleInputLogin.value = role;
                emailLogin.placeholder = placeholderByRole[role];
            });
        });

        const roleTabsSignup = document.querySelectorAll('#roleTabsSignup .role-tab');
        const roleInputSignup = document.getElementById('roleInputSignup');
        const emailSignup = document.getElementById('emailSignup');

        roleTabsSignup.forEach(tab => {
            tab.addEventListener('click', () => {
                roleTabsSignup.forEach(x => x.classList.remove('active'));
                tab.classList.add('active');
                const role = tab.getAttribute('data-role');
                roleInputSignup.value = role;
                emailSignup.placeholder = placeholderByRole[role];
            });
        });

        function toggleView(view) {
            document.getElementById('loginView').style.display = view === 'login' ? 'block' : 'none';
            document.getElementById('signupView').style.display = view === 'signup' ? 'block' : 'none';
            const alertMsg = document.getElementById('alertMsg');
            if (alertMsg) alertMsg.style.display = 'none';
        }
    </script>
</body>
</html>
