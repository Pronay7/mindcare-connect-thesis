<?php
session_start();

// Check if user is logged in as super admin
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] != 'admin') {
    die("Unauthorized access.");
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

// Check if super admin
$admin_id = $_SESSION['admin_id'];
$admin_query = $conn->prepare("SELECT admin_role FROM admins WHERE id = ?");
$admin_query->bind_param("i", $admin_id);
$admin_query->execute();
$admin_result = $admin_query->get_result();
$admin_data = $admin_result->fetch_assoc();

if ($admin_data['admin_role'] != 'super_admin') {
    die("Unauthorized access.");
}

// Get admin details to edit
$edit_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$query = $conn->prepare("
    SELECT a.*, u.full_name, u.email, u.username 
    FROM admins a 
    JOIN users u ON a.user_id = u.id 
    WHERE a.id = ?
");
$query->bind_param("i", $edit_id);
$query->execute();
$result = $query->get_result();
$admin = $result->fetch_assoc();

if (!$admin) {
    die("Admin not found.");
}

$permissions = json_decode($admin['permissions'] ?: '[]', true);
?>

<h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
    <i class="fas fa-edit"></i> Edit Admin Account
</h2>

<form method="POST" action="manage_admins.php?action=edit&id=<?php echo $edit_id; ?>">
    <div class="form-group">
        <label for="edit_full_name">Full Name *</label>
        <input type="text" id="edit_full_name" name="full_name" value="<?php echo htmlspecialchars($admin['full_name']); ?>" required>
    </div>
    
    <div class="form-group">
        <label for="edit_email">Email Address *</label>
        <input type="email" id="edit_email" name="email" value="<?php echo htmlspecialchars($admin['email']); ?>" required>
    </div>
    
    <div class="form-group">
        <label for="edit_username">Username *</label>
        <input type="text" id="edit_username" name="username" value="<?php echo htmlspecialchars($admin['username']); ?>" required>
    </div>
    
    <div class="form-group">
        <label for="edit_admin_role">Admin Role *</label>
        <select id="edit_admin_role" name="admin_role" required>
            <option value="admin" <?php echo $admin['admin_role'] == 'admin' ? 'selected' : ''; ?>>Admin</option>
            <option value="super_admin" <?php echo $admin['admin_role'] == 'super_admin' ? 'selected' : ''; ?>>Super Admin</option>
        </select>
    </div>
    
    <div class="form-group">
        <label for="edit_status">Status *</label>
        <select id="edit_status" name="status" required>
            <option value="active" <?php echo $admin['status'] == 'active' ? 'selected' : ''; ?>>Active</option>
            <option value="inactive" <?php echo $admin['status'] == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
            <option value="suspended" <?php echo $admin['status'] == 'suspended' ? 'selected' : ''; ?>>Suspended</option>
        </select>
    </div>
    
    <div class="form-group">
        <label>Permissions</label>
        <div class="permissions-grid">
            <div class="permission-item">
                <input type="checkbox" id="edit_perm_users" name="permissions[]" value="manage_users" 
                       <?php echo in_array('manage_users', $permissions) ? 'checked' : ''; ?>>
                <label for="edit_perm_users">Manage Users</label>
            </div>
            <div class="permission-item">
                <input type="checkbox" id="edit_perm_therapists" name="permissions[]" value="manage_therapists"
                       <?php echo in_array('manage_therapists', $permissions) ? 'checked' : ''; ?>>
                <label for="edit_perm_therapists">Manage Therapists</label>
            </div>
            <div class="permission-item">
                <input type="checkbox" id="edit_perm_appointments" name="permissions[]" value="manage_appointments"
                       <?php echo in_array('manage_appointments', $permissions) ? 'checked' : ''; ?>>
                <label for="edit_perm_appointments">Manage Appointments</label>
            </div>
            <div class="permission-item">
                <input type="checkbox" id="edit_perm_reports" name="permissions[]" value="view_reports"
                       <?php echo in_array('view_reports', $permissions) ? 'checked' : ''; ?>>
                <label for="edit_perm_reports">View Reports</label>
            </div>
            <div class="permission-item">
                <input type="checkbox" id="edit_perm_settings" name="permissions[]" value="manage_settings"
                       <?php echo in_array('manage_settings', $permissions) ? 'checked' : ''; ?>
                       <?php echo $admin['admin_role'] != 'super_admin' ? 'disabled' : ''; ?>>
                <label for="edit_perm_settings" style="<?php echo $admin['admin_role'] != 'super_admin' ? 'color: var(--gray-color);' : ''; ?>">
                    System Settings
                </label>
            </div>
            <div class="permission-item">
                <input type="checkbox" id="edit_perm_admins" name="permissions[]" value="manage_admins"
                       <?php echo in_array('manage_admins', $permissions) ? 'checked' : ''; ?>
                       <?php echo $admin['admin_role'] != 'super_admin' ? 'disabled' : ''; ?>>
                <label for="edit_perm_admins" style="<?php echo $admin['admin_role'] != 'super_admin' ? 'color: var(--gray-color);' : ''; ?>">
                    Manage Admins
                </label>
            </div>
        </div>
    </div>
    
    <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
        <button type="button" onclick="hideEditModal()" class="btn btn-secondary" style="flex: 1;">
            Cancel
        </button>
        <button type="submit" class="btn btn-primary" style="flex: 1;">
            <i class="fas fa-save"></i> Save Changes
        </button>
    </div>
</form>

<?php $conn->close(); ?>