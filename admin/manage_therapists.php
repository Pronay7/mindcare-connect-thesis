<?php
session_start();

if (!isset($_SESSION['admin_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../adminLogin.php");
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$admin_id = $_SESSION['admin_id'];

// Handle actions
$action = isset($_GET['action']) ? $_GET['action'] : '';
$message = "";
$error = "";
$therapist_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

switch ($action) {
    case 'verify':
        if ($therapist_id) {
            $update = $conn->prepare("UPDATE therapists SET is_verified_by_admin = 1, verified_at = NOW() WHERE id = ?");
            $update->bind_param("i", $therapist_id);
            
            if ($update->execute()) {
                $info_query = $conn->prepare("
                    SELECT u.full_name 
                    FROM therapists t 
                    JOIN users u ON t.user_id = u.id 
                    WHERE t.id = ?
                ");
                $info_query->bind_param("i", $therapist_id);
                $info_query->execute();
                $info_result = $info_query->get_result();
                $therapist_info = $info_result->fetch_assoc();
                $info_query->close();
                
                // Log the verification
                $description = "Verified therapist: " . $therapist_info['full_name'];
                $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'therapist_management', ?)");
                $log_stmt->bind_param("is", $admin_id, $description);
                $log_stmt->execute();
                
                $message = "Therapist verified successfully!";
            } else {
                $error = "Error verifying therapist.";
            }
            $update->close();
        }
        break;
        
    case 'reject':
        if ($therapist_id) {
            $reason = isset($_POST['rejection_reason']) ? trim($_POST['rejection_reason']) : '';
            
            // Get therapist info before deleting
            $info_query = $conn->prepare("
                SELECT u.full_name, u.email 
                FROM therapists t 
                JOIN users u ON t.user_id = u.id 
                WHERE t.id = ?
            ");
            $info_query->bind_param("i", $therapist_id);
            $info_query->execute();
            $info_result = $info_query->get_result();
            $therapist_info = $info_result->fetch_assoc();
            $info_query->close();
            
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Delete from therapists table
                $delete_therapist = $conn->prepare("DELETE FROM therapists WHERE id = ?");
                $delete_therapist->bind_param("i", $therapist_id);
                $delete_therapist->execute();
                
                $delete_user = $conn->prepare("DELETE FROM users WHERE id = (SELECT user_id FROM therapists WHERE id = ?)");
                $delete_user->bind_param("i", $therapist_id);
                $delete_user->execute();
                
                // Log the rejection
                $description = "Rejected therapist application: " . $therapist_info['full_name'] . " - Reason: " . ($reason ?: "No reason provided");
                $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'therapist_management', ?)");
                $log_stmt->bind_param("is", $admin_id, $description);
                $log_stmt->execute();
                
                $conn->commit();
                $message = "Therapist application rejected and removed from system.";
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error rejecting therapist: " . $e->getMessage();
            }
        }
        break;
        
    case 'suspend':
        if ($therapist_id) {
            $update = $conn->prepare("UPDATE users SET is_active = 0 WHERE id = (SELECT user_id FROM therapists WHERE id = ?)");
            $update->bind_param("i", $therapist_id);
            
            if ($update->execute()) {
                // Get therapist name for logging
                $info_query = $conn->prepare("
                    SELECT u.full_name 
                    FROM therapists t 
                    JOIN users u ON t.user_id = u.id 
                    WHERE t.id = ?
                ");
                $info_query->bind_param("i", $therapist_id);
                $info_query->execute();
                $info_result = $info_query->get_result();
                $therapist_info = $info_result->fetch_assoc();
                
                // Log the suspension
                $description = "Suspended therapist account: " . $therapist_info['full_name'];
                $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'therapist_management', ?)");
                $log_stmt->bind_param("is", $admin_id, $description);
                $log_stmt->execute();
                
                $message = "Therapist account suspended!";
            } else {
                $error = "Error suspending therapist.";
            }
            $update->close();
        }
        break;
        
    case 'activate':
        if ($therapist_id) {
            $update = $conn->prepare("UPDATE users SET is_active = 1 WHERE id = (SELECT user_id FROM therapists WHERE id = ?)");
            $update->bind_param("i", $therapist_id);
            
            if ($update->execute()) {
                // Get therapist name for logging
                $info_query = $conn->prepare("
                    SELECT u.full_name 
                    FROM therapists t 
                    JOIN users u ON t.user_id = u.id 
                    WHERE t.id = ?
                ");
                $info_query->bind_param("i", $therapist_id);
                $info_query->execute();
                $info_result = $info_query->get_result();
                $therapist_info = $info_result->fetch_assoc();
                
                // Log the activation
                $description = "Activated therapist account: " . $therapist_info['full_name'];
                $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES (?, 'therapist_management', ?)");
                $log_stmt->bind_param("is", $admin_id, $description);
                $log_stmt->execute();
                
                $message = "Therapist account activated!";
            } else {
                $error = "Error activating therapist.";
            }
            $update->close();
        }
        break;
        
    case 'view':
        // Get therapist details for view modal
        $therapist_details = [];
        if ($therapist_id) {
            $query = $conn->prepare("
                SELECT u.*, t.*, a.status as account_status 
                FROM therapists t 
                JOIN users u ON t.user_id = u.id 
                LEFT JOIN admins a ON u.id = a.user_id 
                WHERE t.id = ?
            ");
            $query->bind_param("i", $therapist_id);
            $query->execute();
            $result = $query->get_result();
            $therapist_details = $result->fetch_assoc();
            $query->close();
        }
        break;
}

// Get filter parameters
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'pending';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build query based on filter
$query = "
    SELECT t.*, u.full_name, u.email, u.username, u.created_at, u.is_active,
           (SELECT COUNT(*) FROM appointments WHERE therapist_id = u.id) as total_appointments,
           (SELECT COUNT(*) FROM appointments WHERE therapist_id = u.id AND status = 'completed') as completed_sessions
    FROM therapists t 
    JOIN users u ON t.user_id = u.id 
    WHERE u.role = 'therapist'
";

$params = [];
$types = "";

if ($filter == 'pending') {
    $query .= " AND t.is_verified_by_admin = 0";
} elseif ($filter == 'verified') {
    $query .= " AND t.is_verified_by_admin = 1";
} elseif ($filter == 'suspended') {
    $query .= " AND u.is_active = 0";
} elseif ($filter == 'active') {
    $query .= " AND u.is_active = 1 AND t.is_verified_by_admin = 1";
}

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR t.license_number LIKE ? OR t.specialization LIKE ?)";
    $search_param = "%" . $search . "%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    $types .= "ssss";
}

$query .= " ORDER BY t.is_verified_by_admin ASC, u.created_at DESC";

// Prepare and execute query
if (!empty($params)) {
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($query);
}

$therapists = [];
while ($row = $result->fetch_assoc()) {
    $therapists[] = $row;
}

// Get counts for filter tabs
$counts = [
    'pending' => 0,
    'verified' => 0,
    'suspended' => 0,
    'active' => 0,
    'all' => 0
];

$count_query = $conn->query("
    SELECT 
        SUM(CASE WHEN t.is_verified_by_admin = 0 THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN t.is_verified_by_admin = 1 THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN u.is_active = 0 THEN 1 ELSE 0 END) as suspended,
        SUM(CASE WHEN u.is_active = 1 AND t.is_verified_by_admin = 1 THEN 1 ELSE 0 END) as active,
        COUNT(*) as all_count
    FROM therapists t 
    JOIN users u ON t.user_id = u.id 
    WHERE u.role = 'therapist'
");
if ($count_data = $count_query->fetch_assoc()) {
    $counts['pending'] = $count_data['pending'];
    $counts['verified'] = $count_data['verified'];
    $counts['suspended'] = $count_data['suspended'];
    $counts['active'] = $count_data['active'];
    $counts['all'] = $count_data['all_count'];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Therapists - MindCare Connect</title>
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
        
        .admin-content {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 1.5rem;
        }
        
        .filter-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 1rem;
            flex-wrap: wrap;
        }
        
        .filter-tab {
            padding: 0.5rem 1rem;
            background: #f8f9fa;
            border-radius: 20px;
            text-decoration: none;
            color: var(--gray-color);
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .filter-tab:hover {
            background: #e9ecef;
            color: var(--secondary-color);
        }
        
        .filter-tab.active {
            background: var(--primary-color);
            color: white;
        }
        
        .filter-tab .count {
            background: rgba(255, 255, 255, 0.2);
            padding: 0.1rem 0.5rem;
            border-radius: 10px;
            font-size: 0.8rem;
        }
        
        .search-box {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
        }
        
        .therapists-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1.5rem;
        }
        
        .therapists-table th,
        .therapists-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        .therapists-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--secondary-color);
        }
        
        .therapists-table tr:hover {
            background-color: #f8f9fa;
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: var(--warning-color);
        }
        
        .status-verified {
            background-color: #d4edda;
            color: var(--success-color);
        }
        
        .status-suspended {
            background-color: #f8d7da;
            color: var(--danger-color);
        }
        
        .status-active {
            background-color: #d1ecf1;
            color: var(--accent-color);
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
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
            max-width: 800px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .therapist-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin: 1.5rem 0;
        }
        
        .detail-item {
            padding: 1rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
        }
        
        .detail-label {
            font-size: 0.9rem;
            color: var(--gray-color);
            margin-bottom: 0.5rem;
        }
        
        .detail-value {
            font-weight: 600;
            color: var(--secondary-color);
        }
        
        .rejection-form {
            margin-top: 1.5rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--gray-color);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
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
                    <i class="fas fa-user-md"></i> Therapist Management
                </h1>
                <p style="color: var(--gray-color);">
                    Verify, manage, and monitor therapist accounts
                </p>
            </div>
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
        
        <!-- Therapist Management -->
        <div class="admin-content">
            <!-- Filter Tabs -->
            <div class="filter-tabs">
                <a href="?filter=pending" class="filter-tab <?php echo $filter == 'pending' ? 'active' : ''; ?>">
                    <i class="fas fa-clock"></i> Pending Verification
                    <span class="count"><?php echo $counts['pending']; ?></span>
                </a>
                <a href="?filter=verified" class="filter-tab <?php echo $filter == 'verified' ? 'active' : ''; ?>">
                    <i class="fas fa-check-circle"></i> Verified
                    <span class="count"><?php echo $counts['verified']; ?></span>
                </a>
                <a href="?filter=active" class="filter-tab <?php echo $filter == 'active' ? 'active' : ''; ?>">
                    <i class="fas fa-user-check"></i> Active
                    <span class="count"><?php echo $counts['active']; ?></span>
                </a>
                <a href="?filter=suspended" class="filter-tab <?php echo $filter == 'suspended' ? 'active' : ''; ?>">
                    <i class="fas fa-user-slash"></i> Suspended
                    <span class="count"><?php echo $counts['suspended']; ?></span>
                </a>
                <a href="?filter=all" class="filter-tab <?php echo $filter == 'all' ? 'active' : ''; ?>">
                    <i class="fas fa-list"></i> All Therapists
                    <span class="count"><?php echo $counts['all']; ?></span>
                </a>
            </div>
            
            <!-- Search Box -->
            <form method="GET" action="" class="search-box">
                <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                <input type="text" name="search" placeholder="Search by name, email, license, or specialization..." 
                       value="<?php echo htmlspecialchars($search); ?>" 
                       style="flex-grow: 1; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> Search
                </button>
                <?php if ($search): ?>
                    <a href="?filter=<?php echo $filter; ?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
            
            <!-- Therapists Table -->
            <?php if (empty($therapists)): ?>
                <div class="empty-state">
                    <i class="fas fa-user-md"></i>
                    <h3>No therapists found</h3>
                    <p>There are no therapists matching your current filter criteria.</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="therapists-table">
                        <thead>
                            <tr>
                                <th>Therapist</th>
                                <th>License & Specialization</th>
                                <th>Experience</th>
                                <th>Sessions</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($therapists as $therapist): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 600;"><?php echo htmlspecialchars($therapist['full_name']); ?></div>
                                        <div style="font-size: 0.9rem; color: var(--gray-color);">
                                            <?php echo htmlspecialchars($therapist['email']); ?>
                                        </div>
                                        <div style="font-size: 0.8rem; color: var(--gray-color); margin-top: 0.25rem;">
                                            Fee: $<?php echo number_format($therapist['consultation_fee'], 2); ?>/session
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; font-size: 0.9rem;">
                                            <?php echo htmlspecialchars($therapist['license_number']); ?>
                                        </div>
                                        <div style="color: var(--gray-color); font-size: 0.9rem;">
                                            <?php echo htmlspecialchars($therapist['specialization']); ?>
                                        </div>
                                        <div style="font-size: 0.8rem; color: var(--gray-color); margin-top: 0.25rem;">
                                            <?php echo htmlspecialchars($therapist['qualification']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--secondary-color);">
                                            <?php echo $therapist['years_experience']; ?> years
                                        </div>
                                    </td>
                                    <td>
                                        <div>Total: <?php echo $therapist['total_appointments']; ?></div>
                                        <div style="font-size: 0.9rem; color: var(--gray-color);">
                                            Completed: <?php echo $therapist['completed_sessions']; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!$therapist['is_verified_by_admin']): ?>
                                            <span class="status-badge status-pending">
                                                <i class="fas fa-clock"></i> Pending
                                            </span>
                                        <?php elseif (!$therapist['is_active']): ?>
                                            <span class="status-badge status-suspended">
                                                <i class="fas fa-user-slash"></i> Suspended
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge status-verified">
                                                <i class="fas fa-check-circle"></i> Verified
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo date('M j, Y', strtotime($therapist['created_at'])); ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button onclick="showTherapistModal(<?php echo $therapist['id']; ?>)" 
                                                    class="btn btn-secondary btn-small">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                            
                                            <?php if (!$therapist['is_verified_by_admin']): ?>
                                                <a href="?action=verify&id=<?php echo $therapist['id']; ?>&filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>" 
                                                   class="btn btn-success btn-small"
                                                   onclick="return confirm('Verify this therapist? This will allow them to accept appointments.')">
                                                    <i class="fas fa-check"></i> Verify
                                                </a>
                                                <button onclick="showRejectModal(<?php echo $therapist['id']; ?>)" 
                                                        class="btn btn-danger btn-small">
                                                    <i class="fas fa-times"></i> Reject
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($therapist['is_verified_by_admin'] && $therapist['is_active']): ?>
                                                <a href="?action=suspend&id=<?php echo $therapist['id']; ?>&filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>" 
                                                   class="btn btn-warning btn-small"
                                                   onclick="return confirm('Suspend this therapist? They will not be able to login or accept appointments.')">
                                                    <i class="fas fa-ban"></i> Suspend
                                                </a>
                                            <?php elseif ($therapist['is_verified_by_admin'] && !$therapist['is_active']): ?>
                                                <a href="?action=activate&id=<?php echo $therapist['id']; ?>&filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>" 
                                                   class="btn btn-success btn-small"
                                                   onclick="return confirm('Activate this therapist?')">
                                                    <i class="fas fa-user-check"></i> Activate
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination (simplified) -->
                <div style="display: flex; justify-content: center; gap: 0.5rem; margin-top: 2rem;">
                    <button class="btn btn-secondary btn-small">
                        <i class="fas fa-chevron-left"></i> Previous
                    </button>
                    <button class="btn btn-primary btn-small">1</button>
                    <button class="btn btn-secondary btn-small">2</button>
                    <button class="btn btn-secondary btn-small">3</button>
                    <button class="btn btn-secondary btn-small">
                        Next <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Therapist Details Modal -->
    <div id="therapistModal" class="modal">
        <div class="modal-content">
            <!-- Content loaded via AJAX -->
        </div>
    </div>
    
    <!-- Reject Therapist Modal -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <h2 style="color: var(--danger-color); margin-bottom: 1.5rem;">
                <i class="fas fa-times-circle"></i> Reject Therapist Application
            </h2>
            
            <form method="POST" action="" id="rejectForm">
                <input type="hidden" name="therapist_id" id="reject_therapist_id">
                
                <div class="form-group">
                    <label for="rejection_reason">Reason for Rejection *</label>
                    <textarea id="rejection_reason" name="rejection_reason" rows="4" required 
                              placeholder="Please provide a reason for rejecting this application..."></textarea>
                    <small style="color: var(--gray-color);">
                        This reason will be logged but not sent to the therapist unless you choose to notify them.
                    </small>
                </div>
                
                <div class="form-check" style="margin-bottom: 1.5rem;">
                    <input type="checkbox" id="notify_therapist" name="notify_therapist">
                    <label for="notify_therapist">
                        Send rejection email to therapist (optional)
                    </label>
                </div>
                
                <div style="display: flex; gap: 1rem;">
                    <button type="button" onclick="hideRejectModal()" class="btn btn-secondary" style="flex: 1;">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-danger" style="flex: 1;">
                        <i class="fas fa-times"></i> Confirm Rejection
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal functions
        function showTherapistModal(therapistId) {
            fetch('get_therapist_details.php?id=' + therapistId)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('therapistModal').innerHTML = data;
                    document.getElementById('therapistModal').style.display = 'flex';
                })
                .catch(error => {
                    alert('Error loading therapist details.');
                    console.error(error);
                });
        }
        
        function hideTherapistModal() {
            document.getElementById('therapistModal').style.display = 'none';
        }
        
        function showRejectModal(therapistId) {
            document.getElementById('reject_therapist_id').value = therapistId;
            document.getElementById('rejectForm').action = '?action=reject&id=' + therapistId;
            document.getElementById('rejectModal').style.display = 'flex';
        }
        
        function hideRejectModal() {
            document.getElementById('rejectModal').style.display = 'none';
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
        
        // Auto-refresh pending count
        function updatePendingCount() {
            const pendingTab = document.querySelector('.filter-tab[href*="filter=pending"] .count');
            if (pendingTab) {
                // In real application, fetch via AJAX
                // pendingTab.textContent = newCount;
            }
        }
        
        // Refresh every 30 seconds
        setInterval(updatePendingCount, 30000);
        
        // Export functionality
        function exportTherapists() {
            const filter = '<?php echo $filter; ?>';
            const search = '<?php echo urlencode($search); ?>';
            window.location.href = 'export_therapists.php?filter=' + filter + '&search=' + search;
        }
        
        // Bulk actions
        function selectAllTherapists(selectAll) {
            const checkboxes = document.querySelectorAll('.therapist-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll;
            });
        }
        
        function performBulkAction(action) {
            const selectedIds = [];
            document.querySelectorAll('.therapist-checkbox:checked').forEach(checkbox => {
                selectedIds.push(checkbox.value);
            });
            
            if (selectedIds.length === 0) {
                alert('Please select at least one therapist.');
                return;
            }
            
            if (confirm('Perform ' + action + ' on ' + selectedIds.length + ' selected therapist(s)?')) {
                // In real application, submit via AJAX
                console.log('Bulk action:', action, selectedIds);
            }
        }
        
        // Add keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + F = Focus search
            if (e.ctrlKey && e.key === 'f') {
                e.preventDefault();
                document.querySelector('input[name="search"]').focus();
            }
            
            // Esc = Close modal
            if (e.key === 'Escape') {
                hideTherapistModal();
                hideRejectModal();
            }
        });
    </script>
</body>
</html>