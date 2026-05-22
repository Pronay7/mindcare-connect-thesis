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

// Get current admin details
$current_admin_id = $_SESSION['admin_id'];
$admin_query = $conn->prepare("
    SELECT a.*, u.full_name, u.email, u.username 
    FROM admins a 
    JOIN users u ON a.user_id = u.id 
    WHERE a.id = ?
");
$admin_query->bind_param("i", $current_admin_id);
$admin_query->execute();
$admin_details = $admin_query->get_result()->fetch_assoc();
$admin_query->close();

$is_super_admin = ($admin_details['admin_role'] == 'super_admin');

// --- Pagination & Search ---
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// --- THE MASTER QUERY ---
// We use UNION ALL to combine multiple tables into one "activity list"
$sql_query = "
    SELECT * FROM (
        -- 1. New User Registrations
        SELECT 
            created_at as activity_time,
            full_name as user_name,
            role as user_role,
            'registration' as activity_type,
            CONCAT('New ', role, ' account created') as description,
            'system' as ip_address
        FROM users

        UNION ALL

        -- 2. New Appointments Booked
        SELECT 
            a.created_at as activity_time,
            u.full_name as user_name,
            'patient' as user_role,
            'booking' as activity_type,
            CONCAT('Booked appointment for ', a.appointment_date) as description,
            'system' as ip_address
        FROM appointments a
        JOIN users u ON a.patient_id = u.id

        UNION ALL

        -- 3. Completed Sessions
        SELECT 
            a.created_at as activity_time, -- Using created_at as proxy if updated_at is missing, ideally use updated_at
            u.full_name as user_name,
            'therapist' as user_role,
            'session' as activity_type,
            'Completed a therapy session' as description,
            'system' as ip_address
        FROM appointments a
        JOIN users u ON a.therapist_id = u.id
        WHERE a.status = 'completed'

        UNION ALL

        -- 4. Therapist Verifications
        SELECT 
            t.verified_at as activity_time,
            u.full_name as user_name,
            'admin' as user_role,
            'verification' as activity_type,
            'Verified a therapist account' as description,
            'system' as ip_address
        FROM therapists t
        JOIN users u ON t.user_id = u.id
        WHERE t.is_verified_by_admin = 1 AND t.verified_at IS NOT NULL

        UNION ALL

        -- 5. Existing Admin Logs
        SELECT 
            al.created_at as activity_time,
            u.full_name as user_name,
            'admin' as user_role,
            al.activity_type,
            al.description,
            al.ip_address
        FROM admin_activity_log al
        JOIN admins a ON al.admin_id = a.id
        JOIN users u ON a.user_id = u.id
    ) AS unified_activity
    WHERE 1=1
";

// Add Search Filter
if (!empty($search)) {
    $sql_query .= " AND (user_name LIKE '%$search%' OR description LIKE '%$search%')";
}

// Order and Limit
$sql_query .= " ORDER BY activity_time DESC LIMIT $offset, $limit";

// Execute Query
$logs = $conn->query($sql_query);

// Get Total Count (Rough estimate for pagination to avoid heavy query)
$total_rows = 100; // Simplified for UNION performance
$total_pages = ceil($total_rows / $limit);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Log - MindCare Admin</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        /* Reusing Admin Dashboard Styles */
        :root {
            --primary-color: #5d9cec;
            --secondary-color: #3867d6;
            --dark-color: #2d3748;
            --light-color: #f8f9fa;
            --border-radius: 16px;
            --box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            --transition: all 0.3s ease;
        }

        body { font-family: 'Poppins', sans-serif; background: #f5f7fa; color: var(--dark-color); }

        /* Layout */
        .admin-container { max-width: 1600px; margin: 0 auto; padding: 0; }
        .admin-sidebar { position: fixed; left: 0; top: 0; bottom: 0; width: 250px; background: var(--dark-color); color: white; padding: 1.5rem 0; overflow-y: auto; z-index: 1000; }
        .admin-main { margin-left: 250px; padding: 2rem; }

        /* Sidebar Elements */
        .sidebar-logo { padding: 0 1.5rem 1.5rem; border-bottom: 1px solid #495057; margin-bottom: 1rem; }
        .sidebar-logo h2 { color: white; display: flex; align-items: center; gap: 0.75rem; font-size: 1.2rem; }
        .sidebar-menu { list-style: none; padding: 0; }
        .sidebar-menu a { display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem 1.5rem; color: #b3b3b3; text-decoration: none; transition: var(--transition); }
        .sidebar-menu a:hover, .sidebar-menu a.active { background: rgba(255, 255, 255, 0.1); color: white; border-left: 4px solid var(--primary-color); }
        
        .admin-profile { padding: 1.5rem; border-top: 1px solid #495057; margin-top: 1rem; }
        .admin-profile-info { display: flex; align-items: center; gap: 1rem; }
        .admin-avatar { width: 40px; height: 40px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); display: flex; align-items: center; justify-content: center; color: white; font-weight: 600; }

        /* Header */
        .page-header { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center; }
        .page-header h1 { margin: 0; font-size: 1.5rem; color: var(--secondary-color); display: flex; align-items: center; gap: 10px; }

        /* Filters */
        .filter-bar { display: flex; gap: 1rem; background: white; padding: 1rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 1.5rem; flex-wrap: wrap; }
        .search-box { flex-grow: 1; position: relative; }
        .search-box input { width: 100%; padding: 0.8rem 1rem 0.8rem 2.5rem; border: 1px solid #e2e8f0; border-radius: 8px; font-family: inherit; }
        .search-box i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #a0aec0; }
        .btn { padding: 0.8rem 1.5rem; border: none; border-radius: 8px; cursor: pointer; font-weight: 500; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; transition: var(--transition); }
        .btn-primary { background: var(--primary-color); color: white; }

        /* Table */
        .table-card { background: white; border-radius: var(--border-radius); box-shadow: var(--box-shadow); overflow: hidden; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f8f9fa; padding: 1rem 1.5rem; text-align: left; font-weight: 600; color: var(--secondary-color); border-bottom: 2px solid #eef2f7; }
        td { padding: 1rem 1.5rem; border-bottom: 1px solid #eef2f7; color: #4a5568; vertical-align: middle; }
        tr:hover { background: #f8f9fa; }
        
        /* Badges */
        .role-badge { padding: 0.25rem 0.6rem; border-radius: 4px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
        .role-admin { background: #e2e8f0; color: #2d3748; }
        .role-therapist { background: #d1ecf1; color: #0c5460; }
        .role-patient { background: #d4edda; color: #155724; }

        .type-badge { display: inline-block; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; background: #f0f0f0; color: #555; text-transform: capitalize; }
        
        .user-cell { display: flex; align-items: center; gap: 10px; }
        .avatar { width: 35px; height: 35px; background: var(--primary-color); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.9rem; }

        /* Pagination */
        .pagination { margin-top: 1.5rem; display: flex; justify-content: center; gap: 0.5rem; }
        .page-link { padding: 0.5rem 1rem; border: 1px solid #ddd; border-radius: 6px; text-decoration: none; color: var(--dark-color); }
        .page-link.active { background: var(--primary-color); color: white; border-color: var(--primary-color); }
    </style>
</head>
<body>

    <div class="admin-container">
        <div class="admin-sidebar">
            <div class="sidebar-logo">
                <h2><i class="fas fa-brain"></i> <span>MindCare Admin</span></h2>
            </div>
            
            <div class="admin-profile">
                <div class="admin-profile-info">
                    <div class="admin-avatar">
                        <?php echo strtoupper(substr($admin_details['full_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight: 600; font-size: 0.9rem;"><?php echo htmlspecialchars($admin_details['full_name']); ?></div>
                        <div style="font-size: 0.75rem; opacity: 0.8;"><?php echo ucfirst(str_replace('_', ' ', $admin_details['admin_role'])); ?></div>
                    </div>
                </div>
            </div>
            
            <ul class="sidebar-menu">
                <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="manage_users.php"><i class="fas fa-users"></i> Manage Users</a></li>
                <li><a href="manage_therapists.php"><i class="fas fa-user-md"></i> Verification</a></li>
                <li><a href="manage_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <?php if ($is_super_admin): ?>
                <li><a href="manage_admins.php"><i class="fas fa-user-shield"></i> Admins</a></li>
                <?php endif; ?>
                <li><a href="activity_log.php" class="active"><i class="fas fa-history"></i> Activity Log</a></li>
                <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
                <li style="margin-top: 2rem;"><a href="../logout.php" style="color: #ff6b6b;"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </div>

        <div class="admin-main">
            
            <div class="page-header">
                <h1><i class="fas fa-list-ul"></i> System Activity Log</h1>
                <span style="color: #778ca3; font-size: 0.9rem;">Showing combined logs</span>
            </div>

            <form method="GET" class="filter-bar">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search activities..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>

            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Time</th>
                                <th>User</th>
                                <th>Role</th>
                                <th>Action</th>
                                <th>Description</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($logs && $logs->num_rows > 0): ?>
                                <?php while ($log = $logs->fetch_assoc()): ?>
                                    <tr>
                                        <td style="white-space: nowrap; font-size: 0.9rem;">
                                            <div style="font-weight: 600;"><?php echo date('M j, Y', strtotime($log['activity_time'])); ?></div>
                                            <div style="color: #888; font-size: 0.8rem;"><?php echo date('g:i:s A', strtotime($log['activity_time'])); ?></div>
                                        </td>
                                        <td>
                                            <div class="user-cell">
                                                <div class="avatar">
                                                    <?php echo strtoupper(substr($log['user_name'], 0, 1)); ?>
                                                </div>
                                                <div style="font-weight: 500;"><?php echo htmlspecialchars($log['user_name']); ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="role-badge role-<?php echo strtolower($log['user_role']); ?>">
                                                <?php echo ucfirst($log['user_role']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="type-badge"><?php echo ucfirst($log['activity_type']); ?></span>
                                        </td>
                                        <td style="color: #444;">
                                            <?php echo htmlspecialchars($log['description']); ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; padding: 3rem; color: #999;">
                                        No activity found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>" class="page-link">&laquo; Prev</a>
                    <?php endif; ?>
                    
                    <span style="padding: 0.5rem; color: #778ca3;">Page <?php echo $page; ?></span>

                    <?php if ($logs && $logs->num_rows == $limit): ?>
                        <a href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>" class="page-link">Next &raquo;</a>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

</body>
</html>