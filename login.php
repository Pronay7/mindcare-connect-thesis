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
$email = "";

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    
    // Validate inputs
    if (empty($email) || empty($password)) {
        $error = "Please enter both email and password.";
    } else {
        // Prepare SQL statement
        $stmt = $conn->prepare("SELECT id, email, password_hash, role, full_name, username, is_active FROM users WHERE email = ? AND role = ?");
        $stmt->bind_param("ss", $email, $role);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            
            // Verify password
            if (password_verify($password, $user['password_hash'])) {
                // Check if account is active
                if (!$user['is_active']) {
                    $error = "Your account has been deactivated. Please contact support.";
                } else {
                    // Check therapist verification if role is therapist
                    if ($role == 'therapist') {
                        $therapist_stmt = $conn->prepare("SELECT is_verified_by_admin FROM therapists WHERE user_id = ?");
                        $therapist_stmt->bind_param("i", $user['id']);
                        $therapist_stmt->execute();
                        $therapist_result = $therapist_stmt->get_result();
                        
                        if ($therapist_result->num_rows == 1) {
                            $therapist = $therapist_result->fetch_assoc();
                            if (!$therapist['is_verified_by_admin']) {
                                $error = "Your therapist account is pending admin verification. You'll be notified once verified.";
                            } else {
                                // Set session variables
                                $_SESSION['user_id'] = $user['id'];
                                $_SESSION['email'] = $user['email'];
                                $_SESSION['full_name'] = $user['full_name'];
                                $_SESSION['username'] = $user['username'];
                                $_SESSION['role'] = $user['role'];
                                
                                // Redirect to dashboard
                                header("Location: dashboard.php");
                                exit();
                            }
                        }
                        $therapist_stmt->close();
                    } else {
                        // Set session variables for patients/admins
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['role'] = $user['role'];
                        
                        // Redirect to dashboard
                        header("Location: dashboard.php");
                        exit();
                    }
                }
            } else {
                $error = "Invalid email or password.";
            }
        } else {
            $error = "Invalid email or password.";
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
    <title>Login - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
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
                <li><a href="signup.php?role=patient" class="btn btn-primary" style="padding: 0.5rem 1.5rem;">
                    <i class="fas fa-user-plus"></i> Sign Up
                </a></li>
                <li><a href="adminLogin.php" class="btn btn-accent" style="padding: 0.5rem 1.5rem;">
                    <i class="fas fa-lock"></i> Admin Login
                </a></li>
            </ul>
        </div>
    </nav>

    <!-- Login Form -->
    <div class="auth-container">
        <div class="auth-header">
            <h1>Welcome Back</h1>
            <p>Login to access your MindCare Connect account</p>
        </div>

        <?php if ($error): ?>
            <div class="error-message" id="errorMessage" style="display: block;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="loginForm">
            <div class="form-group">
                <label for="role">Login As *</label>
                <select id="role" name="role" required>
                    <option value="patient" <?php echo (isset($_POST['role']) && $_POST['role'] == 'patient') ? 'selected' : ''; ?>>Patient</option>
                    <option value="therapist" <?php echo (isset($_POST['role']) && $_POST['role'] == 'therapist') ? 'selected' : ''; ?>>Therapist</option>
                </select>
            </div>

            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
            </div>

            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required>
                <div style="text-align: right; margin-top: 5px;">
                    <a href="#" style="color: var(--primary-color); font-size: 0.9rem;">Forgot Password?</a>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                <i class="fas fa-sign-in-alt"></i> Login
            </button>

            <div style="text-align: center; margin: 1rem 0;">
                <span style="color: var(--gray-color);">Or login with:</span>
                <div style="display: flex; justify-content: center; gap: 1rem; margin-top: 0.5rem;">
                    <button type="button" class="btn btn-secondary" style="padding: 0.5rem 1rem;">
                        <i class="fab fa-google"></i> Google
                    </button>
                    <button type="button" class="btn btn-secondary" style="padding: 0.5rem 1rem;">
                        <i class="fab fa-microsoft"></i> Microsoft
                    </button>
                </div>
            </div>

            <p style="text-align: center; margin-top: 1rem;">
                Don't have an account? <a href="signup.php" style="color: var(--primary-color);">Sign up here</a>
            </p>
            
            <p style="text-align: center; font-size: 0.9rem; color: var(--gray-color); margin-top: 0.5rem;">
                Are you an administrator? <a href="adminLogin.php" style="color: var(--accent-color); font-weight: 600;">Click here for Admin Login</a>
            </p>
        </form>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-section">
                <h3>MindCare Connect</h3>
                <p>Secure, professional mental health services.</p>
            </div>
            
            <div class="footer-section">
                <h3>Security Notice</h3>
                <ul class="footer-links">
                    <li><a href="#">Privacy Policy</a></li>
                    <li><a href="#">Security Practices</a></li>
                    <li><a href="#">HIPAA Compliance</a></li>
                </ul>
            </div>
            
            <div class="footer-section">
                <h3>Need Help?</h3>
                <ul class="footer-links">
                    <li><a href="emergency.php">Emergency Resources</a></li>
                    <li><a href="#">Contact Support</a></li>
                    <li><a href="#">FAQs</a></li>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p>&copy; 2024 MindCare Connect. All rights reserved. | <strong>NOT FOR EMERGENCIES</strong></p>
        </div>
    </footer>

    <script>
        // Clear error message after 5 seconds
        setTimeout(() => {
            const errorMsg = document.getElementById('errorMessage');
            if (errorMsg) errorMsg.style.display = 'none';
        }, 5000);
        
        // Show/hide password
        const passwordInput = document.getElementById('password');
        const showPasswordBtn = document.createElement('button');
        showPasswordBtn.type = 'button';
        showPasswordBtn.innerHTML = '<i class="fas fa-eye"></i>';
        showPasswordBtn.style.cssText = 'position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--gray-color); cursor: pointer;';
        
        const passwordGroup = passwordInput.parentNode;
        passwordGroup.style.position = 'relative';
        passwordGroup.appendChild(showPasswordBtn);
        
        showPasswordBtn.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        });
        
        // Role change effect
        document.getElementById('role').addEventListener('change', function() {
            const role = this.value;
            const form = document.getElementById('loginForm');
            
            // Add visual feedback
            form.style.borderLeft = `4px solid ${role === 'therapist' ? 'var(--accent-color)' : 'var(--primary-color)'}`;
        });
        
        // Initialize border based on current role
        document.addEventListener('DOMContentLoaded', function() {
            const roleSelect = document.getElementById('role');
            const form = document.getElementById('loginForm');
            const role = roleSelect.value;
            form.style.borderLeft = `4px solid ${role === 'therapist' ? 'var(--accent-color)' : 'var(--primary-color)'}`;
            form.style.paddingLeft = '15px';
        });
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>