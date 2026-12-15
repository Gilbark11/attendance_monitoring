<?php
/**
 * Login Page
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/config/app.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if (hasRole('admin')) {
        redirect(BASE_URL . 'modules/admin/dashboard.php');
    } else {
        redirect(BASE_URL . 'modules/student/dashboard.php');
    }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $studentId = sanitize($_POST['student_id'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($studentId) || empty($password)) {
            $error = 'Please enter both Student ID and password.';
        } else {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM users WHERE student_id = ?");
            $stmt->execute([$studentId]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                if ($user['status'] !== 'active') {
                    $error = 'Your account is not active. Please contact the administrator.';
                } else {
                    // Regenerate session ID for security
                    session_regenerate_id(true);
                    
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['student_id'] = $user['student_id'];
                    $_SESSION['name'] = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['password_changed'] = (bool)$user['password_changed'];
                    
                    // Update last login
                    $stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                    $stmt->execute([$user['id']]);
                    
                    logActivity('login', "User logged in");
                    
                    // Redirect based on role and password change requirement
                    if ($user['role'] === 'admin') {
                        redirect(BASE_URL . 'modules/admin/dashboard.php');
                    } elseif (!$user['password_changed']) {
                        redirect(BASE_URL . 'change_password.php?first_login=1');
                    } else {
                        redirect(BASE_URL . 'modules/student/dashboard.php');
                    }
                }
            } else {
                $error = 'Invalid Student ID or password.';
                logActivity('failed_login', "Failed login attempt for student_id: $studentId");
            }
        }
    }
}

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>css/style.css" rel="stylesheet">
</head>
<body class="login-page">
    <div class="container">
        <div class="row justify-content-center align-items-center min-vh-100">
            <div class="col-md-6 col-lg-4">
                <div class="card shadow-lg border-0">
                    <div class="card-body p-5">
                        <div class="text-center mb-4">
                            <div class="login-icon mb-3">
                                <i class="bi bi-qr-code-scan fs-1 text-primary"></i>
                            </div>
                            <h3 class="fw-bold text-dark"><?php echo APP_NAME; ?></h3>
                            <p class="text-muted">Sign in to your account</p>
                        </div>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="bi bi-check-circle-fill me-2"></i><?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" novalidate>
                            <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                            
                            <div class="mb-3">
                                <label for="student_id" class="form-label fw-medium">Student ID / Admin ID</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                                    <input type="text" class="form-control" id="student_id" name="student_id" 
                                           placeholder="Enter your ID" required autocomplete="username" 
                                           value="<?php echo htmlspecialchars($_POST['student_id'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label for="password" class="form-label fw-medium">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" 
                                           placeholder="Enter your password" required autocomplete="current-password">
                                    <button class="btn btn-outline-secondary toggle-password" type="button" 
                                            data-target="password" aria-label="Toggle password visibility">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
                                </button>
                            </div>
                        </form>
                        
                        <div class="text-center mt-4">
                            <small class="text-muted">
                                <strong>Demo Credentials:</strong><br>
                                Admin: ADMIN001 / admin123<br>
                                Student: 2023-0001 / student123
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo ASSETS_URL; ?>js/login.js"></script>
    <script>
    // Theme loading for login page
    function applyTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
    }
    const savedTheme = localStorage.getItem('theme') || 'blue';
    applyTheme(savedTheme);
    </script>
</body>
</html>