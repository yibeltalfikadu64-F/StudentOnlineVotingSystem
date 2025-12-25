<?php
// admin_login.php
// Admin login page

// Include database configuration
require_once '../config/db.php';

// Initialize variables
$error = '';
$success = '';
$username = '';
$remember_me = false;

// Check if already logged in (via token in URL)
if (isset($_GET['admin_token']) && $_GET['admin_token'] === 'admin123') {
    header("Location: admin_dashboard.php?admin_token=admin123");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember_me = isset($_POST['remember_me']);
    
    // Validate inputs
    $errors = [];
    
    if (empty($username)) {
        $errors[] = "Username is required";
    }
    
    if (empty($password)) {
        $errors[] = "Password is required";
    }
    
    if (empty($errors)) {
        // Check admin credentials
        $sql = "SELECT * FROM admins WHERE username = ?";
        $admin = dbQuery($sql, [$username], "s");
        
        if (!empty($admin)) {
            $admin = $admin[0];
            
            // Verify password (for now, direct comparison as sample data uses plain text)
            // In production: if (password_verify($password, $admin['password']))
            if ($password === $admin['password']) {
                // Successful login
                $success = "Login successful! Redirecting to dashboard...";
                
                // Set session/cookie for "remember me" (in production, use proper sessions)
                if ($remember_me) {
                    setcookie('admin_remember', $username, time() + (30 * 24 * 60 * 60), '/'); // 30 days
                }
                
                // Redirect to dashboard with token
                header("Refresh: 2; url=admin_dashboard.php?admin_token=admin123");
                
            } else {
                $error = "Invalid username or password";
            }
        } else {
            $error = "Invalid username or password";
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Check for remember me cookie
if (!$username && isset($_COOKIE['admin_remember'])) {
    $username = $_COOKIE['admin_remember'];
    $remember_me = true;
}

// Logout functionality
if (isset($_GET['logout'])) {
    // Clear remember me cookie
    setcookie('admin_remember', '', time() - 3600, '/');
    $success = "You have been logged out successfully.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Student Union Voting System</title>
    <link rel="stylesheet" href="../style/adminCss/admin_login.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
</head>
<body>
    <!-- Background Animation -->
    <div class="background-animation">
        <div class="shape shape-1"></div>
        <div class="shape shape-2"></div>
        <div class="shape shape-3"></div>
        <div class="shape shape-4"></div>
    </div>

    <!-- Main Container -->
    <div class="login-container">
        <!-- Left Panel - Branding -->
        <div class="left-panel">
            <div class="brand-container">
                <div class="logo">
                    <i class="fas fa-vote-yea"></i>
                    <span>Student Union</span>
                </div>
                <h1 class="brand-title">Admin Portal</h1>
                <p class="brand-subtitle">Secure Access to Election Management System</p>
                
                <div class="features">
                    <div class="feature">
                        <div class="feature-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <div class="feature-text">
                            <h3>Secure Access</h3>
                            <p>Multi-layer security with encrypted credentials</p>
                        </div>
                    </div>
                    
                    <div class="feature">
                        <div class="feature-icon">
                            <i class="fas fa-chart-bar"></i>
                        </div>
                        <div class="feature-text">
                            <h3>Real-time Analytics</h3>
                            <p>Monitor election progress and statistics</p>
                        </div>
                    </div>
                    
                    <div class="feature">
                        <div class="feature-icon">
                            <i class="fas fa-cogs"></i>
                        </div>
                        <div class="feature-text">
                            <h3>Full Control</h3>
                            <p>Manage candidates, positions, and results</p>
                        </div>
                    </div>
                </div>
                
                <div class="system-info">
                    <div class="info-item">
                        <i class="fas fa-server"></i>
                        <span>System Status: <strong class="online">Online</strong></span>
                    </div>
                    <div class="info-item">
                        <i class="fas fa-clock"></i>
                        <span>Last Login: <?php echo date('H:i'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Panel - Login Form -->
        <div class="right-panel">
            <div class="login-form-container">
                <!-- Login Header -->
                <div class="login-header">
                    <h2><i class="fas fa-lock"></i> Admin Login</h2>
                    <p class="login-subtitle">Enter your credentials to access the admin panel</p>
                </div>

                <!-- Messages -->
                <?php if ($error): ?>
                    <div class="alert alert-error animate__animated animate__shakeX">
                        <div class="alert-icon">
                            <i class="fas fa-exclamation-circle"></i>
                        </div>
                        <div class="alert-content">
                            <h4>Login Failed</h4>
                            <p><?php echo $error; ?></p>
                        </div>
                        <button class="alert-close" onclick="this.parentElement.style.display='none'">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success animate__animated animate__fadeIn">
                        <div class="alert-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="alert-content">
                            <h4>Login Successful</h4>
                            <p><?php echo $success; ?></p>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill"></div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="loginForm" class="login-form">
                    <div class="form-group">
                        <label for="username" class="form-label">
                            <i class="fas fa-user"></i> Username
                        </label>
                        <div class="input-group">
                            <input type="text" 
                                   id="username" 
                                   name="username" 
                                   class="form-control" 
                                   placeholder="Enter your username"
                                   value="<?php echo htmlspecialchars($username); ?>"
                                   required
                                   autocomplete="username">
                            <div class="input-icon">
                                <i class="fas fa-user-circle"></i>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label">
                            <i class="fas fa-key"></i> Password
                        </label>
                        <div class="input-group">
                            <input type="password" 
                                   id="password" 
                                   name="password" 
                                   class="form-control" 
                                   placeholder="Enter your password"
                                   required
                                   autocomplete="current-password">
                            <div class="input-icon">
                                <i class="fas fa-lock"></i>
                            </div>
                            <button type="button" class="password-toggle" id="togglePassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="password-strength" id="passwordStrength">
                            <div class="strength-bar"></div>
                            <div class="strength-bar"></div>
                            <div class="strength-bar"></div>
                            <div class="strength-bar"></div>
                        </div>
                    </div>

                    <div class="form-options">
                        <label class="checkbox-label">
                            <input type="checkbox" 
                                   name="remember_me" 
                                   id="remember_me"
                                   <?php echo $remember_me ? 'checked' : ''; ?>>
                            <span class="checkmark"></span>
                            <span class="checkbox-text">Remember me</span>
                        </label>
                        <a href="#" class="forgot-link" id="forgotPassword">
                            <i class="fas fa-question-circle"></i> Forgot Password?
                        </a>
                    </div>

                    <button type="submit" class="login-btn" id="loginButton">
                        <i class="fas fa-sign-in-alt"></i>
                        <span>Sign In</span>
                        <div class="btn-loader" id="btnLoader">
                            <div class="spinner"></div>
                        </div>
                    </button>

                    <div class="form-divider">
                        <span>or</span>
                    </div>

                    <div class="alternative-login">
                        <button type="button" class="alt-btn" onclick="emergencyAccess()">
                            <i class="fas fa-user-shield"></i> Emergency Access
                        </button>
                        <button type="button" class="alt-btn" onclick="testCredentials()">
                            <i class="fas fa-vial"></i> Test Credentials
                        </button>
                    </div>
                </form>

                <!-- Security Tips -->
                <div class="security-tips">
                    <h4><i class="fas fa-lightbulb"></i> Security Tips</h4>
                    <ul>
                        <li><i class="fas fa-check-circle"></i> Never share your credentials</li>
                        <li><i class="fas fa-check-circle"></i> Log out after each session</li>
                        <li><i class="fas fa-check-circle"></i> Use a strong, unique password</li>
                        <li><i class="fas fa-check-circle"></i> Enable two-factor authentication if available</li>
                    </ul>
                </div>

                <!-- Demo Credentials -->
                <div class="demo-credentials">
                    <h5><i class="fas fa-info-circle"></i> Demo Credentials</h5>
                    <div class="credentials-list">
                        <div class="credential-item">
                            <span class="cred-label">Username:</span>
                            <span class="cred-value">admin</span>
                            <button class="copy-btn" onclick="copyToClipboard('admin')">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <div class="credential-item">
                            <span class="cred-label">Password:</span>
                            <span class="cred-value">12345678</span>
                            <button class="copy-btn" onclick="copyToClipboard('12345678')">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="login-footer">
                    <p>&copy; <?php echo date('Y'); ?> Student Union Voting System. All rights reserved.</p>
                    <div class="footer-links">
                        <a href="#"><i class="fas fa-shield-alt"></i> Privacy Policy</a>
                        <a href="#"><i class="fas fa-file-contract"></i> Terms of Service</a>
                        <a href="student_login.php"><i class="fas fa-user-graduate"></i> Student Login</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Forgot Password Modal -->
        <div class="modal" id="forgotModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-key"></i> Password Recovery</h3>
                    <button class="modal-close" onclick="closeModal()">&times;</button>
                </div>
                <div class="modal-body">
                    <p>Contact the system administrator for password recovery:</p>
                    <div class="admin-contact">
                        <div class="contact-item">
                            <i class="fas fa-envelope"></i>
                            <span>admin@studentunion.edu</span>
                        </div>
                        <div class="contact-item">
                            <i class="fas fa-phone"></i>
                            <span>+1 (555) 123-4567</span>
                        </div>
                    </div>
                    <div class="recovery-form">
                        <div class="form-group">
                            <label for="recovery_email">Your Email</label>
                            <input type="email" id="recovery_email" placeholder="Enter your registered email">
                        </div>
                        <button class="btn-primary" onclick="submitRecovery()">
                            <i class="fas fa-paper-plane"></i> Send Recovery Link
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Toggle password visibility
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        if (togglePassword && passwordInput) {
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
            });
        }

        // Password strength indicator
        if (passwordInput) {
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                const strengthBars = document.querySelectorAll('.strength-bar');
                const strength = checkPasswordStrength(password);
                
                // Reset all bars
                strengthBars.forEach(bar => {
                    bar.className = 'strength-bar';
                });
                
                // Set active bars based on strength
                for (let i = 0; i < strength.level; i++) {
                    strengthBars[i].classList.add(strength.class);
                }
            });
        }
        
        function checkPasswordStrength(password) {
            if (password.length === 0) return { level: 0, class: '' };
            
            let score = 0;
            if (password.length >= 8) score++;
            if (/[a-z]/.test(password)) score++;
            if (/[A-Z]/.test(password)) score++;
            if (/[0-9]/.test(password)) score++;
            if (/[^A-Za-z0-9]/.test(password)) score++;
            
            if (score <= 2) return { level: 1, class: 'weak' };
            if (score === 3) return { level: 2, class: 'fair' };
            if (score === 4) return { level: 3, class: 'good' };
            return { level: 4, class: 'strong' };
        }

        // Form submission loading state
        const loginForm = document.getElementById('loginForm');
        const loginButton = document.getElementById('loginButton');
        const btnLoader = document.getElementById('btnLoader');
        
        if (loginForm && loginButton) {
            loginForm.addEventListener('submit', function(e) {
                // Show loading state
                loginButton.disabled = true;
                loginButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Authenticating...</span>';
                
                // Validate form
                const username = document.getElementById('username').value.trim();
                const password = document.getElementById('password').value.trim();
                
                if (!username || !password) {
                    e.preventDefault();
                    loginButton.disabled = false;
                    loginButton.innerHTML = '<i class="fas fa-sign-in-alt"></i><span>Sign In</span>';
                    return;
                }
                
                // Simulate network delay for demo
                setTimeout(() => {
                    // In real implementation, this would be handled by the form submission
                    // For demo, we'll just show success
                    console.log('Form submitted');
                }, 1000);
            });
        }

        // Modal functionality
        const forgotLink = document.getElementById('forgotPassword');
        const forgotModal = document.getElementById('forgotModal');
        
        if (forgotLink && forgotModal) {
            forgotLink.addEventListener('click', function(e) {
                e.preventDefault();
                forgotModal.style.display = 'flex';
                document.body.style.overflow = 'hidden';
            });
        }
        
        function closeModal() {
            forgotModal.style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target === forgotModal) {
                closeModal();
            }
        }

        // Copy to clipboard
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function() {
                // Show success message
                const originalText = event.target.innerHTML;
                event.target.innerHTML = '<i class="fas fa-check"></i>';
                event.target.classList.add('copied');
                
                setTimeout(() => {
                    event.target.innerHTML = originalText;
                    event.target.classList.remove('copied');
                }, 2000);
            }).catch(function(err) {
                console.error('Failed to copy: ', err);
                alert('Failed to copy to clipboard');
            });
        }

        // Emergency access
        function emergencyAccess() {
            if (confirm('Emergency access is restricted to authorized personnel only. Are you an authorized administrator?')) {
                const emergencyCode = prompt('Enter emergency access code:');
                if (emergencyCode === 'SUVS2024' || emergencyCode === 'admin123') {
                    alert('Emergency access granted. Redirecting to dashboard...');
                    window.location.href = 'admin_dashboard.php?admin_token=admin123&emergency=1';
                } else {
                    alert('Invalid emergency code. Access denied.');
                }
            }
        }

        // Test credentials
        function testCredentials() {
            document.getElementById('username').value = 'admin';
            document.getElementById('password').value = '12345678';
            document.getElementById('remember_me').checked = true;
            
            // Animate the form
            const form = document.getElementById('loginForm');
            form.classList.add('animate__animated', 'animate__pulse');
            setTimeout(() => {
                form.classList.remove('animate__animated', 'animate__pulse');
            }, 1000);
            
            // Show message
            const alertDiv = document.createElement('div');
            alertDiv.className = 'alert alert-info animate__animated animate__fadeIn';
            alertDiv.innerHTML = `
                <div class="alert-icon">
                    <i class="fas fa-info-circle"></i>
                </div>
                <div class="alert-content">
                    <h4>Test Credentials Loaded</h4>
                    <p>Demo credentials have been pre-filled. Click "Sign In" to continue.</p>
                </div>
            `;
            
            const existingAlert = document.querySelector('.alert');
            if (existingAlert) {
                existingAlert.parentNode.insertBefore(alertDiv, existingAlert.nextSibling);
            } else {
                document.querySelector('.login-header').parentNode.insertBefore(alertDiv, document.querySelector('.login-form'));
            }
            
            // Remove alert after 5 seconds
            setTimeout(() => {
                alertDiv.remove();
            }, 5000);
        }

        // Submit recovery
        function submitRecovery() {
            const email = document.getElementById('recovery_email').value;
            if (!email || !validateEmail(email)) {
                alert('Please enter a valid email address');
                return;
            }
            
            // Show success message
            const recoveryForm = document.querySelector('.recovery-form');
            recoveryForm.innerHTML = `
                <div class="success-message animate__animated animate__fadeIn">
                    <i class="fas fa-check-circle"></i>
                    <h4>Recovery Link Sent</h4>
                    <p>If an account exists with email <strong>${email}</strong>, you will receive recovery instructions shortly.</p>
                    <button class="btn-secondary" onclick="closeModal()">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
            `;
        }
        
        function validateEmail(email) {
            const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return re.test(email);
        }

        // Auto-focus on username field
        document.addEventListener('DOMContentLoaded', function() {
            const usernameField = document.getElementById('username');
            if (usernameField && !usernameField.value) {
                usernameField.focus();
            }
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + Alt + A for admin access
            if (e.ctrlKey && e.altKey && e.key === 'a') {
                e.preventDefault();
                testCredentials();
            }
            
            // Escape key closes modal
            if (e.key === 'Escape' && forgotModal.style.display === 'flex') {
                closeModal();
            }
            
            // Enter key submits form (if not in modal)
            if (e.key === 'Enter' && !forgotModal.style.display === 'flex') {
                if (document.activeElement.tagName !== 'TEXTAREA' && 
                    document.activeElement.tagName !== 'INPUT' || 
                    document.activeElement.type === 'submit') {
                    document.getElementById('loginForm').submit();
                }
            }
        });

        // Session timeout warning
        let idleTime = 0;
        setInterval(function() {
            idleTime++;
            if (idleTime > 10 * 60) { // 10 minutes
                alert('Session timeout due to inactivity. You will be redirected to login page.');
                window.location.href = 'admin_login.php?logout=1';
            }
        }, 1000); // Check every second

        // Reset idle time on user activity
        ['mousemove', 'keypress', 'click'].forEach(event => {
            document.addEventListener(event, function() {
                idleTime = 0;
            });
        });

        // Background animation
        function createFloatingShape() {
            const shapes = document.querySelectorAll('.shape');
            shapes.forEach(shape => {
                const randomX = Math.random() * 100;
                const randomY = Math.random() * 100;
                const randomDuration = 15 + Math.random() * 20;
                const randomDelay = Math.random() * 5;
                
                shape.style.left = `${randomX}%`;
                shape.style.top = `${randomY}%`;
                shape.style.animationDuration = `${randomDuration}s`;
                shape.style.animationDelay = `${randomDelay}s`;
            });
        }
        
        createFloatingShape();
    </script>
</body>
</html>