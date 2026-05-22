<?php
session_start();

// 1. Check if user is logged in as therapist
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

$therapist_id = $_SESSION['user_id'];
$message = "";
$error = "";

// 2. Verify Therapist Status
$therapist_check = $conn->prepare("SELECT is_verified_by_admin FROM therapists WHERE user_id = ?");
$therapist_check->bind_param("i", $therapist_id);
$therapist_check->execute();
$therapist_data = $therapist_check->get_result()->fetch_assoc();
$therapist_check->close();

if (!$therapist_data || !$therapist_data['is_verified_by_admin']) {
    $error = "Your account is pending verification. Access to patient data is restricted.";
}

// 3. Handle Filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// 4. Fetch Patients Data
$query = "
    SELECT 
        u.id as patient_id,
        u.full_name,
        u.email,
        u.phone,
        u.date_of_birth,
        u.gender,
        u.created_at as joined_date,
        COUNT(a.id) as total_sessions,
        SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed_sessions,
        SUM(CASE WHEN a.status = 'scheduled' THEN 1 ELSE 0 END) as upcoming_sessions,
        MAX(a.appointment_date) as last_session_date
    FROM users u
    INNER JOIN appointments a ON u.id = a.patient_id
    WHERE a.therapist_id = ? AND u.role = 'patient'
";

$params = [$therapist_id];
$types = "i";

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
    $search_param = "%" . $search . "%";
    $params = array_merge($params, [$search_param, $search_param]);
    $types .= "ss";
}

// Active = Has upcoming appointments
if ($status_filter == 'active') {
    $query .= " AND EXISTS (SELECT 1 FROM appointments WHERE patient_id = u.id AND therapist_id = ? AND status = 'scheduled')";
    $params[] = $therapist_id;
    $types .= "i";
} elseif ($status_filter == 'completed') {
    $query .= " AND NOT EXISTS (SELECT 1 FROM appointments WHERE patient_id = u.id AND therapist_id = ? AND status = 'scheduled')";
    $params[] = $therapist_id;
    $types .= "i";
}

$query .= " GROUP BY u.id ORDER BY last_session_date DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$patients = [];
while ($row = $result->fetch_assoc()) {
    $patients[] = $row;
}

// 5. Get Stats
$stats_query = $conn->prepare("
    SELECT COUNT(DISTINCT patient_id) as total FROM appointments WHERE therapist_id = ?
");
$stats_query->bind_param("i", $therapist_id);
$stats_query->execute();
$stats = $stats_query->get_result()->fetch_assoc();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Patients - MindCare Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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

        /* Navbar */
        .emergency-banner { background: linear-gradient(135deg, #ff7675, #fd79a8); color: white; text-align: center; padding: 10px; font-weight: 500; }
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
        .btn-accent { background: var(--success-color); color: white; }

        /* Layout */
        .container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
        
        .page-header { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center; }
        .page-header h1 { color: var(--secondary-color); margin: 0; font-size: 1.8rem; }
        .page-header p { color: var(--gray-color); margin-top: 0.5rem; }

        /* Stats & Filters */
        .top-controls { display: grid; grid-template-columns: 1fr 2fr; gap: 2rem; margin-bottom: 2rem; align-items: end; }
        
        .stat-box { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); text-align: center; display: flex; justify-content: space-between; align-items: center; }
        .stat-info h3 { margin: 0; font-size: 2rem; color: var(--primary-color); }
        .stat-info p { margin: 0; color: var(--gray-color); font-size: 0.9rem; }
        
        .filter-bar { background: white; padding: 1rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); display: flex; gap: 1rem; align-items: center; }
        .filter-tabs { display: flex; gap: 0.5rem; }
        .filter-tab { padding: 0.5rem 1rem; border-radius: 20px; font-size: 0.9rem; font-weight: 500; color: var(--gray-color); text-decoration: none; transition: var(--transition); }
        .filter-tab:hover { background: #f0f7ff; color: var(--primary-color); }
        .filter-tab.active { background: var(--primary-color); color: white; }
        
        .search-box { flex-grow: 1; position: relative; }
        .search-box input { width: 100%; padding: 0.8rem 1rem 0.8rem 2.5rem; border: 2px solid #e2e8f0; border-radius: 8px; font-family: inherit; font-size: 0.95rem; }
        .search-box i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #a0aec0; }

        /* Patient Grid */
        .patients-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 1.5rem; }
        
        .patient-card { background: white; border-radius: var(--border-radius); overflow: hidden; box-shadow: var(--box-shadow); transition: var(--transition); border: 1px solid #f0f0f0; }
        .patient-card:hover { transform: translateY(-5px); border-color: var(--primary-color); }
        
        .card-header { padding: 1.5rem; background: linear-gradient(to right, #f8f9fa, white); display: flex; align-items: center; gap: 1rem; border-bottom: 1px solid #f0f0f0; }
        .patient-avatar { width: 60px; height: 60px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white; font-size: 1.5rem; font-weight: 700; display: flex; align-items: center; justify-content: center; }
        .patient-meta h3 { margin: 0 0 0.25rem 0; color: var(--dark-color); font-size: 1.1rem; }
        .patient-meta p { margin: 0; color: var(--gray-color); font-size: 0.85rem; }
        
        .card-body { padding: 1.5rem; }
        
        .stats-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem; padding-bottom: 1.5rem; border-bottom: 1px solid #f0f0f0; }
        .mini-stat { text-align: center; }
        .mini-stat span { display: block; font-size: 1.2rem; font-weight: 700; color: var(--secondary-color); }
        .mini-stat label { font-size: 0.75rem; color: var(--gray-color); text-transform: uppercase; letter-spacing: 0.5px; }
        
        .info-row { display: flex; justify-content: space-between; margin-bottom: 0.8rem; font-size: 0.9rem; }
        .info-label { color: var(--gray-color); }
        .info-value { font-weight: 500; color: var(--dark-color); }
        
        .card-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 0.8rem; margin-top: 1.5rem; }

        .empty-state { text-align: center; padding: 4rem; color: var(--gray-color); grid-column: 1 / -1; }
        
        /* Footer */
        .footer { background: white; margin-top: 4rem; padding: 3rem 0; border-top: 1px solid #e2e8f0; text-align: center; color: var(--gray-color); }

        @media (max-width: 900px) { .top-controls { grid-template-columns: 1fr; } .filter-bar { flex-direction: column; align-items: stretch; } }
    </style>
</head>
<body>

<div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately.</span>
    </div>

    <nav class="navbar">
        <div class="nav-container">
            <a href="dashboard.php" class="nav-logo">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>
            <ul class="nav-links">
                <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="my_patients.php" class="active"><i class="fas fa-users"></i> Patients</a></li>
                <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
                <li><a href="billing.php"><i class="fas fa-receipt"></i> Billing</a></li>
                <li><a href="therapist_profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                <li><a href="logout.php" class="btn btn-secondary">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="container">
        
        <div class="page-header">
            <div>
                <h1>My Patients</h1>
                <p>Manage your patient relationships and track progress.</p>
            </div>
            </div>

        <?php if ($error): ?>
            <div style="background: #ffe0e0; color: #721c24; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="top-controls">
            <div class="stat-box">
                <div class="stat-info">
                    <h3><?php echo $stats['total']; ?></h3>
                    <p>Total Patients</p>
                </div>
                <i class="fas fa-users" style="font-size: 2.5rem; color: #e2e8f0;"></i>
            </div>

            <div class="filter-bar">
                <div class="filter-tabs">
                    <a href="?status=all" class="filter-tab <?php echo $status_filter == 'all' ? 'active' : ''; ?>">All</a>
                    <a href="?status=active" class="filter-tab <?php echo $status_filter == 'active' ? 'active' : ''; ?>">Active</a>
                    <a href="?status=completed" class="filter-tab <?php echo $status_filter == 'completed' ? 'active' : ''; ?>">Past</a>
                </div>
                <form class="search-box" method="GET">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="Search patients..." value="<?php echo htmlspecialchars($search); ?>">
                    <input type="hidden" name="status" value="<?php echo $status_filter; ?>">
                </form>
            </div>
        </div>

        <?php if (empty($patients)): ?>
            <div class="empty-state">
                <i class="fas fa-user-slash" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"></i>
                <h3>No patients found</h3>
                <p>Try adjusting your search filters.</p>
            </div>
        <?php else: ?>
            <div class="patients-grid">
                <?php foreach ($patients as $patient): ?>
                    <div class="patient-card">
                        <div class="card-header">
                            <div class="patient-avatar">
                                <?php echo strtoupper(substr($patient['full_name'], 0, 1)); ?>
                            </div>
                            <div class="patient-meta">
                                <h3><?php echo htmlspecialchars($patient['full_name']); ?></h3>
                                <p><?php echo htmlspecialchars($patient['email']); ?></p>
                            </div>
                        </div>
                        
                        <div class="card-body">
                            <div class="stats-row">
                                <div class="mini-stat">
                                    <span><?php echo $patient['total_sessions']; ?></span>
                                    <label>Sessions</label>
                                </div>
                                <div class="mini-stat">
                                    <span><?php echo $patient['upcoming_sessions']; ?></span>
                                    <label>Upcoming</label>
                                </div>
                            </div>

                            <div class="info-row">
                                <span class="info-label"><i class="fas fa-venus-mars"></i> Gender</span>
                                <span class="info-value"><?php echo ucfirst($patient['gender'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label"><i class="fas fa-clock"></i> Last Visit</span>
                                <span class="info-value">
                                    <?php echo $patient['last_session_date'] ? date('M j, Y', strtotime($patient['last_session_date'])) : 'None'; ?>
                                </span>
                            </div>

                            <div class="card-actions">
                                <a href="session_notes.php?patient=<?php echo $patient['patient_id']; ?>" class="btn btn-secondary" style="text-align: center;">
                                    <i class="fas fa-file-medical"></i> Notes
                                </a>
                                <a href="book_appointment.php?patient_id=<?php echo $patient['patient_id']; ?>" class="btn btn-primary" style="text-align: center;">
                                    <i class="fas fa-calendar-plus"></i> Book
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>

    <footer class="footer">
        <p>&copy; 2024 MindCare Connect • Patient Management System</p>
    </footer>

</body>
</html>