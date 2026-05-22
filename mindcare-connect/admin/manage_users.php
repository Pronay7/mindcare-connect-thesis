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
$current_admin_id = $_SESSION['admin_id'];
$admin_query = $conn->prepare("
    SELECT a.*, u.full_name 
    FROM admins a 
    JOIN users u ON a.user_id = u.id 
    WHERE a.id = ?
");
$admin_query->bind_param("i", $current_admin_id);
$admin_query->execute();
$admin_details = $admin_query->get_result()->fetch_assoc();
$is_super_admin = ($admin_details['admin_role'] == 'super_admin');

// --- Handle Actions (Delete / Toggle Status) ---
$message = "";
$error = "";

if (isset($_GET['action']) && isset($_GET['id'])) {
    $target_id = intval($_GET['id']);
    
    // Prevent deleting self
    if ($target_id == $_SESSION['user_id']) {
        $error = "You cannot delete your own account here.";
    } else {
        if ($_GET['action'] == 'delete' && $is_super_admin) {
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $stmt->bind_param("i", $target_id);
            if ($stmt->execute()) {
                $message = "User deleted successfully.";
                // Log it
                $conn->query("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES ($current_admin_id, 'user_delete', 'Deleted user ID $target_id')");
            } else {
                $error = "Error deleting user.";
            }
        } 
        elseif ($_GET['action'] == 'toggle_status') {
            // Get current status
            $check = $conn->query("SELECT is_active FROM users WHERE id = $target_id")->fetch_assoc();
            $new_status = $check['is_active'] ? 0 : 1;
            
            $stmt = $conn->prepare("UPDATE users SET is_active = ? WHERE id = ?");
            $stmt->bind_param("ii", $new_status, $target_id);
            if ($stmt->execute()) {
                $status_label = $new_status ? "Activated" : "Deactivated";
                $message = "User $status_label successfully.";
                // Log it
                $conn->query("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES ($current_admin_id, 'user_update', '$status_label user ID $target_id')");
            }
        }
    }
}

// --- Pagination & Filters ---
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$role_filter = isset($_GET['role']) ? $_GET['role'] : '';

// Build Query
$sql_base = "FROM users WHERE 1=1";
$params = [];
$types = "";

if (!empty($search)) {
    $sql_base .= " AND (full_name LIKE ? OR email LIKE ? OR username LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
    $types .= "sss";
}

if (!empty($role_filter)) {
    $sql_base .= " AND role = ?";
    $params[] = $role_filter;
    $types .= "s";
}

// Total Count
$count_stmt = $conn->prepare("SELECT COUNT(*) as total " . $sql_base);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_rows = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_rows / $limit);

// Fetch Data
$sql_final = "SELECT * " . $sql_base . " ORDER BY created_at DESC LIMIT ?, ?";
$params[] = $offset;
$params[] = $limit;
$types .= "ii";

$stmt = $conn->prepare($sql_final);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$users = $stmt->get_result();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - MindCare Admin</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        /* Admin Design System */
        :root { --primary-color: #5d9cec; --secondary-color: #3867d6; --dark-color: #2d3748; --light-color: #f8f9fa; --border-radius: 16px; --transition: all 0.3s ease; }
        body { font-family: 'Poppins', sans-serif; background: #f5f7fa; color: var(--dark-color); }

        .admin-container { max-width: 1600px; margin: 0 auto; padding: 0; }
        .admin-sidebar { position: fixed; left: 0; top: 0; bottom: 0; width: 250px; background: var(--dark-color); color: white; padding: 1.5rem 0; overflow-y: auto; z-index: 1000; }
        .admin-main { margin-left: 250px; padding: 2rem; }

        /* Sidebar */
        .sidebar-logo { padding: 0 1.5rem 1.5rem; border-bottom: 1px solid #495057; margin-bottom: 1rem; font-size: 1.2rem; font-weight: 700; color: white; display: flex; align-items: center; gap: 10px; }
        .sidebar-menu { list-style: none; padding: 0; }
        .sidebar-menu a { display: flex; align-items: center; gap: 10px; padding: 0.8rem 1.5rem; color: #b3b3b3; text-decoration: none; transition: 0.3s; }
        .sidebar-menu a:hover, .sidebar-menu a.active { background: rgba(255,255,255,0.1); color: white; border-left: 4px solid var(--primary-color); }
        .admin-profile { padding: 1.5rem; border-top: 1px solid #495057; margin-top: 1rem; }
        .admin-profile-info { display: flex; align-items: center; gap: 1rem; }
        .admin-avatar { width: 40px; height: 40px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); display: flex; align-items: center; justify-content: center; color: white; font-weight: 600; }

        /* Page Content */
        .page-header { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center; }
        .page-header h1 { margin: 0; font-size: 1.5rem; color: var(--secondary-color); }

        /* Filters */
        .filter-bar { display: flex; gap: 1rem; background: white; padding: 1rem; border-radius: var(--border-radius); box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 1.5rem; flex-wrap: wrap; }
        .search-box { flex-grow: 1; position: relative; }
        .search-box input { width: 100%; padding: 0.8rem 1rem 0.8rem 2.5rem; border: 1px solid #e2e8f0; border-radius: 8px; font-family: inherit; }
        .search-box i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #a0aec0; }
        .filter-control { padding: 0.8rem; border: 1px solid #e2e8f0; border-radius: 8px; font-family: inherit; min-width: 150px; }
        
        .btn { padding: 0.8rem 1.5rem; border: none; border-radius: 8px; cursor: pointer; font-weight: 500; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; transition: var(--transition); }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-success { background: #28a745; color: white; font-size: 0.8rem; padding: 0.4rem 0.8rem; }
        .btn-warning { background: #ffc107; color: #2d3748; font-size: 0.8rem; padding: 0.4rem 0.8rem; }
        .btn-danger { background: #fee2e2; color: #c53030; font-size: 0.8rem; padding: 0.4rem 0.8rem; }
        .btn-secondary { background: #e2e8f0; color: var(--dark-color); font-size: 0.8rem; padding: 0.4rem 0.8rem; }

        /* Table */
        .table-card { background: white; border-radius: var(--border-radius); box-shadow: 0 4px 15px rgba(0,0,0,0.05); overflow: hidden; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f8f9fa; padding: 1rem; text-align: left; font-weight: 600; color: var(--secondary-color); border-bottom: 2px solid #eee; }
        td { padding: 1rem; border-bottom: 1px solid #eee; vertical-align: middle; }
        tr:hover { background: #f8f9fa; }

        .role-badge { padding: 0.25rem 0.6rem; border-radius: 4px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
        .role-admin { background: #e2e8f0; color: #2d3748; }
        .role-therapist { background: #d1ecf1; color: #0c5460; }
        .role-patient { background: #d4edda; color: #155724; }

        .pagination { margin-top: 1.5rem; display: flex; justify-content: center; gap: 0.5rem; }
        .page-link { padding: 0.5rem 1rem; border: 1px solid #ddd; border-radius: 6px; text-decoration: none; color: var(--dark-color); }
        .page-link.active { background: var(--primary-color); color: white; border-color: var(--primary-color); }

        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d4f7e0; color: #155724; }
        .alert-error { background: #f8d7da; color: #721c24; }

        /* Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center; }
        .modal-content { background: white; padding: 2rem; border-radius: var(--border-radius); width: 90%; max-width: 500px; box-shadow: 0 20px 50px rgba(0,0,0,0.2); animation: slideUp 0.3s ease; position: relative; }
        @keyframes slideUp { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .close-modal { position: absolute; top: 1rem; right: 1rem; cursor: pointer; font-size: 1.2rem; color: #aaa; }
    </style>
</head>
<body>

    <div class="admin-container">
        <div class="admin-sidebar">
            <div class="sidebar-logo">
                <i class="fas fa-brain"></i> MindCare Admin
            </div>
            
            <div class="admin-profile">
                <div class="admin-profile-info">
                    <div class="admin-avatar">
                        <?php echo strtoupper(substr($admin_details['full_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight: 600; font-size: 0.9rem;"><?php echo htmlspecialchars($admin_details['full_name']); ?></div>
                    </div>
                </div>
            </div>
            
            <ul class="sidebar-menu">
                <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="manage_users.php" class="active"><i class="fas fa-users"></i> Manage Users</a></li>
                <li><a href="manage_therapists.php"><i class="fas fa-user-md"></i> Verification</a></li>
                <li><a href="manage_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <?php if ($is_super_admin): ?>
                <li><a href="manage_admins.php"><i class="fas fa-user-shield"></i> Admins</a></li>
                <?php endif; ?>
                <li><a href="activity_log.php"><i class="fas fa-history"></i> Activity Log</a></li>
                <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
                <li style="margin-top: 2rem;"><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </div>

        <div class="admin-main">
            
            <div class="page-header">
                <h1><i class="fas fa-users-cog"></i> User Management</h1>
                <span>Total Users: <strong><?php echo $total_rows; ?></strong></span>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $message; ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo $error; ?></div>
            <?php endif; ?>

            <form method="GET" class="filter-bar">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search by name, email..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <select name="role" class="filter-control" onchange="this.form.submit()">
                    <option value="">All Roles</option>
                    <option value="patient" <?php echo $role_filter == 'patient' ? 'selected' : ''; ?>>Patients</option>
                    <option value="therapist" <?php echo $role_filter == 'therapist' ? 'selected' : ''; ?>>Therapists</option>
                    <option value="admin" <?php echo $role_filter == 'admin' ? 'selected' : ''; ?>>Admins</option>
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>

            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($users->num_rows > 0): ?>
                                <?php while ($user = $users->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 500;"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                            <div style="font-size: 0.8rem; color: #888;"><?php echo htmlspecialchars($user['email']); ?></div>
                                        </td>
                                        <td>
                                            <span class="role-badge role-<?php echo $user['role']; ?>">
                                                <?php echo ucfirst($user['role']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($user['is_active']): ?>
                                                <span style="color: #28a745; font-weight: 600;"><i class="fas fa-check-circle"></i> Active</span>
                                            <?php else: ?>
                                                <span style="color: #dc3545; font-weight: 600;"><i class="fas fa-ban"></i> Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                        <td>
                                            <div style="display: flex; gap: 0.5rem;">
                                                <button onclick="viewUser(<?php echo $user['id']; ?>)" class="btn btn-secondary" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                
                                                <?php if ($user['id'] != $current_admin_id): ?>
                                                    <?php if ($user['is_active']): ?>
                                                        <a href="?action=toggle_status&id=<?php echo $user['id']; ?>" class="btn btn-warning" title="Deactivate" onclick="return confirm('Deactivate this user?')">
                                                            <i class="fas fa-ban"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <a href="?action=toggle_status&id=<?php echo $user['id']; ?>" class="btn btn-success" title="Activate" onclick="return confirm('Activate this user?')">
                                                            <i class="fas fa-check"></i>
                                                        </a>
                                                    <?php endif; ?>

                                                    <?php if ($is_super_admin): ?>
                                                        <a href="?action=delete&id=<?php echo $user['id']; ?>" class="btn btn-danger" title="Delete" onclick="return confirm('Permanently delete this user? This cannot be undone.')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; padding: 3rem; color: #999;">No users found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo $role_filter; ?>" class="page-link">&laquo; Prev</a>
                    <?php endif; ?>
                    
                    <span style="padding: 0.5rem;">Page <?php echo $page; ?></span>

                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo $role_filter; ?>" class="page-link">Next &raquo;</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <div id="viewUserModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal('viewUserModal')">&times;</span>
            <div id="modalBody">
                <div style="text-align: center; padding: 2rem;">Loading...</div>
            </div>
        </div>
    </div>

    <script>
        function viewUser(id) {
            document.getElementById('viewUserModal').style.display = 'flex';
            // Load content via AJAX using get_user_details.php
            fetch('get_user_details.php?id=' + id)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('modalBody').innerHTML = html;
                })
                .catch(err => {
                    document.getElementById('modalBody').innerHTML = '<p class="text-danger">Error loading details.</p>';
                });
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
    </script>

</body>
</html>