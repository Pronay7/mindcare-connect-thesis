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
$admin_query = $conn->prepare("SELECT * FROM admins WHERE id = ?");
$admin_query->bind_param("i", $current_admin_id);
$admin_query->execute();
$admin_details = $admin_query->get_result()->fetch_assoc();
$is_super_admin = ($admin_details['admin_role'] == 'super_admin');

// --- Handle Actions (Cancel/Delete) ---
$message = "";
$error = "";

if (isset($_GET['action']) && isset($_GET['id'])) {
    $appt_id = intval($_GET['id']);
    
    if ($_GET['action'] == 'cancel') {
        $stmt = $conn->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ?");
        $stmt->bind_param("i", $appt_id);
        if ($stmt->execute()) {
            $message = "Appointment #$appt_id cancelled.";
            $conn->query("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES ($current_admin_id, 'appointment_update', 'Cancelled appointment #$appt_id')");
        } else {
            $error = "Error cancelling appointment.";
        }
        $stmt->close();
    } elseif ($_GET['action'] == 'delete' && $is_super_admin) {
        $stmt = $conn->prepare("DELETE FROM appointments WHERE id = ?");
        $stmt->bind_param("i", $appt_id);
        if ($stmt->execute()) {
            $message = "Appointment #$appt_id deleted.";
            $conn->query("INSERT INTO admin_activity_log (admin_id, activity_type, description) VALUES ($current_admin_id, 'appointment_delete', 'Deleted appointment #$appt_id')");
        } else {
            $error = "Error deleting appointment.";
        }
        $stmt->close();
    }
}

// --- Filtering & Pagination ---
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$date_filter = isset($_GET['date']) ? $_GET['date'] : '';

$sql_base = "
    FROM appointments a
    JOIN users p ON a.patient_id = p.id
    JOIN users t ON a.therapist_id = t.id
    WHERE 1=1
";

$params = [];
$types = "";

if (!empty($search)) {
    $sql_base .= " AND (p.full_name LIKE ? OR t.full_name LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param]);
    $types .= "ss";
}
if (!empty($status_filter)) {
    $sql_base .= " AND a.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}
if (!empty($date_filter)) {
    $sql_base .= " AND a.appointment_date = ?";
    $params[] = $date_filter;
    $types .= "s";
}

// Count Total
$count_stmt = $conn->prepare("SELECT COUNT(*) as total " . $sql_base);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_rows = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_rows / $limit);

// Fetch Data
$sql_final = "SELECT a.*, p.full_name as patient_name, t.full_name as therapist_name " . $sql_base . " ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT ?, ?";
$params[] = $offset;
$params[] = $limit;
$types .= "ii";

$stmt = $conn->prepare($sql_final);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$appointments = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Appointments - MindCare Admin</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: #5d9cec; --secondary-color: #3867d6; --dark-color: #2d3748; --light-color: #f8f9fa; --border-radius: 16px; --transition: all 0.3s ease; }
        body { font-family: 'Poppins', sans-serif; background: #f5f7fa; color: var(--dark-color); }
        .admin-container { max-width: 1600px; margin: 0 auto; padding: 0; }
        .admin-sidebar { position: fixed; left: 0; top: 0; bottom: 0; width: 250px; background: var(--dark-color); color: white; padding: 1.5rem 0; overflow-y: auto; z-index: 1000; }
        .admin-main { margin-left: 250px; padding: 2rem; }
        
        .sidebar-logo { padding: 0 1.5rem 1.5rem; border-bottom: 1px solid #495057; margin-bottom: 1rem; font-size: 1.2rem; font-weight: 700; color: white; display: flex; align-items: center; gap: 10px; }
        .sidebar-menu { list-style: none; padding: 0; }
        .sidebar-menu a { display: flex; align-items: center; gap: 10px; padding: 0.8rem 1.5rem; color: #b3b3b3; text-decoration: none; transition: 0.3s; }
        .sidebar-menu a:hover, .sidebar-menu a.active { background: rgba(255,255,255,0.1); color: white; border-left: 4px solid var(--primary-color); }
        
        .page-header { background: white; padding: 1.5rem; border-radius: var(--border-radius); margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .page-header h1 { margin: 0; font-size: 1.5rem; color: var(--secondary-color); }
        
        .filter-bar { display: flex; gap: 1rem; background: white; padding: 1rem; border-radius: var(--border-radius); margin-bottom: 1.5rem; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .search-box input { padding: 0.8rem; border: 1px solid #e2e8f0; border-radius: 8px; width: 250px; }
        .filter-control { padding: 0.8rem; border: 1px solid #e2e8f0; border-radius: 8px; }
        .btn { padding: 0.8rem 1.5rem; border: none; border-radius: 8px; cursor: pointer; color: white; transition: 0.3s; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }
        .btn-primary { background: var(--primary-color); }
        .btn-secondary { background: #e2e8f0; color: var(--dark-color); padding: 0.5rem 1rem; font-size: 0.9rem; }
        .btn-secondary:hover { background: #cbd5e0; }
        .btn-danger { background: #fee2e2; color: #c53030; padding: 0.5rem 1rem; font-size: 0.9rem; }
        .btn-danger:hover { background: #c53030; color: white; }

        .table-card { background: white; border-radius: var(--border-radius); overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f8f9fa; padding: 1rem; text-align: left; color: var(--secondary-color); font-weight: 600; border-bottom: 2px solid #eee; }
        td { padding: 1rem; border-bottom: 1px solid #eee; vertical-align: middle; }
        .status-badge { padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; }
        .status-scheduled { background: #d4edda; color: #155724; }
        .status-completed { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        /* Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center; }
        .modal-content { background: white; padding: 2rem; border-radius: var(--border-radius); width: 90%; max-width: 600px; box-shadow: 0 20px 50px rgba(0,0,0,0.2); animation: slideUp 0.3s ease; position: relative; max-height: 90vh; overflow-y: auto; }
        .close-modal { position: absolute; top: 1rem; right: 1rem; cursor: pointer; font-size: 1.5rem; color: #aaa; }
        @keyframes slideUp { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
    </style>
</head>
<body>

    <div class="admin-container">
        <div class="admin-sidebar">
            <div class="sidebar-logo"><i class="fas fa-brain"></i> MindCare Admin</div>
            <ul class="sidebar-menu">
                <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="manage_users.php"><i class="fas fa-users"></i> Users</a></li>
                <li><a href="manage_therapists.php"><i class="fas fa-user-md"></i> Verification</a></li>
                <li><a href="manage_appointments.php" class="active"><i class="fas fa-calendar-check"></i> Appointments</a></li>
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
                <h1><i class="fas fa-calendar-alt"></i> Appointments</h1>
                <span>Total: <strong><?php echo $total_rows; ?></strong></span>
            </div>

            <?php if ($message): ?><div style="padding: 1rem; background: #d4f7e0; color: #155724; border-radius: 8px; margin-bottom: 1rem;"><?php echo $message; ?></div><?php endif; ?>
            <?php if ($error): ?><div style="padding: 1rem; background: #f8d7da; color: #721c24; border-radius: 8px; margin-bottom: 1rem;"><?php echo $error; ?></div><?php endif; ?>

            <form method="GET" class="filter-bar">
                <div class="search-box">
                    <input type="text" name="search" placeholder="Search names..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <select name="status" class="filter-control" onchange="this.form.submit()">
                    <option value="">All Status</option>
                    <option value="scheduled" <?php echo $status_filter == 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                    <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                </select>
                <input type="date" name="date" class="filter-control" value="<?php echo $date_filter; ?>" onchange="this.form.submit()">
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>

            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Patient</th>
                                <th>Therapist</th>
                                <th>Status</th>
                                <th>Fee</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($appointments->num_rows > 0): ?>
                                <?php while ($row = $appointments->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 600;"><?php echo date('M d, Y', strtotime($row['appointment_date'])); ?></div>
                                            <div style="font-size: 0.85rem; color: #888;"><?php echo date('g:i A', strtotime($row['appointment_time'])); ?></div>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['patient_name']); ?></td>
                                        <td><span style="color: var(--secondary-color); font-weight: 500;"><?php echo htmlspecialchars($row['therapist_name']); ?></span></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $row['status']; ?>">
                                                <?php echo ucfirst($row['status']); ?>
                                            </span>
                                        </td>
                                        <td>$<?php echo number_format($row['amount'], 2); ?></td>
                                        <td>
                                            <div style="display: flex; gap: 5px;">
                                                <button onclick="viewAppointment(<?php echo $row['id']; ?>)" class="btn btn-secondary" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                
                                                <?php if ($row['status'] == 'scheduled'): ?>
                                                    <a href="?action=cancel&id=<?php echo $row['id']; ?>" class="btn btn-danger" onclick="return confirm('Cancel this appointment?')">
                                                        <i class="fas fa-times"></i>
                                                    </a>
                                                <?php elseif ($is_super_admin): ?>
                                                    <a href="?action=delete&id=<?php echo $row['id']; ?>" class="btn btn-danger" onclick="return confirm('Delete permanently?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="6" style="text-align: center; padding: 3rem; color: #999;">No appointments found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div id="viewApptModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal()">&times;</span>
            <div id="modalBody">
                <div style="text-align: center; padding: 2rem;">Loading details...</div>
            </div>
        </div>
    </div>

    <script>
        function viewAppointment(id) {
            document.getElementById('viewApptModal').style.display = 'flex';
            // Fetch content via AJAX
            fetch('get_appointment_details.php?id=' + id)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('modalBody').innerHTML = html;
                })
                .catch(err => {
                    document.getElementById('modalBody').innerHTML = '<p class="text-center text-danger">Error loading details.</p>';
                });
        }

        function closeModal() {
            document.getElementById('viewApptModal').style.display = 'none';
        }

        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                closeModal();
            }
        }
    </script>

</body>
</html>