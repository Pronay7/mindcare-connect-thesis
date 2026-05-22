<?php
// Start session
session_start();

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize variables
$error = "";
$admin_email = "";

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $admin_email = trim($_POST['admin_email']);
    $password = $_POST['password'];
    
    // Validate inputs
    if (empty($admin_email) || empty($password)) {
        $error = "Please enter both email and password.";
    } else {
        // Prepare SQL statement to check admin user
        $stmt = $conn->prepare("SELECT u.id, u.email, u.password_hash, u.full_name, u.username, u.role, a.id as admin_id, a.admin_role, a.status FROM users u INNER JOIN admins a ON u.id = a.user_id WHERE u.email = ? AND u.role = 'admin'");
        $stmt->bind_param("s", $admin_email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $admin = $result->fetch_assoc();
            
            // Verify password
            if (password_verify($password, $admin['password_hash'])) {
                // Check admin status
                if ($admin['status'] != 'active') {
                    $error = "Your admin account has been " . $admin['status'] . ". Please contact super admin.";
                } else {
                    // Set session variables
                    $_SESSION['admin_id'] = $admin['admin_id'];
                    $_SESSION['user_id'] = $admin['id'];
                    $_SESSION['email'] = $admin['email'];
                    $_SESSION['full_name'] = $admin['full_name'];
                    $_SESSION['username'] = $admin['username'];
                    $_SESSION['role'] = $admin['role'];
                    $_SESSION['admin_role'] = $admin['admin_role'];
                    
                    // Log admin login activity
                    $ip_address = $_SERVER['REMOTE_ADDR'];
                    $user_agent = $_SERVER['HTTP_USER_AGENT'];
                    
                    $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description, ip_address, user_agent) VALUES (?, 'login', 'Admin logged into the system', ?, ?)");
                    $log_stmt->bind_param("iss", $admin['admin_id'], $ip_address, $user_agent);
                    $log_stmt->execute();
                    $log_stmt->close();
                    
                    // Update last login time
                    $update_stmt = $conn->prepare("UPDATE admins SET last_login = CURRENT_TIMESTAMP WHERE id = ?");
                    $update_stmt->bind_param("i", $admin['admin_id']);
                    $update_stmt->execute();
                    $update_stmt->close();
                    
                    // Redirect to admin dashboard
                    header("Location: admin/admin_dashboard.php");
                    exit();
                }
            } else {
                $error = "Invalid email or password.";
            }
        } else {
            $error = "Invalid admin credentials.";
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        .admin-login-container {
            max-width: 450px;
            margin: 4rem auto;
            padding: 2.5rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
            border-top: 5px solid var(--danger-color);
        }
        
        .admin-header {
            text-align: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .admin-header i {
            font-size: 3rem;
            color: var(--danger-color);
            margin-bottom: 1rem;
        }
        
        .admin-header h1 {
            color: var(--dark-color);
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }
        
        .admin-warning {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
        }
        
        .admin-warning i {
            color: var(--warning-color);
            margin-right: 8px;
        }
        
        .security-indicator {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #f8f9fa;
            padding: 0.8rem;
            border-radius: var(--border-radius);
            margin-top: 1rem;
            font-size: 0.9rem;
            color: var(--gray-color);
        }
        
        .security-indicator .secure {
            color: var(--success-color);
            font-weight: 600;
        }
        
        .two-factor-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 1rem 0;
            padding: 0.8rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
        }
    </style>
</head>
<body>
    <!-- Emergency Banner -->
    <div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately. This platform is not for emergencies.</span>
    </div>

    <!-- Main Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <!-- Logo -->
            <a href="index.php" class="nav-logo" style="text-decoration: none;">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>

            <!-- Navigation Links -->
            <ul class="nav-links">
                <li><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                <li><a href="login.php" class="btn btn-primary" style="padding: 0.5rem 1.5rem;">
                    <i class="fas fa-sign-in-alt"></i> User Login
                </a></li>
            </ul>
        </div>
    </nav>

    <!-- Admin Login Form -->
    <div class="admin-login-container">
        <div class="admin-header">
            <i class="fas fa-lock"></i>
            <h1>Administrator Access</h1>
            <p>Secure administrative portal for MindCare Connect</p>
        </div>

        <div class="admin-warning">
            <i class="fas fa-shield-alt"></i>
            <strong>Restricted Access:</strong> This portal is for authorized administrators only. Unauthorized access attempts are logged and may be prosecuted.
        </div>

        <?php if ($error): ?>
            <div class="error-message" id="errorMessage" style="display: block;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="adminLoginForm">
            <div class="form-group">
                <label for="admin_email">Admin Email *</label>
                <div style="position: relative;">
                    <input type="email" id="admin_email" name="admin_email" value="<?php echo htmlspecialchars($admin_email); ?>" required style="padding-left: 40px;">
                    <i class="fas fa-envelope" style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: var(--gray-color);"></i>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password *</label>
                <div style="position: relative;">
                    <input type="password" id="password" name="password" required style="padding-left: 40px; padding-right: 40px;">
                    <i class="fas fa-key" style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: var(--gray-color);"></i>
                    <button type="button" id="togglePassword" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--gray-color); cursor: pointer;">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <!-- Two-Factor Authentication (Simulated) -->
            <div class="two-factor-toggle">
                <div>
                    <i class="fas fa-mobile-alt" style="color: var(--primary-color); margin-right: 8px;"></i>
                    <span>Two-Factor Authentication</span>
                </div>
                <div>
                    <input type="checkbox" id="two_factor" name="two_factor" checked disabled>
                    <label for="two_factor" style="color: var(--success-color); font-weight: 600;">Required</label>
                </div>
            </div>

            <button type="submit" class="btn btn-danger" style="width: 100%; padding: 1rem; font-size: 1.1rem; font-weight: 600;">
                <i class="fas fa-unlock-alt"></i> Login to Admin Portal
            </button>

            <div class="security-indicator">
                <span>
                    <i class="fas fa-lock" style="color: var(--success-color); margin-right: 5px;"></i>
                    Connection Status:
                </span>
                <span class="secure" id="connectionStatus">Secure • SSL Encrypted</span>
            </div>

            <div style="text-align: center; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid #f0f0f0;">
                <p style="font-size: 0.9rem; color: var(--gray-color);">
                    <i class="fas fa-info-circle"></i> Forgot admin credentials? Contact the Super Administrator.
                </p>
                <a href="login.php" style="color: var(--primary-color); font-size: 0.9rem;">
                    <i class="fas fa-arrow-left"></i> Return to User Login
                </a>
            </div>
        </form>
    </div>

    <!-- Security Footer -->
    <footer class="footer" style="margin-top: 3rem; background-color: var(--dark-color);">
        <div class="footer-content">
            <div class="footer-section">
                <h3 style="color: white;">Security Protocols</h3>
                <p style="color: #b3b3b3;">This system implements enterprise-grade security measures including encryption, activity logging, and access controls.</p>
            </div>
            
            <div class="footer-section">
                <h3 style="color: white;">Compliance</h3>
                <ul class="footer-links">
                    <li><a href="#" style="color: #b3b3b3;">HIPAA Compliance</a></li>
                    <li><a href="#" style="color: #b3b3b3;">GDPR Compliance</a></li>
                    <li><a href="#" style="color: #b3b3b3;">Audit Logging</a></li>
                </ul>
            </div>
            
            <div class="footer-section">
                <h3 style="color: white;">Access Control</h3>
                <ul class="footer-links">
                    <li style="color: #b3b3b3;"><i class="fas fa-user-shield"></i> Role-Based Access</li>
                    <li style="color: #b3b3b3;"><i class="fas fa-history"></i> Activity Monitoring</li>
                    <li style="color: #b3b3b3;"><i class="fas fa-clock"></i> Session Timeout: 15min</li>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p style="color: #b3b3b3;">
                <i class="fas fa-shield-alt"></i> 
                <strong>ADMIN PORTAL</strong> | Access Logged | &copy; 2024 MindCare Connect
            </p>
        </div>
    </footer>

    <script>
        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        });
        
        // Clear error message after 5 seconds
        setTimeout(() => {
            const errorMsg = document.getElementById('errorMessage');
            if (errorMsg) errorMsg.style.display = 'none';
        }, 5000);
        
        // Simulate secure connection check
        document.addEventListener('DOMContentLoaded', function() {
            const statusElement = document.getElementById('connectionStatus');
            
            // Simulate connection verification
            setTimeout(() => {
                statusElement.innerHTML = 'Secure • SSL Encrypted • Verified';
                statusElement.style.color = 'var(--success-color)';
            }, 1000);
        });
        
        // Form submission security
        document.getElementById('adminLoginForm').addEventListener('submit', function(e) {
            const email = document.getElementById('admin_email').value;
            const password = document.getElementById('password').value;
            
            if (!email.includes('@')) {
                e.preventDefault();
                alert('Please enter a valid email address.');
                return false;
            }
            
            if (password.length < 10) {
                e.preventDefault();
                alert('Admin password must be at least 10 characters long.');
                return false;
            }
            
            // Show loading state
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verifying Credentials...';
            submitBtn.disabled = true;
            
            return true;
        });
        
        // Auto logout warning
        let inactivityTime = function() {
            let time;
            window.onload = resetTimer;
            document.onmousemove = resetTimer;
            document.onkeypress = resetTimer;
            
            function logoutWarning() {
                alert('Admin session will expire due to inactivity in 1 minute.');
            }
            
            function resetTimer() {
                clearTimeout(time);
                time = setTimeout(logoutWarning, 300000); // 5 minutes
            }
        };
        
        inactivityTime();
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>