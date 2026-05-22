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

// Get current admin details for sidebar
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

// --- Report Generation Logic ---

// Defaults
$report_type = isset($_GET['type']) ? $_GET['type'] : 'appointments';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01'); // Start of current month
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');     // End of current month
$export = isset($_GET['export']) ? $_GET['export'] : false;

$data = [];
$summary = [];

// Prepare Date Strings for Queries (ensure 00:00:00 to 23:59:59 coverage if needed)
$start_ts = $start_date . " 00:00:00";
$end_ts = $end_date . " 23:59:59";

if ($report_type == 'appointments') {
    // APPOINTMENT REPORT
    $query = "
        SELECT a.id, a.appointment_date, a.appointment_time, a.status, a.amount,
               p.full_name as patient_name, t.full_name as therapist_name
        FROM appointments a
        JOIN users p ON a.patient_id = p.id
        JOIN users t ON a.therapist_id = t.id
        WHERE a.appointment_date BETWEEN ? AND ?
        ORDER BY a.appointment_date DESC, a.appointment_time ASC
    ";
    
    // Summary Query
    $sum_query = "
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status='scheduled' THEN 1 ELSE 0 END) as scheduled
        FROM appointments 
        WHERE appointment_date BETWEEN ? AND ?
    ";
    
    $stmt = $conn->prepare($sum_query);
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $summary = $stmt->get_result()->fetch_assoc();

} elseif ($report_type == 'financial') {
    // FINANCIAL REPORT (Revenue from Completed Appointments)
    $query = "
        SELECT a.id, a.appointment_date, a.amount, a.status,
               p.full_name as patient_name, t.full_name as therapist_name
        FROM appointments a
        JOIN users p ON a.patient_id = p.id
        JOIN users t ON a.therapist_id = t.id
        WHERE a.status = 'completed' 
        AND a.appointment_date BETWEEN ? AND ?
        ORDER BY a.appointment_date DESC
    ";

    // Summary
    $sum_query = "
        SELECT 
            COUNT(*) as transaction_count,
            SUM(amount) as total_revenue,
            AVG(amount) as avg_transaction
        FROM appointments 
        WHERE status = 'completed' AND appointment_date BETWEEN ? AND ?
    ";
    
    $stmt = $conn->prepare($sum_query);
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $summary = $stmt->get_result()->fetch_assoc();

} elseif ($report_type == 'users') {
    // USER REGISTRATION REPORT
    $query = "
        SELECT id, full_name, email, role, created_at, is_active
        FROM users
        WHERE created_at BETWEEN ? AND ?
        ORDER BY created_at DESC
    ";

    // Summary
    $sum_query = "
        SELECT 
            COUNT(*) as total_new,
            SUM(CASE WHEN role='patient' THEN 1 ELSE 0 END) as new_patients,
            SUM(CASE WHEN role='therapist' THEN 1 ELSE 0 END) as new_therapists
        FROM users
        WHERE created_at BETWEEN ? AND ?
    ";
    
    $stmt = $conn->prepare($sum_query);
    $stmt->bind_param("ss", $start_ts, $end_ts);
    $stmt->execute();
    $summary = $stmt->get_result()->fetch_assoc();
}

// Fetch Data Rows
$stmt = $conn->prepare($query);
if ($report_type == 'users') {
    $stmt->bind_param("ss", $start_ts, $end_ts);
} else {
    $stmt->bind_param("ss", $start_date, $end_date);
}
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

// --- HANDLE CSV EXPORT ---
if ($export == 'csv') {
    $filename = "report_" . $report_type . "_" . date('Ymd') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    // Add Headers based on type
    if ($report_type == 'appointments') {
        fputcsv($output, ['ID', 'Date', 'Time', 'Patient', 'Therapist', 'Status', 'Fee']);
        foreach ($data as $row) {
            fputcsv($output, [$row['id'], $row['appointment_date'], $row['appointment_time'], $row['patient_name'], $row['therapist_name'], $row['status'], $row['amount']]);
        }
    } elseif ($report_type == 'financial') {
        fputcsv($output, ['ID', 'Date', 'Patient', 'Therapist', 'Revenue']);
        foreach ($data as $row) {
            fputcsv($output, [$row['id'], $row['appointment_date'], $row['patient_name'], $row['therapist_name'], $row['amount']]);
        }
    } elseif ($report_type == 'users') {
        fputcsv($output, ['ID', 'Name', 'Email', 'Role', 'Joined Date', 'Status']);
        foreach ($data as $row) {
            fputcsv($output, [$row['id'], $row['full_name'], $row['email'], $row['role'], $row['created_at'], $row['is_active'] ? 'Active' : 'Inactive']);
        }
    }
    
    fclose($output);
    exit();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - MindCare Admin</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #5d9cec;
            --secondary-color: #3867d6;
            --dark-color: #2d3748;
            --light-color: #f8f9fa;
            --border-radius: 16px;
            --transition: all 0.3s ease;
        }

        body { font-family: 'Poppins', sans-serif; background: #f5f7fa; color: var(--dark-color); }

        /* Layout */
        .admin-container { max-width: 1600px; margin: 0 auto; padding: 0; }
        .admin-sidebar { position: fixed; left: 0; top: 0; bottom: 0; width: 250px; background: var(--dark-color); color: white; padding: 1.5rem 0; overflow-y: auto; z-index: 1000; }
        .admin-main { margin-left: 250px; padding: 2rem; }

        /* Sidebar Styles (Reused) */
        .sidebar-logo { padding: 0 1.5rem 1.5rem; border-bottom: 1px solid #495057; margin-bottom: 1rem; font-size: 1.2rem; font-weight: 700; color: white; display: flex; align-items: center; gap: 10px; }
        .sidebar-menu { list-style: none; padding: 0; }
        .sidebar-menu a { display: flex; align-items: center; gap: 10px; padding: 0.8rem 1.5rem; color: #b3b3b3; text-decoration: none; transition: 0.3s; }
        .sidebar-menu a:hover, .sidebar-menu a.active { background: rgba(255,255,255,0.1); color: white; border-left: 4px solid var(--primary-color); }
        .admin-profile { padding: 1.5rem; border-top: 1px solid #495057; margin-top: 1rem; }
        .admin-profile-info { display: flex; align-items: center; gap: 1rem; }
        .admin-avatar { width: 40px; height: 40px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); display: flex; align-items: center; justify-content: center; color: white; font-weight: 600; }

        /* Report Controls */
        .report-controls { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 2rem; }
        .report-form { display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 1rem; align-items: end; }
        .form-group label { display: block; font-size: 0.9rem; font-weight: 600; color: var(--secondary-color); margin-bottom: 0.5rem; }
        .form-control { width: 100%; padding: 0.8rem; border: 1px solid #e2e8f0; border-radius: 8px; font-family: inherit; }
        
        /* Summary Cards */
        .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .summary-card { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: 0 4px 15px rgba(0,0,0,0.05); text-align: center; border-bottom: 4px solid var(--primary-color); }
        .summary-value { font-size: 2rem; font-weight: 700; color: var(--dark-color); }
        .summary-label { font-size: 0.9rem; color: #778ca3; margin-top: 0.5rem; }

        /* Table */
        .report-table { width: 100%; border-collapse: collapse; background: white; border-radius: var(--border-radius); overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .report-table th { background: #f8f9fa; padding: 1rem; text-align: left; font-weight: 600; color: var(--secondary-color); border-bottom: 2px solid #eee; }
        .report-table td { padding: 1rem; border-bottom: 1px solid #eee; }
        .report-table tr:hover { background: #f8f9fa; }

        /* Buttons */
        .btn { padding: 0.8rem 1.5rem; border: none; border-radius: 8px; cursor: pointer; font-weight: 500; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; transition: var(--transition); }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-secondary { background: #e2e8f0; color: var(--dark-color); }
        .btn-success { background: #28a745; color: white; }

        /* Print Styles */
        @media print {
            .admin-sidebar, .report-controls, .no-print { display: none !important; }
            .admin-main { margin: 0; padding: 0; }
            .admin-container { max-width: 100%; }
            .summary-card { border: 1px solid #eee; box-shadow: none; }
            .report-table { box-shadow: none; border: 1px solid #eee; }
        }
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
                <li><a href="manage_users.php"><i class="fas fa-users"></i> Users</a></li>
                <li><a href="manage_therapists.php"><i class="fas fa-user-md"></i> Therapists</a></li>
                <li><a href="manage_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <?php if ($is_super_admin): ?>
                <li><a href="manage_admins.php"><i class="fas fa-user-shield"></i> Admins</a></li>
                <?php endif; ?>
                <li><a href="activity_log.php"><i class="fas fa-history"></i> Activity Log</a></li>
                <li><a href="reports.php" class="active"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
                <li style="margin-top: 2rem;"><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </div>

        <div class="admin-main">
            
            <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
                <h1 style="margin: 0; color: var(--secondary-color);"><i class="fas fa-file-alt"></i> Reports Center</h1>
                <div class="no-print">
                    <button onclick="window.print()" class="btn btn-secondary"><i class="fas fa-print"></i> Print</button>
                    <a href="?type=<?php echo $report_type; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&export=csv" class="btn btn-success"><i class="fas fa-download"></i> Export CSV</a>
                </div>
            </div>

            <div class="report-controls">
                <form method="GET" class="report-form">
                    <div class="form-group">
                        <label>Report Type</label>
                        <select name="type" class="form-control">
                            <option value="appointments" <?php echo $report_type == 'appointments' ? 'selected' : ''; ?>>Appointment History</option>
                            <option value="financial" <?php echo $report_type == 'financial' ? 'selected' : ''; ?>>Financial Revenue</option>
                            <option value="users" <?php echo $report_type == 'users' ? 'selected' : ''; ?>>User Registration</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Start Date</label>
                        <input type="date" name="start_date" value="<?php echo $start_date; ?>" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>End Date</label>
                        <input type="date" name="end_date" value="<?php echo $end_date; ?>" class="form-control">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 5px;">Generate Report</button>
                    </div>
                </form>
            </div>

            <h3 style="margin-bottom: 1rem; color: #4a5568;">Summary (<?php echo date('M d', strtotime($start_date)) . " - " . date('M d', strtotime($end_date)); ?>)</h3>
            <div class="summary-grid">
                <?php if ($report_type == 'appointments'): ?>
                    <div class="summary-card">
                        <div class="summary-value"><?php echo $summary['total']; ?></div>
                        <div class="summary-label">Total Appointments</div>
                    </div>
                    <div class="summary-card" style="border-color: #28a745;">
                        <div class="summary-value"><?php echo $summary['completed']; ?></div>
                        <div class="summary-label">Completed</div>
                    </div>
                    <div class="summary-card" style="border-color: #ffc107;">
                        <div class="summary-value"><?php echo $summary['scheduled']; ?></div>
                        <div class="summary-label">Scheduled</div>
                    </div>
                    <div class="summary-card" style="border-color: #dc3545;">
                        <div class="summary-value"><?php echo $summary['cancelled']; ?></div>
                        <div class="summary-label">Cancelled</div>
                    </div>

                <?php elseif ($report_type == 'financial'): ?>
                    <div class="summary-card" style="border-color: #28a745;">
                        <div class="summary-value">$<?php echo number_format($summary['total_revenue'], 2); ?></div>
                        <div class="summary-label">Total Revenue</div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-value"><?php echo $summary['transaction_count']; ?></div>
                        <div class="summary-label">Completed Transactions</div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-value">$<?php echo number_format($summary['avg_transaction'], 2); ?></div>
                        <div class="summary-label">Average per Session</div>
                    </div>

                <?php elseif ($report_type == 'users'): ?>
                    <div class="summary-card">
                        <div class="summary-value"><?php echo $summary['total_new']; ?></div>
                        <div class="summary-label">Total New Users</div>
                    </div>
                    <div class="summary-card" style="border-color: #17a2b8;">
                        <div class="summary-value"><?php echo $summary['new_patients']; ?></div>
                        <div class="summary-label">New Patients</div>
                    </div>
                    <div class="summary-card" style="border-color: #28a745;">
                        <div class="summary-value"><?php echo $summary['new_therapists']; ?></div>
                        <div class="summary-label">New Therapists</div>
                    </div>
                <?php endif; ?>
            </div>

            <h3 style="margin-bottom: 1rem; color: #4a5568;">Detailed Data</h3>
            <div style="overflow-x: auto;">
                <table class="report-table">
                    <thead>
                        <?php if ($report_type == 'appointments'): ?>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Patient</th>
                                <th>Therapist</th>
                                <th>Status</th>
                                <th>Fee</th>
                            </tr>
                        <?php elseif ($report_type == 'financial'): ?>
                            <tr>
                                <th>Date</th>
                                <th>Patient</th>
                                <th>Therapist</th>
                                <th>Revenue</th>
                            </tr>
                        <?php elseif ($report_type == 'users'): ?>
                            <tr>
                                <th>Date Joined</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                            </tr>
                        <?php endif; ?>
                    </thead>
                    <tbody>
                        <?php if (empty($data)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 2rem; color: #999;">No records found for this period.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($data as $row): ?>
                                <tr>
                                    <?php if ($report_type == 'appointments'): ?>
                                        <td><?php echo date('M d, Y', strtotime($row['appointment_date'])); ?></td>
                                        <td><?php echo date('g:i A', strtotime($row['appointment_time'])); ?></td>
                                        <td><?php echo htmlspecialchars($row['patient_name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['therapist_name']); ?></td>
                                        <td><span style="text-transform: capitalize; font-weight: 500; color: <?php echo ($row['status']=='cancelled'?'red':($row['status']=='completed'?'green':'#666')); ?>"><?php echo $row['status']; ?></span></td>
                                        <td>$<?php echo number_format($row['amount'], 2); ?></td>
                                    
                                    <?php elseif ($report_type == 'financial'): ?>
                                        <td><?php echo date('M d, Y', strtotime($row['appointment_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($row['patient_name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['therapist_name']); ?></td>
                                        <td style="color: green; font-weight: 600;">$<?php echo number_format($row['amount'], 2); ?></td>
                                    
                                    <?php elseif ($report_type == 'users'): ?>
                                        <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                        <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                                        <td><span style="text-transform: capitalize;"><?php echo $row['role']; ?></span></td>
                                        <td><?php echo $row['is_active'] ? 'Active' : 'Inactive'; ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>

</body>
</html>