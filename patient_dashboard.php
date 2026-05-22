<?php
session_start();

// Check if user is logged in as patient
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patient') {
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

$patient_id = $_SESSION['user_id'];

// 1. Get patient appointments
$upcoming_appointments = [];
$past_appointments = [];

$appointment_query = $conn->prepare("
    SELECT a.*, u.full_name as therapist_name, t.specialization 
    FROM appointments a 
    JOIN users u ON a.therapist_id = u.id 
    LEFT JOIN therapists t ON u.id = t.user_id 
    WHERE a.patient_id = ? 
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
    LIMIT 10
");
$appointment_query->bind_param("i", $patient_id);
$appointment_query->execute();
$result = $appointment_query->get_result();

while ($row = $result->fetch_assoc()) {
    $appointment_datetime = strtotime($row['appointment_date'] . ' ' . $row['appointment_time']);
    $current_time = time();
    
    if ($appointment_datetime > $current_time && $row['status'] == 'scheduled') {
        $upcoming_appointments[] = $row;
    } else {
        $past_appointments[] = $row;
    }
}
$appointment_query->close();

// 2. Get Recent Session Notes (NEW FEATURE)
$recent_notes = [];
// Check if table exists first to avoid crash
$check_table = $conn->query("SHOW TABLES LIKE 'session_notes'");
if ($check_table->num_rows > 0) {
    $notes_query = $conn->prepare("
        SELECT sn.*, u.full_name as therapist_name, a.appointment_date
        FROM session_notes sn
        JOIN users u ON sn.therapist_id = u.id
        JOIN appointments a ON sn.appointment_id = a.id
        WHERE sn.patient_id = ?
        ORDER BY sn.created_at DESC
        LIMIT 3
    ");
    $notes_query->bind_param("i", $patient_id);
    $notes_query->execute();
    $notes_result = $notes_query->get_result();
    while ($row = $notes_result->fetch_assoc()) {
        $recent_notes[] = $row;
    }
    $notes_query->close();
}

// 3. Get recommended therapists
$recommended_therapists = [];
$therapist_query = $conn->prepare("
    SELECT u.id, u.full_name, u.profile_picture, t.specialization, t.years_experience, t.consultation_fee, t.bio 
    FROM users u 
    JOIN therapists t ON u.id = t.user_id 
    WHERE u.is_active = 1 AND t.is_verified_by_admin = 1 
    ORDER BY RAND() 
    LIMIT 4
");
$therapist_query->execute();
$therapist_result = $therapist_query->get_result();
while ($row = $therapist_result->fetch_assoc()) {
    $recommended_therapists[] = $row;
}
$therapist_query->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        .dashboard-container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
        .dashboard-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; padding: 1.5rem; background: white; border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,0.08); }
        .welcome-section h1 { color: #3867d6; margin-bottom: 0.5rem; }
        .welcome-section p { color: #778ca3; }
        .quick-actions { display: flex; gap: 1rem; }
        .dashboard-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 2rem; }
        .dashboard-card { background: white; border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,0.08); padding: 1.5rem; margin-bottom: 1.5rem; }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; padding-bottom: 0.75rem; border-bottom: 2px solid #f0f0f0; }
        .card-header h2 { color: #3867d6; font-size: 1.3rem; }
        
        .appointment-item { padding: 1rem; border: 1px solid #eee; border-radius: 16px; margin-bottom: 1rem; transition: all 0.3s; }
        .appointment-item:hover { border-color: #5d9cec; transform: translateY(-2px); }
        .appointment-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; }
        .therapist-name { font-weight: 600; color: #3867d6; }
        .appointment-date { display: flex; align-items: center; gap: 0.5rem; color: #778ca3; }
        .status-badge { padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; font-weight: 500; }
        .status-scheduled { background-color: #d4edda; color: #155724; }
        
        .therapist-card { padding: 1rem; border: 1px solid #eee; border-radius: 16px; margin-bottom: 1rem; display: flex; gap: 1rem; align-items: center; }
        .therapist-avatar { width: 60px; height: 60px; border-radius: 50%; background: linear-gradient(135deg, #5d9cec, #3867d6); display: flex; align-items: center; justify-content: center; color: white; font-size: 1.5rem; font-weight: 600; }
        .therapist-info h4 { margin-bottom: 0.25rem; color: #3867d6; }
        .therapist-specialty { font-size: 0.9rem; color: #778ca3; margin-bottom: 0.5rem; }
        .therapist-fee { color: #26de81; font-weight: 600; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; margin-top: 1rem; }
        .stat-item { text-align: center; padding: 1rem; background: #f8f9fa; border-radius: 16px; }
        .stat-number { font-size: 2rem; font-weight: 700; color: #5d9cec; line-height: 1; }
        .stat-label { font-size: 0.9rem; color: #778ca3; margin-top: 0.5rem; }
        
        /* Note Item Styles */
        .note-item { background: #fcfcfc; border-left: 4px solid #5d9cec; padding: 1rem; margin-bottom: 1rem; border-radius: 4px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .note-meta { font-size: 0.85rem; color: #888; margin-bottom: 0.5rem; display: flex; justify-content: space-between; }
        .note-preview { color: #555; font-size: 0.95rem; }

        /* Navbar */
        .navbar { background: white; padding: 1rem 0; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .nav-container { max-width: 1400px; margin: 0 auto; padding: 0 1rem; display: flex; justify-content: space-between; align-items: center; }
        .nav-logo { text-decoration: none; font-size: 1.5rem; font-weight: 700; color: #3867d6; display: flex; align-items: center; gap: 10px; }
        .nav-links { list-style: none; display: flex; gap: 1.5rem; }
        .nav-links a { text-decoration: none; color: #2d3748; font-weight: 500; }
        .nav-links a:hover { color: #5d9cec; }
        .btn { padding: 0.6rem 1.2rem; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; border: none; cursor: pointer; }
        .btn-primary { background: #5d9cec; color: white; }
        .btn-secondary { background: #edf2f7; color: #2d3748; }
        .btn-danger { background: #fc5c65; color: white; }
        .btn-small { padding: 0.4rem 0.8rem; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="emergency-banner" style="background: linear-gradient(135deg, #ff7675, #fd79a8); color: white; text-align: center; padding: 10px;">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php" style="color: white; font-weight: bold;">Emergency Resources</a> immediately.</span>
    </div>

    <nav class="navbar">
        <div class="nav-container">
            <a href="patient_dashboard.php" class="nav-logo">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>
            <ul class="nav-links">
                <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="therapists.php"><i class="fas fa-user-md"></i> Find Therapists</a></li>
                <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Session Notes</a></li>
                <li><a href="profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                <li><a href="logout.php" class="btn btn-secondary">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="dashboard-container">
        <div class="dashboard-header">
            <div class="welcome-section">
                <h1>Welcome back! 👋</h1>
                <p>Your mental wellness journey continues here. Here's what's happening today.</p>
            </div>
            <div class="quick-actions">
                <a href="book_appointment.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Book Appointment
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
                        <h2><i class="fas fa-calendar-alt"></i> Upcoming Appointments</h2>
                        <a href="my_appointments.php" class="btn btn-secondary btn-small">View All</a>
                    </div>
                    
                    <?php if (empty($upcoming_appointments)): ?>
                        <div style="text-align: center; padding: 2rem; color: #778ca3;">
                            <i class="fas fa-calendar-times" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                            <p>No upcoming appointments scheduled.</p>
                            <a href="book_appointment.php" class="btn btn-primary" style="margin-top: 1rem;">
                                Book Your First Session
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($upcoming_appointments as $appointment): ?>
                            <div class="appointment-item">
                                <div class="appointment-header">
                                    <div>
                                        <span class="therapist-name"><?php echo htmlspecialchars($appointment['therapist_name']); ?></span>
                                        <span style="color: #778ca3; margin-left: 1rem;">
                                            <?php echo htmlspecialchars($appointment['specialization']); ?>
                                        </span>
                                    </div>
                                    <span class="status-badge status-scheduled">
                                        <?php echo ucfirst($appointment['status']); ?>
                                    </span>
                                </div>
                                <div class="appointment-date">
                                    <i class="far fa-calendar"></i>
                                    <?php echo date('F j, Y', strtotime($appointment['appointment_date'])); ?>
                                    at <?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?>
                                </div>
                                <div style="margin-top: 0.75rem;">
                                    <a href="#" class="btn btn-secondary btn-small"><i class="fas fa-video"></i> Join</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-file-medical-alt"></i> Recent Session Summaries</h2>
                        <a href="session_notes.php" class="btn btn-secondary btn-small">View All Notes</a>
                    </div>

                    <?php if (empty($recent_notes)): ?>
                        <div style="text-align: center; padding: 1.5rem; color: #778ca3;">
                            <p>No session notes available yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recent_notes as $note): ?>
                            <div class="note-item">
                                <div class="note-meta">
                                    <span><i class="fas fa-user-md"></i> <?php echo htmlspecialchars($note['therapist_name']); ?></span>
                                    <span><?php echo date('M d, Y', strtotime($note['appointment_date'])); ?></span>
                                </div>
                                <div class="note-preview">
                                    <?php 
                                    // Truncate content
                                    $content = $note['content'];
                                    echo htmlspecialchars(strlen($content) > 100 ? substr($content, 0, 100) . "..." : $content); 
                                    ?>
                                </div>
                                <?php if($note['homework_assigned']): ?>
                                    <div style="margin-top:0.5rem; font-size:0.85rem; color:#5d9cec;">
                                        <i class="fas fa-book"></i> Homework assigned
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-star"></i> Recommended Therapists</h2>
                        <a href="therapists.php" class="btn btn-secondary btn-small">Browse All</a>
                    </div>
                    <?php foreach ($recommended_therapists as $therapist): ?>
                        <div class="therapist-card">
                            <div class="therapist-avatar">
                                <?php echo strtoupper(substr($therapist['full_name'], 0, 1)); ?>
                            </div>
                            <div class="therapist-info">
                                <h4><?php echo htmlspecialchars($therapist['full_name']); ?></h4>
                                <div class="therapist-specialty">
                                    <?php echo htmlspecialchars($therapist['specialization']); ?> • 
                                    <?php echo $therapist['years_experience']; ?> years exp
                                </div>
                            </div>
                            <div style="margin-left: auto;">
                                <a href="therapist_profile.php?id=<?php echo $therapist['id']; ?>" class="btn btn-primary btn-small">Profile</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-chart-bar"></i> Your Stats</h2>
                    </div>
                    <div class="stats-grid">
                        <div class="stat-item">
                            <div class="stat-number"><?php echo count($upcoming_appointments); ?></div>
                            <div class="stat-label">Upcoming</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number"><?php echo count($past_appointments); ?></div>
                            <div class="stat-label">Completed</div>
                        </div>
                    </div>
                </div>

                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                        <a href="book_appointment.php" class="btn btn-primary" style="justify-content: flex-start;">
                            <i class="fas fa-plus-circle"></i> Book New Appointment
                        </a>
                        <a href="session_notes.php" class="btn btn-secondary" style="justify-content: flex-start;">
                            <i class="fas fa-file-medical"></i> View Session Notes
                        </a>
                        <a href="my_appointments.php" class="btn btn-secondary" style="justify-content: flex-start;">
                            <i class="fas fa-history"></i> Appointment History
                        </a>
                        <a href="therapists.php" class="btn btn-secondary" style="justify-content: flex-start;">
                            <i class="fas fa-search"></i> Find More Therapists
                        </a>
                        <a href="emergency.php" class="btn btn-danger" style="justify-content: flex-start;">
                            <i class="fas fa-exclamation-circle"></i> Emergency Resources
                        </a>
                    </div>
                </div>

                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-heart"></i> Wellness Tips</h2>
                    </div>
                    <div style="color: #778ca3;">
                        <p style="margin-bottom: 1rem;">
                            <strong>Mindfulness:</strong> Take 5 minutes today to focus on your breathing.
                        </p>
                        <p>
                            <strong>Self-Care:</strong> Schedule time for activities you enjoy this week.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <footer style="margin-top: 3rem; text-align: center; color: #888;">
        <p>&copy; 2024 MindCare Connect • Patient Dashboard</p>
    </footer>

</body>
</html>