<?php
session_start();

// 1. Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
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

// 2. Identify User Role
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role']; // 'patient' or 'therapist'

$message = "";
$error = "";

// Handle actions
$action = isset($_GET['action']) ? $_GET['action'] : '';
$appointment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

switch ($action) {
    case 'complete':
        // Only therapists can complete appointments
        if ($appointment_id && $role == 'therapist') {
            $update = $conn->prepare("UPDATE appointments SET status = 'completed' WHERE id = ? AND therapist_id = ?");
            $update->bind_param("ii", $appointment_id, $user_id);
            
            if ($update->execute()) {
                $message = "Appointment marked as completed!";
            } else {
                $error = "Error completing appointment.";
            }
            $update->close();
        }
        break;
        
    case 'cancel':
        if ($appointment_id) {
            $reason = isset($_POST['cancel_reason']) ? trim($_POST['cancel_reason']) : '';
            
            // Query depends on role
            if ($role == 'therapist') {
                $update = $conn->prepare("UPDATE appointments SET status = 'cancelled', notes = CONCAT(IFNULL(notes, ''), '\nCancellation Reason: ', ?) WHERE id = ? AND therapist_id = ?");
            } else {
                $update = $conn->prepare("UPDATE appointments SET status = 'cancelled', notes = CONCAT(IFNULL(notes, ''), '\nCancellation Reason: ', ?) WHERE id = ? AND patient_id = ?");
            }
            
            $update->bind_param("sii", $reason, $appointment_id, $user_id);
            
            if ($update->execute()) {
                $message = "Appointment cancelled!";
            } else {
                $error = "Error cancelling appointment.";
            }
            $update->close();
        }
        break;
        
    case 'reschedule':
        if ($appointment_id && $_SERVER['REQUEST_METHOD'] == 'POST') {
            $new_date = $_POST['new_date'];
            $new_time = $_POST['new_time'];
            
            if ($role == 'therapist') {
                $update = $conn->prepare("UPDATE appointments SET appointment_date = ?, appointment_time = ?, status = 'scheduled' WHERE id = ? AND therapist_id = ?");
            } else {
                $update = $conn->prepare("UPDATE appointments SET appointment_date = ?, appointment_time = ?, status = 'scheduled' WHERE id = ? AND patient_id = ?");
            }

            $update->bind_param("ssii", $new_date, $new_time, $appointment_id, $user_id);
            
            if ($update->execute()) {
                $message = "Appointment rescheduled successfully!";
            } else {
                $error = "Error rescheduling appointment.";
            }
            $update->close();
        }
        break;
}

// Get filter parameters
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'upcoming';

// 3. Build Query Based on Role
if ($role == 'therapist') {
    $query = "
        SELECT a.*, 
               u.full_name as other_name,
               u.email as other_email,
               u.phone as other_phone,
               'Patient' as other_role_label
        FROM appointments a
        JOIN users u ON a.patient_id = u.id
        WHERE a.therapist_id = ?
    ";
} else {
    $query = "
        SELECT a.*, 
               u.full_name as other_name,
               u.email as other_email,
               u.phone as other_phone,
               'Therapist' as other_role_label
        FROM appointments a
        JOIN users u ON a.therapist_id = u.id
        WHERE a.patient_id = ?
    ";
}

$params = [$user_id];
$types = "i";

// Apply Filters
if ($filter == 'upcoming') {
    $query .= " AND a.status = 'scheduled' AND (a.appointment_date >= CURDATE() OR (a.appointment_date = CURDATE() AND a.appointment_time >= CURTIME()))";
} elseif ($filter == 'past') {
    $query .= " AND (a.status IN ('completed', 'cancelled') OR (a.appointment_date < CURDATE()))";
}

$query .= " ORDER BY a.appointment_date " . ($filter == 'past' ? 'DESC' : 'ASC') . ", a.appointment_time ASC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$appointments = [];
while ($row = $result->fetch_assoc()) {
    $appointments[] = $row;
}

// 4. Get Statistics
if ($role == 'therapist') {
    $stats_sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as upcoming,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
        FROM appointments WHERE therapist_id = ?";
} else {
    $stats_sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as upcoming,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
        FROM appointments WHERE patient_id = ?";
}
$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments - MindCare Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Unified Design System */
        :root {
            --primary-color: #5d9cec;
            --secondary-color: #3867d6;
            --accent-color: #45aaf2;
            --success-color: #26de81;
            --warning-color: #fed330;
            --danger-color: #fc5c65;
            --light-color: #f8f9fa;
            --gray-color: #778ca3;
            --dark-color: #2d3748;
            --border-radius: 16px;
            --box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Poppins', sans-serif; background: #f5f7fa; color: var(--dark-color); line-height: 1.6; }

        /* Navbar */
        .emergency-banner { background: linear-gradient(135deg, #ff7675, #fd79a8); color: white; text-align: center; padding: 10px; font-weight: 500; }
        .emergency-banner a { color: white; font-weight: 700; text-decoration: underline; }
        
        .navbar { background: white; padding: 1rem 0; box-shadow: 0 4px 20px rgba(0,0,0,0.08); position: sticky; top: 0; z-index: 1000; }
        .nav-container { max-width: 1400px; margin: 0 auto; padding: 0 1rem; display: flex; justify-content: space-between; align-items: center; }
        .nav-logo { text-decoration: none; font-size: 1.5rem; font-weight: 700; color: var(--secondary-color); display: flex; align-items: center; gap: 10px; }
        .nav-links { list-style: none; display: flex; gap: 1.5rem; align-items: center; }
        .nav-links a { text-decoration: none; color: var(--dark-color); font-weight: 500; transition: var(--transition); }
        .nav-links a:hover { color: var(--primary-color); }
        .nav-links a.active { color: var(--primary-color); font-weight: 600; }

        /* Main Container */
        .container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
        
        /* Page Header */
        .page-header { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center; }
        .page-header h1 { color: var(--secondary-color); margin: 0; }
        .page-header p { color: var(--gray-color); margin-top: 0.5rem; }

        /* Stats Cards */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); text-align: center; border-bottom: 4px solid transparent; }
        .stat-card:nth-child(1) { border-color: var(--primary-color); }
        .stat-card:nth-child(2) { border-color: var(--success-color); }
        .stat-card:nth-child(3) { border-color: var(--gray-color); }
        .stat-value { font-size: 2rem; font-weight: 700; color: var(--dark-color); }
        .stat-label { color: var(--gray-color); font-size: 0.9rem; margin-top: 0.5rem; }

        /* Filter Tabs */
        .filter-tabs { display: flex; gap: 1rem; margin-bottom: 1.5rem; border-bottom: 2px solid #e2e8f0; padding-bottom: 1px; }
        .filter-tab { padding: 0.8rem 1.5rem; text-decoration: none; color: var(--gray-color); font-weight: 500; border-bottom: 3px solid transparent; transition: var(--transition); }
        .filter-tab:hover { color: var(--primary-color); }
        .filter-tab.active { color: var(--primary-color); border-bottom-color: var(--primary-color); }

        /* Appointments List */
        .appointment-card { background: white; border-radius: var(--border-radius); padding: 1.5rem; margin-bottom: 1rem; box-shadow: var(--box-shadow); border: 1px solid #f0f0f0; transition: var(--transition); display: grid; grid-template-columns: 1fr 2fr 1fr; align-items: center; gap: 1rem; }
        .appointment-card:hover { transform: translateY(-3px); border-color: var(--primary-color); }
        
        .appt-date { text-align: center; padding-right: 1.5rem; border-right: 1px solid #f0f0f0; }
        .date-day { font-size: 1.8rem; font-weight: 700; color: var(--primary-color); line-height: 1; }
        .date-month { font-size: 0.9rem; color: var(--gray-color); text-transform: uppercase; font-weight: 600; }
        .appt-time { font-size: 0.9rem; color: var(--dark-color); margin-top: 0.5rem; font-weight: 500; background: #f0f7ff; padding: 4px 8px; border-radius: 4px; display: inline-block; }

        .appt-info h3 { color: var(--secondary-color); margin-bottom: 0.25rem; font-size: 1.2rem; }
        .appt-role { font-size: 0.8rem; color: var(--gray-color); text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600; }
        .appt-details { display: flex; gap: 1rem; margin-top: 0.5rem; font-size: 0.9rem; color: var(--dark-color); }
        
        .status-badge { padding: 0.4rem 0.8rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600; display: inline-block; }
        .status-scheduled { background: #d4edda; color: #155724; }
        .status-completed { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        .appt-actions { display: flex; gap: 0.5rem; justify-content: flex-end; flex-wrap: wrap; }
        
        /* Buttons */
        .btn { padding: 0.6rem 1.2rem; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; border: none; cursor: pointer; font-family: inherit; font-weight: 500; transition: var(--transition); font-size: 0.9rem; }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { background: var(--secondary-color); }
        .btn-secondary { background: #edf2f7; color: var(--dark-color); }
        .btn-secondary:hover { background: #e2e8f0; }
        .btn-danger { background: #fff5f5; color: var(--danger-color); border: 1px solid #fed7d7; }
        .btn-danger:hover { background: var(--danger-color); color: white; }
        .btn-success { background: var(--success-color); color: white; }

        /* Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center; }
        .modal-content { background: white; padding: 2rem; border-radius: var(--border-radius); width: 90%; max-width: 500px; box-shadow: 0 20px 50px rgba(0,0,0,0.2); animation: slideUp 0.3s ease; }
        @keyframes slideUp { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        
        .form-group { margin-bottom: 1.2rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; }
        .form-control { width: 100%; padding: 0.8rem; border: 2px solid #e2e8f0; border-radius: 8px; font-family: inherit; }
        
        /* Footer */
        .footer { background: white; margin-top: 4rem; padding: 3rem 0; border-top: 1px solid #e2e8f0; text-align: center; color: var(--gray-color); }

        @media (max-width: 768px) {
            .appointment-card { grid-template-columns: 1fr; text-align: center; }
            .appt-date { border-right: none; border-bottom: 1px solid #f0f0f0; padding-right: 0; padding-bottom: 1rem; margin-bottom: 1rem; }
            .appt-actions { justify-content: center; }
            .page-header { flex-direction: column; text-align: center; gap: 1rem; }
        }
    </style>
</head>
<body>

    <div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately.</span>
    </div>

    <nav class="navbar">
        <div class="nav-container">
            <a href="patient_dashboard.php" class="nav-logo">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>
            <ul class="nav-links">
                <?php if ($role == 'patient'): ?>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="therapists.php"><i class="fas fa-user-md"></i> Find Therapists</a></li>
                    <li><a href="my_appointments.php" class="active"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Session Notes</a></li>
                    <li><a href="therapist_profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                <?php else: ?>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                    <li><a href="my_appointments.php" class="active"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
                    <li><a href="billing.php"><i class="fas fa-receipt"></i> Billing</a></li>
                    <li><a href="profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                <?php endif; ?>
                <li><a href="logout.php" class="btn btn-secondary">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="container">
        
        <div class="page-header">
            <div>
                <h1>My Appointments</h1>
                <p>Manage your upcoming sessions and view history.</p>
            </div>
            <?php if ($role == 'patient'): ?>
                <a href="book_appointment.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Book New
                </a>
            <?php endif; ?>
        </div>

        <?php if ($message): ?>
            <div style="background: #d4f7e0; color: #155724; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div style="background: #ffe0e0; color: #721c24; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total Sessions</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['upcoming']; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['completed']; ?></div>
                <div class="stat-label">Completed</div>
            </div>
        </div>

        <div class="filter-tabs">
            <a href="?filter=upcoming" class="filter-tab <?php echo $filter == 'upcoming' ? 'active' : ''; ?>">Upcoming</a>
            <a href="?filter=past" class="filter-tab <?php echo $filter == 'past' ? 'active' : ''; ?>">Past / History</a>
        </div>

        <?php if (empty($appointments)): ?>
            <div style="text-align: center; padding: 4rem; background: white; border-radius: 16px; border: 1px dashed #ccc;">
                <i class="fas fa-calendar-times" style="font-size: 3rem; color: #ddd; margin-bottom: 1rem;"></i>
                <h3 style="color: var(--secondary-color);">No appointments found</h3>
                <p style="color: var(--gray-color);">You don't have any <?php echo $filter; ?> appointments.</p>
                <?php if ($role == 'patient'): ?>
                    <a href="book_appointment.php" class="btn btn-primary" style="margin-top: 1rem;">Book Now</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php foreach ($appointments as $appt): ?>
                <div class="appointment-card">
                    <div class="appt-date">
                        <div class="date-day"><?php echo date('d', strtotime($appt['appointment_date'])); ?></div>
                        <div class="date-month"><?php echo date('M Y', strtotime($appt['appointment_date'])); ?></div>
                        <div class="appt-time"><i class="far fa-clock"></i> <?php echo date('g:i A', strtotime($appt['appointment_time'])); ?></div>
                    </div>

                    <div class="appt-info">
                        <div class="appt-role"><?php echo $appt['other_role_label']; ?></div>
                        <h3><?php echo htmlspecialchars($appt['other_name']); ?></h3>
                        
                        <div class="appt-details">
                            <span class="status-badge status-<?php echo $appt['status']; ?>">
                                <?php echo ucfirst($appt['status']); ?>
                            </span>
                            <?php if ($appt['session_type']): ?>
                                <span><i class="fas fa-video"></i> <?php echo ucfirst($appt['session_type']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="appt-actions">
                        <?php if ($appt['status'] == 'scheduled'): ?>
                            <button class="btn btn-primary btn-sm">
                                <i class="fas fa-video"></i> Join
                            </button>
                            
                            <button onclick="showReschedule(<?php echo $appt['id']; ?>)" class="btn btn-secondary btn-sm">
                                <i class="fas fa-clock"></i>
                            </button>
                            
                            <button onclick="showCancel(<?php echo $appt['id']; ?>)" class="btn btn-danger btn-sm">
                                <i class="fas fa-times"></i>
                            </button>

                            <?php if ($role == 'therapist'): ?>
                                <a href="?action=complete&id=<?php echo $appt['id']; ?>" class="btn btn-success btn-sm" onclick="return confirm('Mark as completed?')">
                                    <i class="fas fa-check"></i>
                                </a>
                            <?php endif; ?>
                        <?php else: ?>
                            <button class="btn btn-secondary" disabled>
                                <?php echo ucfirst($appt['status']); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

    </div>

    <div id="rescheduleModal" class="modal">
        <div class="modal-content">
            <h2 style="color: var(--secondary-color); margin-bottom: 1rem;">Reschedule Appointment</h2>
            <form method="POST" action="" id="rescheduleForm">
                <input type="hidden" name="appointment_id" id="res_id">
                <div class="form-group">
                    <label>New Date</label>
                    <input type="date" name="new_date" required class="form-control">
                </div>
                <div class="form-group">
                    <label>New Time</label>
                    <input type="time" name="new_time" required class="form-control">
                </div>
                <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
                    <button type="button" onclick="closeModal('rescheduleModal')" class="btn btn-secondary" style="flex:1">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="flex:1">Confirm</button>
                </div>
            </form>
        </div>
    </div>

    <div id="cancelModal" class="modal">
        <div class="modal-content">
            <h2 style="color: var(--danger-color); margin-bottom: 1rem;">Cancel Appointment</h2>
            <form method="POST" action="" id="cancelForm">
                <input type="hidden" name="appointment_id" id="cancel_id">
                <div class="form-group">
                    <label>Reason for Cancellation</label>
                    <textarea name="cancel_reason" rows="3" required class="form-control" placeholder="Please provide a reason..."></textarea>
                </div>
                <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
                    <button type="button" onclick="closeModal('cancelModal')" class="btn btn-secondary" style="flex:1">Keep It</button>
                    <button type="submit" class="btn btn-danger" style="flex:1">Confirm Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <footer class="footer">
        <p>&copy; 2024 MindCare Connect • Appointments Management</p>
    </footer>

    <script>
        function showReschedule(id) {
            document.getElementById('res_id').value = id;
            document.getElementById('rescheduleForm').action = '?action=reschedule&id=' + id;
            document.getElementById('rescheduleModal').style.display = 'flex';
        }

        function showCancel(id) {
            document.getElementById('cancel_id').value = id;
            document.getElementById('cancelForm').action = '?action=cancel&id=' + id;
            document.getElementById('cancelModal').style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal on outside click
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>
</html>