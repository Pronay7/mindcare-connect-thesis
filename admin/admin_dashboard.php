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

// Get admin details and permissions
$admin_id = $_SESSION['admin_id'];
$admin_query = $conn->prepare("
    SELECT a.*, u.full_name, u.email, u.username 
    FROM admins a 
    JOIN users u ON a.user_id = u.id 
    WHERE a.id = ?
");
$admin_query->bind_param("i", $admin_id);
$admin_query->execute();
$admin_result = $admin_query->get_result();
$admin_details = $admin_result->fetch_assoc();
$admin_query->close();

// Check if Super Admin
$is_super_admin = ($admin_details['admin_role'] == 'super_admin');

// Get system statistics
$stats = [];

// Total Users
$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role != 'admin'");
$stats['total_users'] = $result->fetch_assoc()['total'];

// Total Patients
$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'patient'");
$stats['total_patients'] = $result->fetch_assoc()['total'];

// Total Therapists
$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'therapist'");
$stats['total_therapists'] = $result->fetch_assoc()['total'];

// Verified Therapists
$result = $conn->query("SELECT COUNT(*) as total FROM therapists WHERE is_verified_by_admin = 1");
$stats['verified_therapists'] = $result->fetch_assoc()['total'];

// Pending Therapist Verifications
$result = $conn->query("SELECT COUNT(*) as total FROM therapists WHERE is_verified_by_admin = 0");
$stats['pending_therapists'] = $result->fetch_assoc()['total'];

// Total Appointments
$result = $conn->query("SELECT COUNT(*) as total FROM appointments");
$stats['total_appointments'] = $result->fetch_assoc()['total'];

// Today's Appointments
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE appointment_date = CURDATE()");
$stats['today_appointments'] = $result->fetch_assoc()['total'];

// Revenue (estimated)
$result = $conn->query("
    SELECT SUM(a.amount) as total_revenue 
    FROM appointments a 
    WHERE a.status = 'completed' AND a.amount IS NOT NULL
");
$revenue_data = $result->fetch_assoc();
$stats['total_revenue'] = $revenue_data['total_revenue'] ?: 0;

// Get recent activity log
$activity_log = [];
$log_query = $conn->prepare("
    SELECT al.*, u.full_name as admin_name 
    FROM admin_activity_log al 
    JOIN admins a ON al.admin_id = a.id 
    JOIN users u ON a.user_id = u.id 
    ORDER BY al.created_at DESC 
    LIMIT 10
");
$log_query->execute();
$log_result = $log_query->get_result();
while ($row = $log_result->fetch_assoc()) {
    $activity_log[] = $row;
}
$log_query->close();

// Get recent registrations
$recent_registrations = [];
$reg_query = $conn->prepare("
    SELECT u.*, t.is_verified_by_admin as therapist_verified 
    FROM users u 
    LEFT JOIN therapists t ON u.id = t.user_id 
    WHERE u.role != 'admin' 
    ORDER BY u.created_at DESC 
    LIMIT 5
");
$reg_query->execute();
$reg_result = $reg_query->get_result();
while ($row = $reg_result->fetch_assoc()) {
    $recent_registrations[] = $row;
}
$reg_query->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - MindCare Connect</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        .admin-container {
            max-width: 1600px;
            margin: 0 auto;
            padding: 0 1rem;
        }
        
        .admin-sidebar {
            position: fixed;
            left: 0;
            top: 0;
            bottom: 0;
            width: 250px;
            background: var(--dark-color);
            color: white;
            padding: 1.5rem 0;
            overflow-y: auto;
            z-index: 1000;
        }
        
        .admin-main {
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
        
        .sidebar-logo {
            padding: 0 1.5rem 1.5rem;
            border-bottom: 1px solid #495057;
            margin-bottom: 1rem;
        }
        
        .sidebar-logo h2 {
            color: white;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1.2rem;
        }
        
        .sidebar-menu {
            list-style: none;
        }
        
        .sidebar-menu li {
            margin-bottom: 0.25rem;
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1.5rem;
            color: #b3b3b3;
            text-decoration: none;
            transition: var(--transition);
        }
        
        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border-left: 4px solid var(--accent-color);
        }
        
        .admin-profile {
            padding: 1.5rem;
            border-top: 1px solid #495057;
            margin-top: 1rem;
        }
        
        .admin-profile-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .admin-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--accent-color), #138496);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
        }
        
        .admin-role-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            background: var(--accent-color);
            color: white;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-top: 0.25rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            display: flex;
            align-items: center;
            gap: 1.5rem;
            transition: var(--transition);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .stat-content {
            flex-grow: 1;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
            margin-bottom: 0.25rem;
        }
        
        .stat-label {
            color: var(--gray-color);
            font-size: 0.9rem;
        }
        
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1.5rem;
        }
        
        .dashboard-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .card-header h2 {
            color: var(--secondary-color);
            font-size: 1.3rem;
        }
        
        .activity-item {
            padding: 1rem;
            border: 1px solid #eee;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
        }
        
        .activity-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.5rem;
        }
        
        .activity-admin {
            font-weight: 600;
            color: var(--secondary-color);
        }
        
        .activity-time {
            color: var(--gray-color);
            font-size: 0.9rem;
        }
        
        .activity-type {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            background: #e9ecef;
            color: var(--gray-color);
            border-radius: 20px;
            font-size: 0.8rem;
            margin-right: 0.5rem;
        }
        
        .user-item {
            padding: 1rem;
            border: 1px solid #eee;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
        }
        
        .user-info h4 {
            margin-bottom: 0.25rem;
            color: var(--secondary-color);
        }
        
        .user-role {
            font-size: 0.8rem;
            color: var(--gray-color);
        }
        
        .verification-badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 0.5rem;
        }
        
        .verified {
            background-color: #d4edda;
            color: var(--success-color);
        }
        
        .pending {
            background-color: #fff3cd;
            color: var(--warning-color);
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .system-alerts {
            margin-top: 2rem;
        }
        
        .alert-item {
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .alert-warning {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
        }
        
        .alert-info {
            background-color: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
        }
    </style>
</head>
<body>
    <!-- Admin Layout -->
    <div class="admin-container">
        <!-- Sidebar -->
        <div class="admin-sidebar">
            <!-- Logo -->
            <div class="sidebar-logo">
                <h2>
                    <i class="fas fa-brain"></i>
                    <span>MindCare Admin</span>
                </h2>
            </div>
            
            <!-- Admin Profile -->
            <div class="admin-profile">
                <div class="admin-profile-info">
                    <div class="admin-avatar">
                        <?php echo strtoupper(substr($admin_details['full_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <div style="font-weight: 600;"><?php echo htmlspecialchars($admin_details['full_name']); ?></div>
                        <div class="admin-role-badge">
                            <?php echo ucfirst(str_replace('_', ' ', $admin_details['admin_role'])); ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Navigation Menu -->
            <ul class="sidebar-menu">
                <li><a href="admin_dashboard.php" class="active">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a></li>
                
                <li><a href="manage_users.php">
                    <i class="fas fa-users"></i> Manage Users
                </a></li>
                
                <li><a href="manage_therapists.php">
                    <i class="fas fa-user-md"></i> Therapist Verification
                    <?php if ($stats['pending_therapists'] > 0): ?>
                        <span style="background: var(--danger-color); color: white; padding: 0.25rem 0.5rem; border-radius: 10px; font-size: 0.8rem;">
                            <?php echo $stats['pending_therapists']; ?>
                        </span>
                    <?php endif; ?>
                </a></li>
                
                <li><a href="manage_appointments.php">
                    <i class="fas fa-calendar-check"></i> Appointments
                </a></li>
                
                <?php if ($is_super_admin): ?>
                <li><a href="manage_admins.php">
                    <i class="fas fa-user-shield"></i> Admin Management
                </a></li>
                <?php endif; ?>
                
                <li><a href="activity_log.php">
                    <i class="fas fa-history"></i> Activity Log
                </a></li>
                
                <li><a href="reports.php">
                    <i class="fas fa-chart-bar"></i> Reports
                </a></li>
                
                <li><a href="settings.php">
                    <i class="fas fa-cog"></i> Settings
                </a></li>
                
                <li style="margin-top: 2rem;"><a href="../logout.php" style="color: #ff6b6b;">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a></li>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="admin-main">
            <!-- Header -->
            <div class="admin-header">
                <div>
                    <h1 style="color: var(--secondary-color); margin-bottom: 0.25rem;">
                        Admin Dashboard
                    </h1>
                    <p style="color: var(--gray-color);">
                        Welcome back, <?php echo htmlspecialchars($admin_details['full_name']); ?> 
                        • Last login: <?php echo $admin_details['last_login'] ? date('M j, Y g:i A', strtotime($admin_details['last_login'])) : 'First login'; ?>
                    </p>
                </div>
                <div class="quick-actions" style="display: flex; gap: 0.5rem;">
                    <a href="../emergency.php" class="btn btn-danger btn-small">
                        <i class="fas fa-exclamation-triangle"></i> Emergency
                    </a>
                    <a href="settings.php" class="btn btn-secondary btn-small">
                        <i class="fas fa-user-cog"></i> Profile
                    </a>
                </div>
            </div>
            
            <!-- Stats Overview -->
            <div class="stats-grid">
                <!-- Total Users -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #4a6fa5, #166088); color: white;">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo number_format($stats['total_users']); ?></div>
                        <div class="stat-label">Total Users</div>
                    </div>
                </div>
                
                <!-- Total Patients -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #17a2b8, #138496); color: white;">
                        <i class="fas fa-user-injured"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo number_format($stats['total_patients']); ?></div>
                        <div class="stat-label">Patients</div>
                    </div>
                </div>
                
                <!-- Total Therapists -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #28a745, #218838); color: white;">
                        <i class="fas fa-user-md"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo number_format($stats['total_therapists']); ?></div>
                        <div class="stat-label">Therapists</div>
                    </div>
                </div>
                
                <!-- Pending Verifications -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #ffc107, #e0a800); color: white;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo number_format($stats['pending_therapists']); ?></div>
                        <div class="stat-label">Pending Verifications</div>
                    </div>
                </div>
                
                <!-- Total Appointments -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #6f42c1, #5a3d8c); color: white;">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo number_format($stats['total_appointments']); ?></div>
                        <div class="stat-label">Appointments</div>
                    </div>
                </div>
                
                <!-- Today's Appointments -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #fd7e14, #e56b00); color: white;">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo number_format($stats['today_appointments']); ?></div>
                        <div class="stat-label">Today's Sessions</div>
                    </div>
                </div>
                
                <!-- Revenue -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #20c997, #199d76); color: white;">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number">$<?php echo number_format($stats['total_revenue'], 2); ?></div>
                        <div class="stat-label">Total Revenue</div>
                    </div>
                </div>
                
                <!-- System Status -->
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #6610f2, #520dc2); color: white;">
                        <i class="fas fa-server"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number">Online</div>
                        <div class="stat-label">System Status</div>
                    </div>
                </div>
            </div>
            
            <!-- Main Dashboard Grid -->
            <div class="dashboard-grid">
                <!-- Left Column -->
                <div>
                    <!-- Recent Activity -->
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h2><i class="fas fa-history"></i> Recent Admin Activity</h2>
                            <a href="activity_log.php" class="btn btn-secondary btn-small">View All</a>
                        </div>
                        
                        <?php if (empty($activity_log)): ?>
                            <div style="text-align: center; padding: 2rem; color: var(--gray-color);">
                                <i class="fas fa-history" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                                <p>No recent activity recorded.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($activity_log as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-header">
                                        <span class="activity-admin"><?php echo htmlspecialchars($activity['admin_name']); ?></span>
                                        <span class="activity-time">
                                            <?php echo date('M j, g:i A', strtotime($activity['created_at'])); ?>
                                        </span>
                                    </div>
                                    <div>
                                        <span class="activity-type"><?php echo ucfirst($activity['activity_type']); ?></span>
                                        <?php echo htmlspecialchars($activity['description']); ?>
                                    </div>
                                    <div style="margin-top: 0.5rem; font-size: 0.8rem; color: var(--gray-color);">
                                        <i class="fas fa-globe"></i> <?php echo htmlspecialchars($activity['ip_address']); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Recent Registrations -->
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h2><i class="fas fa-user-plus"></i> Recent Registrations</h2>
                            <a href="manage_users.php" class="btn btn-secondary btn-small">View All</a>
                        </div>
                        
                        <?php foreach ($recent_registrations as $user): ?>
                            <div class="user-item">
                                <div class="user-avatar">
                                    <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                </div>
                                <div class="user-info" style="flex-grow: 1;">
                                    <h4><?php echo htmlspecialchars($user['full_name']); ?></h4>
                                    <div>
                                        <span class="user-role">
                                            <?php echo ucfirst($user['role']); ?>
                                        </span>
                                        <?php if ($user['role'] == 'therapist'): ?>
                                            <span class="verification-badge <?php echo $user['therapist_verified'] ? 'verified' : 'pending'; ?>">
                                                <?php echo $user['therapist_verified'] ? 'Verified' : 'Pending'; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div style="text-align: right;">
                                    <div style="font-size: 0.9rem; color: var(--gray-color);">
                                        <?php echo date('M j', strtotime($user['created_at'])); ?>
                                    </div>
                                    <a href="manage_users.php?action=view&id=<?php echo $user['id']; ?>" class="btn btn-secondary btn-small" style="margin-top: 0.5rem;">
                                        View
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Right Column -->
                <div>
                    <!-- Quick Actions -->
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
                        </div>
                        
                        <div class="quick-actions">
                            <a href="manage_therapists.php" class="btn btn-primary">
                                <i class="fas fa-user-check"></i> Verify Therapists
                            </a>
                            <a href="manage_users.php" class="btn btn-secondary">
                                <i class="fas fa-user-edit"></i> Edit Users
                            </a>
                            <a href="manage_appointments.php" class="btn btn-secondary">
                                <i class="fas fa-calendar-edit"></i> Manage Appointments
                            </a>
                            <a href="reports.php" class="btn btn-secondary">
                                <i class="fas fa-file-export"></i> Generate Reports
                            </a>
                            <?php if ($is_super_admin): ?>
                                <a href="manage_admins.php" class="btn btn-danger">
                                    <i class="fas fa-user-shield"></i> Manage Admins
                                </a>
                                <a href="settings.php" class="btn btn-secondary">
                                    <i class="fas fa-cogs"></i> System Settings
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- System Alerts -->
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h2><i class="fas fa-bell"></i> System Alerts</h2>
                        </div>
                        
                        <div class="system-alerts">
                            <?php if ($stats['pending_therapists'] > 0): ?>
                                <div class="alert-item alert-warning">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <div>
                                        <strong><?php echo $stats['pending_therapists']; ?> therapist(s) need verification</strong>
                                        <p style="margin-top: 0.25rem; font-size: 0.9rem;">
                                            <a href="manage_therapists.php">Review pending applications</a>
                                        </p>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($stats['today_appointments'] > 0): ?>
                                <div class="alert-item alert-info">
                                    <i class="fas fa-calendar-day"></i>
                                    <div>
                                        <strong><?php echo $stats['today_appointments']; ?> appointment(s) today</strong>
                                        <p style="margin-top: 0.25rem; font-size: 0.9rem;">
                                            <a href="manage_appointments.php">View today's schedule</a>
                                        </p>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Sample alerts -->
                            <div class="alert-item alert-info">
                                <i class="fas fa-database"></i>
                                <div>
                                    <strong>Database backup scheduled</strong>
                                    <p style="margin-top: 0.25rem; font-size: 0.9rem;">
                                        Next backup: Tonight at 2:00 AM
                                    </p>
                                </div>
                            </div>
                            
                            <div class="alert-item alert-info">
                                <i class="fas fa-shield-alt"></i>
                                <div>
                                    <strong>System security audit</strong>
                                    <p style="margin-top: 0.25rem; font-size: 0.9rem;">
                                        Last audit: <?php echo date('M j, Y'); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- System Information -->
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h2><i class="fas fa-info-circle"></i> System Information</h2>
                        </div>
                        
                        <div style="font-size: 0.9rem;">
                            <div style="display: flex; justify-content: space-between; padding: 0.5rem 0; border-bottom: 1px solid #eee;">
                                <span>Platform Version</span>
                                <span style="font-weight: 600;">v1.0.0</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 0.5rem 0; border-bottom: 1px solid #eee;">
                                <span>PHP Version</span>
                                <span style="font-weight: 600;"><?php echo phpversion(); ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 0.5rem 0; border-bottom: 1px solid #eee;">
                                <span>Database Size</span>
                                <span style="font-weight: 600;">Calculating...</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 0.5rem 0;">
                                <span>Uptime</span>
                                <span style="font-weight: 600;">100%</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Emergency Footer Notice -->
            <div style="margin-top: 2rem; padding: 1rem; background: #f8d7da; border-radius: var(--border-radius); border: 1px solid #f5c6cb;">
                <div style="display: flex; align-items: center; gap: 0.75rem;">
                    <i class="fas fa-exclamation-triangle" style="color: #721c24;"></i>
                    <div>
                        <strong style="color: #721c24;">Emergency Protocol:</strong>
                        <span style="color: #721c24; font-size: 0.9rem;">
                            In case of platform emergencies or security incidents, follow the emergency procedures outlined in the admin manual.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Auto-refresh dashboard data every 2 minutes
        setInterval(() => {
            // Reload stats only
            const statsCards = document.querySelectorAll('.stat-number');
            if (statsCards.length > 0) {
                // In a real application, you would fetch new data via AJAX
                console.log('Dashboard auto-refresh: ' + new Date().toLocaleTimeString());
            }
        }, 120000);
        
        // Real-time updates for pending verifications
        function updatePendingCount() {
            const pendingCount = <?php echo $stats['pending_therapists']; ?>;
            const badge = document.querySelector('.sidebar-menu a[href="manage_therapists.php"] span');
            
            if (badge) {
                if (pendingCount > 0) {
                    badge.textContent = pendingCount;
                    badge.style.display = 'inline-block';
                } else {
                    badge.style.display = 'none';
                }
            }
        }
        
        updatePendingCount();
        
        // Log admin activity for dashboard visits
        window.addEventListener('load', function() {
            // Log dashboard view
            fetch('log_activity.php?action=dashboard_view')
                .catch(error => console.error('Activity logging failed:', error));
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + Shift + L = Logout
            if (e.ctrlKey && e.shiftKey && e.key === 'L') {
                e.preventDefault();
                if (confirm('Logout from admin panel?')) {
                    window.location.href = '../logout.php';
                }
            }
            
            // Ctrl + Shift + D = Dashboard
            if (e.ctrlKey && e.shiftKey && e.key === 'D') {
                e.preventDefault();
                window.location.href = 'admin_dashboard.php';
            }
            
            // Ctrl + Shift + E = Emergency
            if (e.ctrlKey && e.shiftKey && e.key === 'E') {
                e.preventDefault();
                window.location.href = '../emergency.php';
            }
        });
        
        // Display keyboard shortcut help
        setTimeout(() => {
            console.log('Admin Keyboard Shortcuts:');
            console.log('Ctrl+Shift+L = Logout');
            console.log('Ctrl+Shift+D = Dashboard');
            console.log('Ctrl+Shift+E = Emergency');
        }, 2000);
        
        // Session timeout warning
        let idleTime = 0;
        const idleInterval = setInterval(() => {
            idleTime++;
            if (idleTime > 25) { // 25 minutes
                alert('Your session will expire in 5 minutes due to inactivity.');
            }
            if (idleTime > 30) { // 30 minutes
                window.location.href = '../logout.php?timeout=1';
            }
        }, 60000); // Check every minute
        
        // Reset idle time on user activity
        document.addEventListener('mousemove', () => idleTime = 0);
        document.addEventListener('keypress', () => idleTime = 0);
        document.addEventListener('click', () => idleTime = 0);
    </script>
</body>
</html>