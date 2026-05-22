<?php
session_start();

// Check if user is logged in as admin and is super admin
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

// Get admin details and check if super admin
$admin_id = $_SESSION['admin_id'];
$admin_query = $conn->prepare("SELECT admin_role FROM admins WHERE id = ?");
$admin_query->bind_param("i", $admin_id);
$admin_query->execute();
$admin_result = $admin_query->get_result();
$admin_data = $admin_result->fetch_assoc();
$admin_query->close();

// Check if super admin
if ($admin_data['admin_role'] != 'super_admin') {
    header("Location: admin_dashboard.php?error=unauthorized");
    exit();
}

// Handle actions
$action = isset($_GET['action']) ? $_GET['action'] : '';
$message = "";
$error = "";

switch ($action) {
    case 'create':
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $full_name = trim($_POST['full_name']);
            $email = trim($_POST['email']);
            $username = trim($_POST['username']);
            $password = $_POST['password'];
            $confirm_password = $_POST['confirm_password'];
            $admin_role = $_POST['admin_role'];
            $permissions = isset($_POST['permissions']) ? json_encode($_POST['permissions']) : '[]';
            
            // Validation
            if (empty($full_name) || empty($email) || empty($username) || empty($password)) {
                $error = "All fields are required.";
            } elseif ($password !== $confirm_password) {
                $error = "Passwords do not match.";
            } elseif (strlen($password) < 10) {
                $error = "Admin password must be at least 10 characters long.";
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
                                
                                // Insert into admins table
                                $admin_stmt = $conn->prepare("INSERT INTO admins (user_id, admin_role, permissions, status) VALUES (?, ?, ?, 'active')");
                                $admin_stmt->bind_param("iss", $user_id, $admin_role, $permissions);
                                
                                if ($admin_stmt->execute()) {
                                    $new_admin_id = $admin_stmt->insert_id;
                                    
                                    // Log the creation
                                    $ip_address = $_SERVER['REMOTE_ADDR'];
                                    $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                    $description = "Created new admin: " . $full_name . " (" . $admin_role . ")";
                                    $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description, ip_address, user_agent) VALUES (?, 'admin_management', ?, ?, ?)");
                                    $log_stmt->bind_param("isss", $admin_id, $description, $ip_address, $user_agent);
                                    $log_stmt->execute();
                                    
                                    $conn->commit();
                                    $message = "Admin account created successfully!";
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
        break;
        
    case 'edit':
        $edit_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $full_name = trim($_POST['full_name']);
            $email = trim($_POST['email']);
            $username = trim($_POST['username']);
            $admin_role = $_POST['admin_role'];
            $permissions = isset($_POST['permissions']) ? json_encode($_POST['permissions']) : '[]';
            $status = $_POST['status'];
            
            // Get current admin data
            $current_query = $conn->prepare("SELECT a.id, u.email as current_email, u.username as current_username FROM admins a JOIN users u ON a.user_id = u.id WHERE a.id = ?");
            $current_query->bind_param("i", $edit_id);
            $current_query->execute();
            $current_result = $current_query->get_result();
            $current_data = $current_result->fetch_assoc();
            $current_query->close();
            
            // Check if email already exists (if changed)
            if ($email != $current_data['current_email']) {
                $check_email = $conn->prepare("SELECT id FROM users WHERE email = ? AND email != ?");
                $check_email->bind_param("ss", $email, $current_data['current_email']);
                $check_email->execute();
                $check_email->store_result();
                
                if ($check_email->num_rows > 0) {
                    $error = "Email already exists.";
                }
            }
            
            // Check if username already exists (if changed)
            if ($username != $current_data['current_username']) {
                $check_username = $conn->prepare("SELECT id FROM users WHERE username = ? AND username != ?");
                $check_username->bind_param("ss", $username, $current_data['current_username']);
                $check_username->execute();
                $check_username->store_result();
                
                if ($check_username->num_rows > 0) {
                    $error = "Username already exists.";
                }
            }
            
            if (empty($error)) {
                $conn->begin_transaction();
                
                try {
                    // Update users table
                    $user_stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, username = ? WHERE id = (SELECT user_id FROM admins WHERE id = ?)");
                    $user_stmt->bind_param("sssi", $full_name, $email, $username, $edit_id);
                    $user_stmt->execute();
                    
                    // Update admins table
                    $admin_stmt = $conn->prepare("UPDATE admins SET admin_role = ?, permissions = ?, status = ? WHERE id = ?");
                    $admin_stmt->bind_param("sssi", $admin_role, $permissions, $status, $edit_id);
                    $admin_stmt->execute();
                    
                    // Log the edit
                    $description = "Updated admin account: " . $full_name;
                    $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'admin_management', ?)");
                    $log_stmt->bind_param("is", $admin_id, $description);
                    $log_stmt->execute();
                    
                    $conn->commit();
                    $message = "Admin account updated successfully!";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Error: " . $e->getMessage();
                }
            }
        }
        break;
        
    case 'reset_password':
        $reset_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            if (empty($new_password)) {
                $error = "Password is required.";
            } elseif ($new_password !== $confirm_password) {
                $error = "Passwords do not match.";
            } elseif (strlen($new_password) < 10) {
                $error = "Password must be at least 10 characters long.";
            } else {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = (SELECT user_id FROM admins WHERE id = ?)");
                $stmt->bind_param("si", $password_hash, $reset_id);
                
                if ($stmt->execute()) {
                    // Log the password reset
                    $description = "Reset password for admin ID: " . $reset_id;
                    $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'admin_management', ?)");
                    $log_stmt->bind_param("is", $admin_id, $description);
                    $log_stmt->execute();
                    
                    $message = "Password reset successfully!";
                } else {
                    $error = "Error resetting password.";
                }
            }
        }
        break;
        
    case 'delete':
        $delete_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if ($delete_id && $delete_id != $admin_id) { // Cannot delete self
            $conn->begin_transaction();
            
            try {
                // Get admin details for logging
                $info_query = $conn->prepare("SELECT u.full_name FROM admins a JOIN users u ON a.user_id = u.id WHERE a.id = ?");
                $info_query->bind_param("i", $delete_id);
                $info_query->execute();
                $info_result = $info_query->get_result();
                $admin_info = $info_result->fetch_assoc();
                $info_query->close();
                
                // Delete from admins table (cascade will delete from users table)
                $delete_stmt = $conn->prepare("DELETE FROM admins WHERE id = ?");
                $delete_stmt->bind_param("i", $delete_id);
                $delete_stmt->execute();
                
                // Log the deletion
                $description = "Deleted admin account: " . $admin_info['full_name'];
                $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'admin_management', ?)");
                $log_stmt->bind_param("is", $admin_id, $description);
                $log_stmt->execute();
                
                $conn->commit();
                $message = "Admin account deleted successfully!";
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error: " . $e->getMessage();
            }
        } else {
            $error = "Cannot delete your own account.";
        }
        break;
}

// Get all admins
$admins_query = $conn->query("
    SELECT a.*, u.full_name, u.email, u.username, u.created_at 
    FROM admins a 
    JOIN users u ON a.user_id = u.id 
    ORDER BY a.admin_role DESC, u.full_name ASC
");
$admins = [];
while ($row = $admins_query->fetch_assoc()) {
    $admins[] = $row;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Admins - MindCare Connect</title>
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
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .admin-content {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 1.5rem;
        }
        
        .admins-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1.5rem;
        }
        
        .admins-table th,
        .admins-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        .admins-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--secondary-color);
        }
        
        .admins-table tr:hover {
            background-color: #f8f9fa;
        }
        
        .role-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .role-super {
            background-color: #d4edda;
            color: var(--success-color);
        }
        
        .role-admin {
            background-color: #d1ecf1;
            color: var(--accent-color);
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-active {
            background-color: #d4edda;
            color: var(--success-color);
        }
        
        .status-inactive {
            background-color: #f8d7da;
            color: var(--danger-color);
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .permissions-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.5rem;
            margin: 1rem 0;
        }
        
        .permission-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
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
            <div>
                <h1 style="color: var(--secondary-color); margin-bottom: 0.25rem;">
                    <i class="fas fa-user-shield"></i> Admin Management
                </h1>
                <p style="color: var(--gray-color);">
                    Super Admin Panel • Manage administrator accounts and permissions
                </p>
            </div>
            <button onclick="showCreateModal()" class="btn btn-primary">
                <i class="fas fa-user-plus"></i> Create New Admin
            </button>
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
        
        <!-- Admin List -->
        <div class="admin-content">
            <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                <i class="fas fa-list"></i> Administrator Accounts
            </h2>
            
            <table class="admins-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th>Last Login</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($admins as $admin): ?>
                        <tr>
                            <td style="font-weight: 600;">
                                <?php echo htmlspecialchars($admin['full_name']); ?>
                                <?php if ($admin['id'] == $admin_id): ?>
                                    <span style="color: var(--primary-color); font-size: 0.8rem;">(You)</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($admin['email']); ?></td>
                            <td><?php echo htmlspecialchars($admin['username']); ?></td>
                            <td>
                                <span class="role-badge role-<?php echo str_replace('_', '-', $admin['admin_role']); ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $admin['admin_role'])); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $admin['status']; ?>">
                                    <?php echo ucfirst($admin['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($admin['created_at'])); ?></td>
                            <td>
                                <?php echo $admin['last_login'] ? date('M j, g:i A', strtotime($admin['last_login'])) : 'Never'; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <button onclick="showEditModal(<?php echo $admin['id']; ?>)" 
                                            class="btn btn-secondary btn-small"
                                            <?php echo ($admin['id'] == $admin_id && $admin['admin_role'] == 'super_admin') ? 'disabled' : ''; ?>>
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button onclick="showResetModal(<?php echo $admin['id']; ?>)" 
                                            class="btn btn-secondary btn-small">
                                        <i class="fas fa-key"></i>
                                    </button>
                                    <button onclick="confirmDelete(<?php echo $admin['id']; ?>)" 
                                            class="btn btn-danger btn-small"
                                            <?php echo ($admin['id'] == $admin_id) ? 'disabled' : ''; ?>>
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div style="margin-top: 2rem; padding: 1rem; background: #f8f9fa; border-radius: var(--border-radius);">
                <h3 style="color: var(--secondary-color); margin-bottom: 0.5rem;">
                    <i class="fas fa-info-circle"></i> Admin Roles Explained
                </h3>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <h4 style="color: var(--success-color);">
                            <span class="role-badge role-super">Super Admin</span>
                        </h4>
                        <p style="font-size: 0.9rem; color: var(--gray-color);">
                            Full system access including admin management, system settings, and all administrative functions.
                        </p>
                    </div>
                    <div>
                        <h4 style="color: var(--accent-color);">
                            <span class="role-badge role-admin">Admin</span>
                        </h4>
                        <p style="font-size: 0.9rem; color: var(--gray-color);">
                            Can manage users, therapists, appointments, and view reports. Cannot manage other admins or system settings.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Create Admin Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                <i class="fas fa-user-plus"></i> Create New Admin
            </h2>
            
            <form method="POST" action="?action=create" id="createForm">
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
                    <input type="password" id="password" name="password" required minlength="10">
                    <small style="color: var(--gray-color);">Minimum 10 characters</small>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="10">
                </div>
                
                <div class="form-group">
                    <label for="admin_role">Admin Role *</label>
                    <select id="admin_role" name="admin_role" required>
                        <option value="admin">Admin</option>
                        <option value="super_admin">Super Admin</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Permissions</label>
                    <div class="permissions-grid">
                        <div class="permission-item">
                            <input type="checkbox" id="perm_users" name="permissions[]" value="manage_users" checked>
                            <label for="perm_users">Manage Users</label>
                        </div>
                        <div class="permission-item">
                            <input type="checkbox" id="perm_therapists" name="permissions[]" value="manage_therapists" checked>
                            <label for="perm_therapists">Manage Therapists</label>
                        </div>
                        <div class="permission-item">
                            <input type="checkbox" id="perm_appointments" name="permissions[]" value="manage_appointments" checked>
                            <label for="perm_appointments">Manage Appointments</label>
                        </div>
                        <div class="permission-item">
                            <input type="checkbox" id="perm_reports" name="permissions[]" value="view_reports" checked>
                            <label for="perm_reports">View Reports</label>
                        </div>
                        <div class="permission-item">
                            <input type="checkbox" id="perm_settings" name="permissions[]" value="manage_settings" disabled>
                            <label for="perm_settings" style="color: var(--gray-color);">System Settings</label>
                        </div>
                        <div class="permission-item">
                            <input type="checkbox" id="perm_admins" name="permissions[]" value="manage_admins" disabled>
                            <label for="perm_admins" style="color: var(--gray-color);">Manage Admins</label>
                        </div>
                    </div>
                    <small style="color: var(--gray-color);">Note: System Settings and Admin Management are only available to Super Admins</small>
                </div>
                
                <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
                    <button type="button" onclick="hideCreateModal()" class="btn btn-secondary" style="flex: 1;">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fas fa-save"></i> Create Admin
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit Admin Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <!-- Content loaded via AJAX -->
        </div>
    </div>
    
    <!-- Reset Password Modal -->
    <div id="resetModal" class="modal">
        <div class="modal-content">
            <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                <i class="fas fa-key"></i> Reset Password
            </h2>
            
            <form method="POST" action="" id="resetForm">
                <input type="hidden" name="admin_id" id="reset_admin_id">
                
                <div class="form-group">
                    <label for="new_password">New Password *</label>
                    <input type="password" id="new_password" name="new_password" required minlength="10">
                    <small style="color: var(--gray-color);">Minimum 10 characters</small>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password_reset">Confirm Password *</label>
                    <input type="password" id="confirm_password_reset" name="confirm_password" required minlength="10">
                </div>
                
                <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
                    <button type="button" onclick="hideResetModal()" class="btn btn-secondary" style="flex: 1;">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fas fa-sync-alt"></i> Reset Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function showCreateModal() {
            document.getElementById('createModal').style.display = 'flex';
        }
        
        function hideCreateModal() {
            document.getElementById('createModal').style.display = 'none';
        }
        
        function showEditModal(adminId) {
            fetch('get_admin_details.php?id=' + adminId)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('editModal').innerHTML = data;
                    document.getElementById('editModal').style.display = 'flex';
                })
                .catch(error => {
                    alert('Error loading admin details.');
                    console.error(error);
                });
        }
        
        function hideEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }
        
        function showResetModal(adminId) {
            document.getElementById('reset_admin_id').value = adminId;
            document.getElementById('resetForm').action = '?action=reset_password&id=' + adminId;
            document.getElementById('resetModal').style.display = 'flex';
        }
        
        function hideResetModal() {
            document.getElementById('resetModal').style.display = 'none';
        }
        
        // Confirm delete
        function confirmDelete(adminId) {
            if (confirm('Are you sure you want to delete this admin account? This action cannot be undone.')) {
                window.location.href = '?action=delete&id=' + adminId;
            }
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
        
        // Toggle permission checkboxes based on role
        document.getElementById('admin_role').addEventListener('change', function() {
            const isSuperAdmin = this.value === 'super_admin';
            const settingsCheckbox = document.getElementById('perm_settings');
            const adminsCheckbox = document.getElementById('perm_admins');
            
            if (isSuperAdmin) {
                settingsCheckbox.disabled = false;
                settingsCheckbox.parentNode.querySelector('label').style.color = '';
                adminsCheckbox.disabled = false;
                adminsCheckbox.parentNode.querySelector('label').style.color = '';
            } else {
                settingsCheckbox.disabled = true;
                settingsCheckbox.checked = false;
                settingsCheckbox.parentNode.querySelector('label').style.color = 'var(--gray-color)';
                adminsCheckbox.disabled = true;
                adminsCheckbox.checked = false;
                adminsCheckbox.parentNode.querySelector('label').style.color = 'var(--gray-color)';
            }
        });
        
        // Password strength indicator for create form
        document.getElementById('password').addEventListener('input', function() {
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
            
            document.getElementById('password').value = password;
            document.getElementById('confirm_password').value = password;
            
            // Trigger input event to update strength indicator
            document.getElementById('password').dispatchEvent(new Event('input'));
        }
        
        // Add generate password button
        document.addEventListener('DOMContentLoaded', function() {
            const passwordField = document.getElementById('password');
            const generateBtn = document.createElement('button');
            generateBtn.type = 'button';
            generateBtn.innerHTML = '<i class="fas fa-random"></i> Generate';
            generateBtn.className = 'btn btn-secondary btn-small';
            generateBtn.style.marginLeft = '0.5rem';
            generateBtn.onclick = generatePassword;
            
            passwordField.parentNode.appendChild(generateBtn);
        });
    </script>
</body>
</html>