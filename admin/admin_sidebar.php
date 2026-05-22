<?php
// This file should be included in all admin pages
?>
<style>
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
        padding: 0;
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
</style>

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
        <?php
        // Get admin details from session
        $admin_name = $_SESSION['full_name'] ?? 'Admin';
        $admin_role = $_SESSION['admin_role'] ?? 'admin';
        ?>
        <div class="admin-profile-info">
            <div class="admin-avatar">
                <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
            </div>
            <div>
                <div style="font-weight: 600;"><?php echo htmlspecialchars($admin_name); ?></div>
                <div class="admin-role-badge">
                    <?php echo ucfirst(str_replace('_', ' ', $admin_role)); ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Navigation Menu -->
    <ul class="sidebar-menu">
        <?php
        $current_page = basename($_SERVER['PHP_SELF']);
        ?>
        <li><a href="admin_dashboard.php" class="<?php echo $current_page == 'admin_dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a></li>
        
        <li><a href="manage_users.php" class="<?php echo $current_page == 'manage_users.php' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i> Manage Users
        </a></li>
        
        <li><a href="manage_therapists.php" class="<?php echo $current_page == 'manage_therapists.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-md"></i> Therapist Verification
        </a></li>
        
        <li><a href="manage_appointments.php" class="<?php echo $current_page == 'manage_appointments.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i> Appointments
        </a></li>
        
        <?php if ($admin_role == 'super_admin'): ?>
        <li><a href="manage_admins.php" class="<?php echo $current_page == 'manage_admins.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-shield"></i> Admin Management
        </a></li>
        <?php endif; ?>
        
        <li><a href="activity_log.php" class="<?php echo $current_page == 'activity_log.php' ? 'active' : ''; ?>">
            <i class="fas fa-history"></i> Activity Log
        </a></li>
        
        <li><a href="reports.php" class="<?php echo $current_page == 'reports.php' ? 'active' : ''; ?>">
            <i class="fas fa-chart-bar"></i> Reports
        </a></li>
        
        <li><a href="settings.php" class="<?php echo $current_page == 'settings.php' ? 'active' : ''; ?>">
            <i class="fas fa-cog"></i> Settings
        </a></li>
        
        <li style="margin-top: 2rem;"><a href="../logout.php" style="color: #ff6b6b;">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a></li>
    </ul>
</div>