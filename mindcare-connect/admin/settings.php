<?php
session_start();

// Check if user is logged in as admin
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../adminLogin.php");
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get admin details
$admin_id = $_SESSION['admin_id'];
$message = "";
$error = "";

// Get current admin data
$query = $conn->prepare("
    SELECT a.*, u.full_name, u.email, u.username, u.phone 
    FROM admins a 
    JOIN users u ON a.user_id = u.id 
    WHERE a.id = ?
");
$query->bind_param("i", $admin_id);
$query->execute();
$result = $query->get_result();
$admin = $result->fetch_assoc();
$query->close();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_profile':
            $full_name = trim($_POST['full_name']);
            $email = trim($_POST['email']);
            $username = trim($_POST['username']);
            $phone = trim($_POST['phone']);
            
            // Check if email already exists (if changed)
            if ($email != $admin['email']) {
                $check_email = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != (SELECT user_id FROM admins WHERE id = ?)");
                $check_email->bind_param("si", $email, $admin_id);
                $check_email->execute();
                $check_email->store_result();
                
                if ($check_email->num_rows > 0) {
                    $error = "Email already exists.";
                }
            }
            
            // Check if username already exists (if changed)
            if ($username != $admin['username']) {
                $check_username = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != (SELECT user_id FROM admins WHERE id = ?)");
                $check_username->bind_param("si", $username, $admin_id);
                $check_username->execute();
                $check_username->store_result();
                
                if ($check_username->num_rows > 0) {
                    $error = "Username already exists.";
                }
            }
            
            if (empty($error)) {
                $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, username = ?, phone = ? WHERE id = (SELECT user_id FROM admins WHERE id = ?)");
                $stmt->bind_param("ssssi", $full_name, $email, $username, $phone, $admin_id);
                
                if ($stmt->execute()) {
                    // Update session
                    $_SESSION['full_name'] = $full_name;
                    $_SESSION['email'] = $email;
                    $_SESSION['username'] = $username;
                    
                    // Log the update
                    $description = "Updated admin profile information";
                    $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'settings', ?)");
                    $log_stmt->bind_param("is", $admin_id, $description);
                    $log_stmt->execute();
                    
                    $message = "Profile updated successfully!";
                    
                    // Refresh admin data
                    $query = $conn->prepare("SELECT u.full_name, u.email, u.username, u.phone FROM admins a JOIN users u ON a.user_id = u.id WHERE a.id = ?");
                    $query->bind_param("i", $admin_id);
                    $query->execute();
                    $result = $query->get_result();
                    $admin = array_merge($admin, $result->fetch_assoc());
                    $query->close();
                } else {
                    $error = "Error updating profile.";
                }
            }
            break;
            
        case 'change_password':
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            // Verify current password
            $check_stmt = $conn->prepare("SELECT u.password_hash FROM admins a JOIN users u ON a.user_id = u.id WHERE a.id = ?");
            $check_stmt->bind_param("i", $admin_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            $check_data = $check_result->fetch_assoc();
            
            if (!password_verify($current_password, $check_data['password_hash'])) {
                $error = "Current password is incorrect.";
            } elseif ($new_password !== $confirm_password) {
                $error = "New passwords do not match.";
            } elseif (strlen($new_password) < 10) {
                $error = "New password must be at least 10 characters long.";
            } else {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = (SELECT user_id FROM admins WHERE id = ?)");
                $stmt->bind_param("si", $password_hash, $admin_id);
                
                if ($stmt->execute()) {
                    // Log the password change
                    $description = "Changed admin password";
                    $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'security', ?)");
                    $log_stmt->bind_param("is", $admin_id, $description);
                    $log_stmt->execute();
                    
                    $message = "Password changed successfully!";
                } else {
                    $error = "Error changing password.";
                }
            }
            break;
            
        case 'update_preferences':
            $theme = $_POST['theme'] ?? 'light';
            $notifications = isset($_POST['notifications']) ? 1 : 0;
            $email_alerts = isset($_POST['email_alerts']) ? 1 : 0;
            
            // Store preferences in session or database
            $_SESSION['admin_preferences'] = [
                'theme' => $theme,
                'notifications' => $notifications,
                'email_alerts' => $email_alerts
            ];
            
            $message = "Preferences updated successfully!";
            break;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Settings - MindCare Connect</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        .admin-container {
            margin-left: 250px;
            padding: 1rem;
        }
        
        .admin-header {
            background: white;
            padding: 1rem 1.5rem;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 1.5rem;
        }
        
        .settings-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }
        
        .settings-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 1.5rem;
        }
        
        .settings-card h2 {
            color: var(--secondary-color);
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .security-notice {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: var(--border-radius);
            padding: 1rem;
            margin-top: 1rem;
            color: #856404;
        }
        
        .preferences-grid {
            display: grid;
            gap: 1rem;
        }
        
        .preference-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
        }
        
        .switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 34px;
        }
        
        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }
        
        .slider:before {
            position: absolute;
            content: "";
            height: 26px;
            width: 26px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .slider {
            background-color: var(--success-color);
        }
        
        input:checked + .slider:before {
            transform: translateX(26px);
        }
        
        .system-info {
            grid-column: 1 / -1;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .info-item {
            padding: 1rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
        }
        
        .info-label {
            font-size: 0.9rem;
            color: var(--gray-color);
            margin-bottom: 0.25rem;
        }
        
        .info-value {
            font-weight: 600;
            color: var(--secondary-color);
        }
    </style>
</head>
<body>
    <!-- Include Admin Sidebar -->
    <?php include 'admin_sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="admin-container">
        <!-- Header -->
        <div class="admin-header">
            <h1 style="color: var(--secondary-color); margin-bottom: 0.25rem;">
                <i class="fas fa-cog"></i> Admin Settings
            </h1>
            <p style="color: var(--gray-color);">
                Manage your account preferences and security settings
            </p>
        </div>
        
        <!-- Messages -->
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
        
        <!-- Settings Grid -->
        <div class="settings-container">
            <!-- Profile Settings -->
            <div class="settings-card">
                <h2><i class="fas fa-user"></i> Profile Information</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($admin['full_name']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($admin['username']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>">
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Profile
                    </button>
                </form>
            </div>
            
            <!-- Password Change -->
            <div class="settings-card">
                <h2><i class="fas fa-key"></i> Change Password</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <input type="password" id="new_password" name="new_password" required minlength="10">
                        <small style="color: var(--gray-color);">Minimum 10 characters</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="10">
                    </div>
                    
                    <div class="security-notice">
                        <i class="fas fa-shield-alt"></i>
                        <strong>Security Tip:</strong> Use a strong, unique password and change it regularly.
                    </div>
                    
                    <button type="submit" class="btn btn-primary" style="margin-top: 1rem;">
                        <i class="fas fa-sync-alt"></i> Change Password
                    </button>
                </form>
            </div>
            
            <!-- Preferences -->
            <div class="settings-card">
                <h2><i class="fas fa-sliders-h"></i> Preferences</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_preferences">
                    
                    <div class="preferences-grid">
                        <div class="preference-item">
                            <div>
                                <strong>Theme</strong>
                                <p style="font-size: 0.9rem; color: var(--gray-color); margin-top: 0.25rem;">
                                    Choose your interface theme
                                </p>
                            </div>
                            <select name="theme" style="width: 120px;">
                                <option value="light">Light</option>
                                <option value="dark">Dark</option>
                                <option value="auto">Auto</option>
                            </select>
                        </div>
                        
                        <div class="preference-item">
                            <div>
                                <strong>Notifications</strong>
                                <p style="font-size: 0.9rem; color: var(--gray-color); margin-top: 0.25rem;">
                                    Enable in-app notifications
                                </p>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="notifications" checked>
                                <span class="slider"></span>
                            </label>
                        </div>
                        
                        <div class="preference-item">
                            <div>
                                <strong>Email Alerts</strong>
                                <p style="font-size: 0.9rem; color: var(--gray-color); margin-top: 0.25rem;">
                                    Receive email notifications
                                </p>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="email_alerts" checked>
                                <span class="slider"></span>
                            </label>
                        </div>
                        
                        <div class="preference-item">
                            <div>
                                <strong>Two-Factor Authentication</strong>
                                <p style="font-size: 0.9rem; color: var(--gray-color); margin-top: 0.25rem;">
                                    Add extra security to your account
                                </p>
                            </div>
                            <a href="#" class="btn btn-secondary btn-small">
                                <i class="fas fa-mobile-alt"></i> Setup
                            </a>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary" style="margin-top: 1rem;">
                        <i class="fas fa-save"></i> Save Preferences
                    </button>
                </form>
            </div>
            
            <!-- System Information -->
            <div class="settings-card system-info">
                <h2><i class="fas fa-info-circle"></i> System Information</h2>
                
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Admin Role</div>
                        <div class="info-value"><?php echo ucfirst(str_replace('_', ' ', $admin['admin_role'])); ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Account Created</div>
                        <div class="info-value"><?php echo date('M j, Y', strtotime($admin['created_at'])); ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Last Login</div>
                        <div class="info-value">
                            <?php echo $admin['last_login'] ? date('M j, Y g:i A', strtotime($admin['last_login'])) : 'Never'; ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Account Status</div>
                        <div class="info-value" style="color: var(--success-color);">
                            <?php echo ucfirst($admin['status']); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Session Started</div>
                        <div class="info-value">
                            <?php echo date('g:i A', strtotime($_SESSION['session_start'] ?? 'now')); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">IP Address</div>
                        <div class="info-value"><?php echo $_SERVER['REMOTE_ADDR']; ?></div>
                    </div>
                </div>
                
                <div style="margin-top: 1.5rem; display: flex; gap: 0.5rem;">
                    <a href="activity_log.php?filter=own" class="btn btn-secondary">
                        <i class="fas fa-history"></i> View My Activity
                    </a>
                    <a href="../logout.php?all=1" class="btn btn-danger">
                        <i class="fas fa-sign-out-alt"></i> Logout All Sessions
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Password strength indicator
        document.getElementById('new_password').addEventListener('input', function() {
            const password = this.value;
            const strength = calculatePasswordStrength(password);
            const indicator = document.createElement('div');
            
            let text = '';
            let color = '';
            
            if (strength <= 2) {
                text = 'Weak';
                color = 'var(--danger-color)';
            } else if (strength <= 4) {
                text = 'Medium';
                color = 'var(--warning-color)';
            } else {
                text = 'Strong';
                color = 'var(--success-color)';
            }
            
            let existingIndicator = this.parentNode.querySelector('.password-strength-indicator');
            if (!existingIndicator) {
                existingIndicator = document.createElement('div');
                existingIndicator.className = 'password-strength-indicator';
                this.parentNode.appendChild(existingIndicator);
            }
            existingIndicator.innerHTML = `<small style="color: ${color};">Strength: ${text}</small>`;
        });
        
        function calculatePasswordStrength(password) {
            let strength = 0;
            
            if (password.length >= 10) strength += 2;
            else if (password.length >= 8) strength += 1;
            
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            return strength;
        }
        
        // Confirm password match
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && newPassword !== confirmPassword) {
                this.style.borderColor = 'var(--danger-color)';
                this.style.boxShadow = '0 0 0 3px rgba(220, 53, 69, 0.2)';
            } else {
                this.style.borderColor = '';
                this.style.boxShadow = '';
            }
        });
        
        // Auto-generate strong password
        function generatePassword() {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*';
            let password = '';
            
            // Ensure at least one of each character type
            password += 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.charAt(Math.floor(Math.random() * 26));
            password += 'abcdefghijklmnopqrstuvwxyz'.charAt(Math.floor(Math.random() * 26));
            password += '0123456789'.charAt(Math.floor(Math.random() * 10));
            password += '!@#$%^&*'.charAt(Math.floor(Math.random() * 8));
            
            // Add remaining characters
            for (let i = 4; i < 12; i++) {
                password += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            
            // Shuffle the password
            password = password.split('').sort(() => Math.random() - 0.5).join('');
            
            document.getElementById('new_password').value = password;
            document.getElementById('confirm_password').value = password;
            
            // Trigger input event to update strength indicator
            document.getElementById('new_password').dispatchEvent(new Event('input'));
        }
        
        // Add generate password button
        document.addEventListener('DOMContentLoaded', function() {
            const passwordField = document.getElementById('new_password');
            const generateBtn = document.createElement('button');
            generateBtn.type = 'button';
            generateBtn.innerHTML = '<i class="fas fa-random"></i> Generate';
            generateBtn.className = 'btn btn-secondary btn-small';
            generateBtn.style.marginLeft = '0.5rem';
            generateBtn.onclick = generatePassword;
            
            passwordField.parentNode.appendChild(generateBtn);
            
            // Set session start time if not set
            if (!sessionStorage.getItem('sessionStart')) {
                sessionStorage.setItem('sessionStart', new Date().toISOString());
            }
        });
    </script>
</body>
</html>