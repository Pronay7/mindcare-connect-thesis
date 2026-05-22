<?php
session_start();

// Check if user is logged in as therapist
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'therapist') {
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

// Get therapist details
$therapist_id = $_SESSION['user_id'];
$therapist_details = [];
$verification_status = "pending";

$therapist_query = $conn->prepare("
    SELECT u.*, t.* FROM users u 
    JOIN therapists t ON u.id = t.user_id 
    WHERE u.id = ?
");
$therapist_query->bind_param("i", $therapist_id);
$therapist_query->execute();
$result = $therapist_query->get_result();
if ($result->num_rows == 1) {
    $therapist_details = $result->fetch_assoc();
    $verification_status = $therapist_details['is_verified_by_admin'] ? 'verified' : 'pending';
}
$therapist_query->close();

// Get upcoming appointments
$upcoming_appointments = [];
$appointment_query = $conn->prepare("
    SELECT a.*, u.full_name as patient_name, u.email as patient_email 
    FROM appointments a 
    JOIN users u ON a.patient_id = u.id 
    WHERE a.therapist_id = ? AND a.status = 'scheduled' AND a.appointment_date >= CURDATE()
    ORDER BY a.appointment_date, a.appointment_time
    LIMIT 10
");
$appointment_query->bind_param("i", $therapist_id);
$appointment_query->execute();
$result = $appointment_query->get_result();
while ($row = $result->fetch_assoc()) {
    $upcoming_appointments[] = $row;
}
$appointment_query->close();

// Get appointment statistics
$stats_query = $conn->prepare("
    SELECT 
        COUNT(*) as total_appointments,
        SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
    FROM appointments 
    WHERE therapist_id = ?
");
$stats_query->bind_param("i", $therapist_id);
$stats_query->execute();
$stats_result = $stats_query->get_result();
$stats = $stats_result->fetch_assoc();
$stats_query->close();

// Get recent patients
$recent_patients = [];
$patients_query = $conn->prepare("
    SELECT DISTINCT u.id, u.full_name, u.email, MAX(a.appointment_date) as last_session
    FROM appointments a 
    JOIN users u ON a.patient_id = u.id 
    WHERE a.therapist_id = ? 
    GROUP BY u.id, u.full_name, u.email
    ORDER BY last_session DESC
    LIMIT 5
");
$patients_query->bind_param("i", $therapist_id);
$patients_query->execute();
$patients_result = $patients_query->get_result();
while ($row = $patients_result->fetch_assoc()) {
    $recent_patients[] = $row;
}
$patients_query->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Therapist Dashboard - MindCare Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        /* Shared Styles */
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

        /* Navbar & Banner */
        .emergency-banner { background: linear-gradient(135deg, #ff7675, #fd79a8); color: white; text-align: center; padding: 10px; font-weight: 500; }
        .emergency-banner a { color: white; font-weight: 700; text-decoration: underline; }
        
        .navbar { background: white; padding: 1rem 0; box-shadow: 0 4px 20px rgba(0,0,0,0.08); position: sticky; top: 0; z-index: 1000; }
        .nav-container { max-width: 1400px; margin: 0 auto; padding: 0 1rem; display: flex; justify-content: space-between; align-items: center; }
        .nav-logo { text-decoration: none; font-size: 1.5rem; font-weight: 700; color: var(--secondary-color); display: flex; align-items: center; gap: 10px; }
        .nav-links { list-style: none; display: flex; gap: 1.5rem; align-items: center; }
        .nav-links a { text-decoration: none; color: var(--dark-color); font-weight: 500; transition: var(--transition); }
        .nav-links a:hover { color: var(--primary-color); }
        .nav-links a.active { color: var(--primary-color); font-weight: 600; }
        
        /* Buttons */
        .btn { padding: 0.6rem 1.2rem; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; border: none; cursor: pointer; font-family: inherit; font-weight: 500; transition: var(--transition); font-size: 0.95rem; }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { background: var(--secondary-color); transform: translateY(-2px); }
        .btn-secondary { background: #edf2f7; color: var(--dark-color); }
        .btn-secondary:hover { background: #e2e8f0; }
        .btn-danger { background: #fff5f5; color: var(--danger-color); border: 1px solid #fed7d7; }
        .btn-danger:hover { background: var(--danger-color); color: white; }
        .btn-small { padding: 0.4rem 0.8rem; font-size: 0.85rem; }

        /* Dashboard Layout */
        .dashboard-container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
        
        .dashboard-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding: 2rem; background: white; border-radius: var(--border-radius); box-shadow: var(--box-shadow); }
        .welcome-section h1 { color: var(--secondary-color); margin-bottom: 0.5rem; font-size: 1.8rem; display: flex; align-items: center; gap: 10px; }
        .welcome-section p { color: var(--gray-color); }
        
        .verification-badge { font-size: 0.8rem; padding: 0.3rem 0.8rem; border-radius: 20px; font-weight: 600; display: inline-flex; align-items: center; gap: 5px; vertical-align: middle; }
        .badge-verified { background: #d4edda; color: #155724; }
        .badge-pending { background: #fff3cd; color: #856404; }

        .dashboard-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 2rem; }
        
        .dashboard-card { background: white; border-radius: var(--border-radius); box-shadow: var(--box-shadow); padding: 1.5rem; margin-bottom: 1.5rem; }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; padding-bottom: 0.8rem; border-bottom: 2px solid #f0f0f0; }
        .card-header h2 { color: var(--secondary-color); font-size: 1.3rem; margin: 0; }

        /* Stats Cards */
        .stats-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; }
        .stat-card { background: #f8f9fa; padding: 1.2rem; border-radius: 12px; text-align: center; border: 1px solid #eee; transition: var(--transition); }
        .stat-card:hover { transform: translateY(-3px); border-color: var(--primary-color); }
        .stat-number { font-size: 2rem; font-weight: 700; color: var(--primary-color); line-height: 1; }
        .stat-label { font-size: 0.9rem; color: var(--gray-color); margin-top: 0.5rem; }

        /* Lists */
        .appointment-item { padding: 1rem; border: 1px solid #eee; border-radius: 12px; margin-bottom: 1rem; transition: var(--transition); background: white; }
        .appointment-item:hover { border-color: var(--primary-color); transform: translateY(-2px); box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
        
        .patient-item { display: flex; align-items: center; gap: 1rem; padding: 1rem; border-bottom: 1px solid #f0f0f0; transition: var(--transition); }
        .patient-item:last-child { border-bottom: none; }
        .patient-item:hover { background: #f8f9fa; border-radius: 8px; }
        
        .patient-avatar { width: 45px; height: 45px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 1.1rem; }

        /* Footer */
        .footer { background: white; margin-top: 4rem; padding: 3rem 0; border-top: 1px solid #e2e8f0; text-align: center; color: var(--gray-color); }

        @media (max-width: 900px) { .dashboard-grid { grid-template-columns: 1fr; } .dashboard-header { flex-direction: column; text-align: center; gap: 1rem; } }
    </style>
</head>
<body>
    <div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately. This platform is not for emergencies.</span>
    </div>

    <nav class="navbar">
        <div class="nav-container">
            <a href="dashboard.php" class="nav-logo">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>
            <ul class="nav-links">
                <li><a href="dashboard.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
                <li><a href="billing.php"><i class="fas fa-receipt"></i> Billing</a></li>
                <li><a href="therapist_profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                <li><a href="logout.php" class="btn btn-secondary">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="dashboard-container">
        <div class="dashboard-header">
            <div class="welcome-section">
                <h1>
                    Welcome, Dr. <?php echo htmlspecialchars($therapist_details['full_name']); ?>
                    <span class="verification-badge badge-<?php echo $verification_status; ?>">
                        <i class="fas fa-<?php echo $verification_status == 'verified' ? 'check-circle' : 'clock'; ?>"></i>
                        <?php echo ucfirst($verification_status); ?>
                    </span>
                </h1>
                <p>
                    <?php echo htmlspecialchars($therapist_details['specialization']); ?> • 
                    <?php echo $therapist_details['years_experience']; ?> years experience
                </p>
            </div>
            <div style="display: flex; gap: 1rem;">
                <a href="manage_availability.php" class="btn btn-primary">
                    <i class="fas fa-calendar-plus"></i> Set Availability
                </a>
                <a href="emergency.php" class="btn btn-danger">
                    <i class="fas fa-exclamation-triangle"></i> Emergency
                </a>
            </div>
        </div>

        <div class="dashboard-grid">
            <div>
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-calendar-day"></i> Upcoming Schedule</h2>
                        <a href="my_appointments.php" class="btn btn-secondary btn-small">View All</a>
                    </div>
                    
                    <?php if (empty($upcoming_appointments)): ?>
                        <div style="text-align: center; padding: 2rem; color: var(--gray-color);">
                            <i class="fas fa-calendar-check" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                            <p>No appointments scheduled for today.</p>
                        </div>
                    <?php else: ?>
                        <div style="max-height: 500px; overflow-y: auto;">
                            <?php foreach ($upcoming_appointments as $appointment): ?>
                                <div class="appointment-item">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                                        <div>
                                            <h4 style="margin: 0; color: var(--secondary-color);"><?php echo htmlspecialchars($appointment['patient_name']); ?></h4>
                                            <p style="margin: 0; font-size: 0.9rem; color: var(--gray-color);">
                                                <i class="far fa-envelope"></i> <?php echo $appointment['patient_email']; ?>
                                            </p>
                                        </div>
                                        <div style="text-align: right;">
                                            <div style="font-weight: 700; font-size: 1.1rem; color: var(--dark-color);">
                                                <?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?>
                                            </div>
                                            <div style="color: var(--gray-color); font-size: 0.85rem;">
                                                <?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.5rem; margin-top: 1rem;">
                                        <a href="#" class="btn btn-primary btn-small">
                                            <i class="fas fa-video"></i> Start
                                        </a>
                                        <a href="session_notes.php?appointment=<?php echo $appointment['id']; ?>" class="btn btn-secondary btn-small">
                                            <i class="fas fa-file-medical"></i> Notes
                                        </a>
                                        <a href="my_appointments.php?action=reschedule&id=<?php echo $appointment['id']; ?>" class="btn btn-secondary btn-small">
                                            <i class="fas fa-clock"></i> Reschedule
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-users"></i> Recent Patients</h2>
                        <a href="my_patients.php" class="btn btn-secondary btn-small">View All</a>
                    </div>
                    
                    <?php if (empty($recent_patients)): ?>
                        <p style="text-align: center; color: var(--gray-color); padding: 1rem;">No patient history found.</p>
                    <?php else: ?>
                        <?php foreach ($recent_patients as $patient): ?>
                            <div class="patient-item">
                                <div class="patient-avatar">
                                    <?php echo strtoupper(substr($patient['full_name'], 0, 1)); ?>
                                </div>
                                <div style="flex-grow: 1;">
                                    <div style="font-weight: 600; color: var(--dark-color);"><?php echo htmlspecialchars($patient['full_name']); ?></div>
                                    <div style="color: var(--gray-color); font-size: 0.85rem;">
                                        Last seen: <?php echo date('M j, Y', strtotime($patient['last_session'])); ?>
                                    </div>
                                </div>
                                <a href="my_patients.php?id=<?php echo $patient['id']; ?>" class="btn btn-secondary btn-small">
                                    View
                                </a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-chart-line"></i> Practice Overview</h2>
                    </div>
                    
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['total_appointments']; ?></div>
                            <div class="stat-label">Total Sessions</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['scheduled']; ?></div>
                            <div class="stat-label">Upcoming</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['completed']; ?></div>
                            <div class="stat-label">Completed</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $stats['cancelled']; ?></div>
                            <div class="stat-label">Cancelled</div>
                        </div>
                    </div>
                </div>

                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
                    </div>
                    
                    <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                        <a href="manage_availability.php" class="btn btn-primary" style="justify-content: flex-start; text-align: left;">
                            <i class="fas fa-calendar-alt"></i> Update Availability
                        </a>
                        <a href="profile.php" class="btn btn-secondary" style="justify-content: flex-start; text-align: left;">
                            <i class="fas fa-edit"></i> Edit Profile
                        </a>
                        <a href="session_notes.php" class="btn btn-secondary" style="justify-content: flex-start; text-align: left;">
                            <i class="fas fa-file-medical-alt"></i> Session Notes
                        </a>
                        <a href="billing.php" class="btn btn-secondary" style="justify-content: flex-start; text-align: left;">
                            <i class="fas fa-dollar-sign"></i> Billing & Payments
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <footer class="footer" style="margin-top: 3rem; text-align: center; color: var(--gray-color); padding-bottom: 2rem;">
        <p>&copy; 2024 MindCare Connect • Therapist Portal • License #<?php echo htmlspecialchars($therapist_details['license_number']); ?></p>
    </footer>

</body>
</html>