<?php

session_start();

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = "";
$error = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    if (empty($full_name) || empty($email) || empty($username) || empty($password)) {
        $error = "All fields are required.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($password) < 12) {
        $error = "Super Admin password must be at least 12 characters long.";
    } else {
        // Check if email already exists
        $check_email = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check_email->bind_param("s", $email);
        $check_email->execute();
        $check_email->store_result();
        
        if ($check_email->num_rows > 0) {
            $error = "Email already exists.";
        } else {
            // Check if username already exists
            $check_username = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $check_username->bind_param("s", $username);
            $check_username->execute();
            $check_username->store_result();
            
            if ($check_username->num_rows > 0) {
                $error = "Username already exists.";
            } else {
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Hash password
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    
                    // Insert into users table
                    $user_stmt = $conn->prepare("INSERT INTO users (email, password_hash, role, full_name, username, is_verified, is_active) VALUES (?, ?, 'admin', ?, ?, 1, 1)");
                    $user_stmt->bind_param("ssss", $email, $password_hash, $full_name, $username);
                    
                    if ($user_stmt->execute()) {
                        $user_id = $user_stmt->insert_id;
                        
                        // Insert into admins table as Super Admin
                        $admin_stmt = $conn->prepare("INSERT INTO admins (user_id, admin_role, permissions, status) VALUES (?, 'super_admin', 'all', 'active')");
                        $admin_stmt->bind_param("i", $user_id);
                        
                        if ($admin_stmt->execute()) {
                            $admin_id = $admin_stmt->insert_id;
                            
                            // Log the creation
                            $ip_address = $_SERVER['REMOTE_ADDR'];
                            $user_agent = $_SERVER['HTTP_USER_AGENT'];
                            $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description, ip_address, user_agent) VALUES (?, 'system', 'Initial Super Admin account created', ?, ?)");
                            $log_stmt->bind_param("iss", $admin_id, $ip_address, $user_agent);
                            $log_stmt->execute();
                            
                            $conn->commit();
                            $message = "Super Admin account created successfully! Please delete this file immediately.";
                        } else {
                            throw new Exception("Error creating admin record.");
                        }
                    } else {
                        throw new Exception("Error creating user account.");
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Error: " . $e->getMessage();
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
    <title>Create Super Admin - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .super-admin-container {
            max-width: 600px;
            margin: 4rem auto;
            padding: 2rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
            border: 3px solid var(--danger-color);
        }
        
        .security-alert {
            background-color: #fff3cd;
            border: 2px solid #ffeaa7;
            color: #856404;
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-bottom: 1.5rem;
        }
        
        .password-strength {
            margin-top: 0.5rem;
            font-size: 0.9rem;
        }
        
        .strength-weak { color: var(--danger-color); }
        .strength-medium { color: var(--warning-color); }
        .strength-strong { color: var(--success-color); }
    </style>
</head>
<body>
    <div class="super-admin-container">
        <div style="text-align: center; margin-bottom: 2rem;">
            <i class="fas fa-user-shield" style="font-size: 4rem; color: var(--danger-color); margin-bottom: 1rem;"></i>
            <h1 style="color: var(--danger-color);">Create Super Admin Account</h1>
            <p style="color: var(--gray-color);">Initial setup for MindCare Connect Administration</p>
        </div>
        
        <div class="security-alert">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>SECURITY WARNING:</strong> This file should only be used once to create the initial Super Admin. 
            Delete or move this file after setup completion.
        </div>
        
        <?php if ($error): ?>
            <div class="error-message" style="display: block; margin-bottom: 1rem;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($message): ?>
            <div class="success-message" style="display: block; margin-bottom: 1rem;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="superAdminForm">
            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" required>
            </div>
            
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" required>
            </div>
            
            <div class="form-group">
                <label for="username">Username *</label>
                <input type="text" id="username" name="username" required>
            </div>
            
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required minlength="12">
                <div class="password-strength" id="passwordStrength">
                    Password strength: <span id="strengthText">None</span>
                </div>
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm Password *</label>
                <input type="password" id="confirm_password" name="confirm_password" required minlength="12">
            </div>
            
            <div class="form-check" style="margin-bottom: 1.5rem;">
                <input type="checkbox" id="acknowledge" name="acknowledge" required>
                <label for="acknowledge">
                    I acknowledge that I am creating the <strong>Master Administrator</strong> account with full system access.
                </label>
            </div>
            
            <button type="submit" class="btn btn-danger" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                <i class="fas fa-user-shield"></i> Create Super Admin Account
            </button>
        </form>
    </div>

    <script>
        // Password strength checker
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const strengthText = document.getElementById('strengthText');
            const strengthDiv = document.getElementById('passwordStrength');
            
            let strength = 0;
            
            // Length check
            if (password.length >= 12) strength += 2;
            else if (password.length >= 8) strength += 1;
            
            // Character type checks
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            // Determine strength
            let text = '';
            let color = '';
            let className = '';
            
            if (strength <= 2) {
                text = 'Weak';
                color = 'var(--danger-color)';
                className = 'strength-weak';
            } else if (strength <= 4) {
                text = 'Medium';
                color = 'var(--warning-color)';
                className = 'strength-medium';
            } else {
                text = 'Strong';
                color = 'var(--success-color)';
                className = 'strength-strong';
            }
            
            strengthText.textContent = text;
            strengthText.style.color = color;
            strengthDiv.className = 'password-strength ' + className;
        });
        
        // Password confirmation check
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && password !== confirmPassword) {
                this.style.borderColor = 'var(--danger-color)';
                this.style.boxShadow = '0 0 0 3px rgba(220, 53, 69, 0.2)';
            } else {
                this.style.borderColor = '';
                this.style.boxShadow = '';
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>