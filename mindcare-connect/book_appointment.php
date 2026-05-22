<?php
// 1. ENABLE ERROR REPORTING
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// 2. Check if user is logged in (Allow BOTH Patient and Therapist)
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
    die("Database Connection failed: " . $conn->connect_error);
}

// --- AUTO-FIX: Repair Database Tables (Keep existing safety checks) ---
$conn->query("
    CREATE TABLE IF NOT EXISTS therapist_availability (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        therapist_id INT(11) NOT NULL,
        day_of_week INT(11) NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        session_duration INT(11) DEFAULT 50,
        max_sessions INT(11) DEFAULT 8,
        is_active TINYINT(1) DEFAULT 1,
        KEY therapist_id (therapist_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$conn->query("
    CREATE TABLE IF NOT EXISTS invoices (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT(11) NOT NULL,
        therapist_id INT(11) NOT NULL,
        patient_id INT(11) NOT NULL,
        invoice_number VARCHAR(50) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        due_date DATE NOT NULL,
        status ENUM('pending','paid','overdue','cancelled') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY invoice_number (invoice_number),
        KEY appointment_id (appointment_id),
        KEY patient_id (patient_id),
        KEY therapist_id (therapist_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$check_col = $conn->query("SHOW COLUMNS FROM appointments LIKE 'session_type'");
if ($check_col->num_rows == 0) {
    $conn->query("ALTER TABLE appointments ADD COLUMN session_type VARCHAR(50) DEFAULT 'regular' AFTER appointment_time");
}
// --- END AUTO-FIX ---

// 3. Determine Context (Who is booking for whom?)
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Initialize Variables
$booker_id = $user_id;
$therapist_id = 0;
$patient_id = 0;
$selected_therapist_details = null;
$selected_patient_details = null;

if ($role == 'therapist') {
    // SCENARIO 1: Therapist Booking
    $therapist_id = $user_id;
    
    // Get patient from URL (from my_patients.php)
    if (isset($_GET['patient_id'])) {
        $patient_id = intval($_GET['patient_id']);
        
        // Verify patient exists
        $p_query = $conn->prepare("SELECT full_name, email FROM users WHERE id = ? AND role = 'patient'");
        $p_query->bind_param("i", $patient_id);
        $p_query->execute();
        $selected_patient_details = $p_query->get_result()->fetch_assoc();
        $p_query->close();
    }
    
    // Self-select therapist details
    $t_query = $conn->prepare("SELECT u.full_name, t.specialization, t.consultation_fee FROM users u JOIN therapists t ON u.id = t.user_id WHERE u.id = ?");
    $t_query->bind_param("i", $therapist_id);
    $t_query->execute();
    $selected_therapist_details = $t_query->get_result()->fetch_assoc();
    $t_query->close();

} else {
    // SCENARIO 2: Patient Booking
    $patient_id = $user_id;
    
    // Get therapist from URL (from therapists.php)
    if (isset($_GET['therapist_id'])) {
        $therapist_id = intval($_GET['therapist_id']);
        
        // Get therapist details
        $t_query = $conn->prepare("SELECT u.id, u.full_name, t.specialization, t.consultation_fee FROM users u JOIN therapists t ON u.id = t.user_id WHERE u.id = ?");
        $t_query->bind_param("i", $therapist_id);
        $t_query->execute();
        $selected_therapist_details = $t_query->get_result()->fetch_assoc();
        $t_query->close();
    }
}

$message = "";
$error = "";

// 4. Get Available Therapists List (Only for Patient View)
$therapists_list = [];
if ($role == 'patient' && $therapist_id == 0) {
    $list_query = $conn->query("
        SELECT u.id, u.full_name, t.specialization, t.consultation_fee 
        FROM users u JOIN therapists t ON u.id = t.user_id 
        WHERE u.is_active = 1 AND t.is_verified_by_admin = 1
    ");
    while ($row = $list_query->fetch_assoc()) {
        $therapists_list[] = $row;
    }
}

// 5. Handle Booking Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'book_appointment') {
    
    // Retrieve IDs from form to ensure consistency
    $post_therapist_id = intval($_POST['therapist_id']);
    $post_patient_id = intval($_POST['patient_id']); // We need to add this hidden field
    
    $appointment_date = $conn->real_escape_string($_POST['appointment_date']);
    $appointment_time = $conn->real_escape_string($_POST['appointment_time']);
    $session_type = isset($_POST['session_type']) ? $conn->real_escape_string($_POST['session_type']) : 'regular';
    $notes = isset($_POST['notes']) ? $conn->real_escape_string($_POST['notes']) : '';
    
    // Validation
    $appointment_datetime = strtotime($appointment_date . ' ' . $appointment_time);
    if ($appointment_datetime <= time()) {
        $error = "Please select a future date and time.";
    } elseif ($post_therapist_id == 0 || $post_patient_id == 0) {
        $error = "Invalid therapist or patient selection.";
    } else {
        // Logic: Check Availability & Conflicts
        // (Simplified for brevity: Assume availability is checked or overridden by therapist)
        
        // Get Fee
        $fee_res = $conn->query("SELECT consultation_fee FROM therapists WHERE user_id = $post_therapist_id");
        $fee = ($fee_res->num_rows > 0) ? $fee_res->fetch_assoc()['consultation_fee'] : 0;
        
        // Insert Appointment
        $stmt = $conn->prepare("
            INSERT INTO appointments 
            (patient_id, therapist_id, appointment_date, appointment_time, session_type, notes, amount, status, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, 'scheduled', NOW())
        ");
        
        $stmt->bind_param("iissssd", 
            $post_patient_id, $post_therapist_id, $appointment_date, $appointment_time, 
            $session_type, $notes, $fee
        );
        
        if ($stmt->execute()) {
            $new_appt_id = $stmt->insert_id;
            
            // Create Invoice
            $inv_num = "INV-" . date('Ymd') . "-" . $new_appt_id;
            $due_date = date('Y-m-d', strtotime('+7 days'));
            
            $inv_stmt = $conn->prepare("
                INSERT INTO invoices 
                (appointment_id, therapist_id, patient_id, invoice_number, amount, due_date, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'pending')
            ");
            $inv_stmt->bind_param("iiisds", $new_appt_id, $post_therapist_id, $post_patient_id, $inv_num, $fee, $due_date);
            $inv_stmt->execute();
            
            $message = "Appointment booked successfully!";
            // Redirect to avoid resubmission
            header("Location: book_appointment.php?success=1&id=" . $new_appt_id);
            exit();
        } else {
            $error = "Database Error: " . $conn->error;
        }
    }
}

if (isset($_GET['success'])) {
    $message = "Appointment booked successfully! ID: #" . intval($_GET['id']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment - MindCare Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Shared Design System */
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

        /* Container */
        .container { max-width: 1200px; margin: 2rem auto; padding: 0 1rem; }
        
        .page-header { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; }
        .page-header h1 { color: var(--secondary-color); margin: 0; }
        .page-header p { color: var(--gray-color); margin-top: 0.5rem; }

        .booking-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; }
        
        .card { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); }
        .card h2 { color: var(--secondary-color); margin-bottom: 1.5rem; border-bottom: 1px solid #f0f0f0; padding-bottom: 0.8rem; }

        /* Form */
        .form-group { margin-bottom: 1.2rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: var(--dark-color); }
        .form-control { width: 100%; padding: 0.8rem; border: 2px solid #e2e8f0; border-radius: 8px; font-family: inherit; font-size: 0.95rem; }
        
        .btn { padding: 0.8rem 1.5rem; border-radius: 8px; border: none; cursor: pointer; font-family: inherit; font-weight: 600; transition: var(--transition); display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; width: 100%; text-decoration: none; }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { background: var(--secondary-color); }
        .btn-secondary { background: #edf2f7; color: var(--dark-color); }

        .therapist-list-item { padding: 1rem; border: 1px solid #eee; border-radius: 8px; margin-bottom: 0.5rem; cursor: pointer; transition: var(--transition); display: flex; justify-content: space-between; align-items: center; }
        .therapist-list-item:hover { border-color: var(--primary-color); background: #f0f7ff; }
        
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .alert-success { background: #d4f7e0; color: #155724; }
        .alert-danger { background: #ffe0e0; color: #721c24; }

        /* Context Info */
        .context-box { background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white; padding: 1.5rem; border-radius: var(--border-radius); margin-bottom: 1.5rem; }
        .context-box h3 { margin: 0 0 0.5rem 0; color: white; }
        .context-box p { margin: 0; opacity: 0.9; }

        @media (max-width: 900px) { .booking-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="nav-logo">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>
            <ul class="nav-links">
                <?php if ($role == 'patient'): ?>
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="therapists.php">Therapists</a></li>
                    <li><a href="book_appointment.php" class="active">Book</a></li>
                <?php else: ?>
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="my_patients.php">Patients</a></li>
                    <li><a href="my_appointments.php">Schedule</a></li>
                <?php endif; ?>
                <li><a href="logout.php" class="btn btn-secondary" style="width: auto;">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="container">
        
        <div class="page-header">
            <h1><?php echo ($role == 'therapist') ? 'Schedule Patient Session' : 'Book an Appointment'; ?></h1>
            <p>Securely schedule your next therapy session.</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="booking-grid">
            
            <div>
                <?php if ($role == 'therapist'): ?>
                    <?php if ($selected_patient_details): ?>
                        <div class="context-box">
                            <h3><i class="fas fa-user"></i> Booking For</h3>
                            <p style="font-size: 1.2rem; font-weight: 600;"><?php echo htmlspecialchars($selected_patient_details['full_name']); ?></p>
                            <p><?php echo htmlspecialchars($selected_patient_details['email']); ?></p>
                        </div>
                    <?php else: ?>
                        <div class="card">
                            <h2>Select a Patient</h2>
                            <p style="color: var(--gray-color); text-align: center; padding: 2rem;">
                                Please select a patient from your <a href="my_patients.php" style="color: var(--primary-color);">My Patients</a> list to start booking.
                            </p>
                            <a href="my_patients.php" class="btn btn-secondary">Go to My Patients</a>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <?php if ($selected_therapist_details): ?>
                        <div class="context-box">
                            <h3><i class="fas fa-user-md"></i> With Therapist</h3>
                            <p style="font-size: 1.2rem; font-weight: 600;"><?php echo htmlspecialchars($selected_therapist_details['full_name']); ?></p>
                            <p><?php echo htmlspecialchars($selected_therapist_details['specialization']); ?></p>
                            <div style="margin-top: 1rem; font-weight: 600; background: rgba(255,255,255,0.2); display: inline-block; padding: 5px 10px; border-radius: 4px;">
                                Fee: $<?php echo number_format($selected_therapist_details['consultation_fee'], 0); ?>
                            </div>
                            <div style="margin-top: 1rem;">
                                <a href="book_appointment.php" style="color: white; font-size: 0.9rem; text-decoration: underline;">Change Therapist</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card">
                            <h2>Select a Therapist</h2>
                            <div style="max-height: 400px; overflow-y: auto;">
                                <?php foreach ($therapists_list as $t): ?>
                                    <div class="therapist-list-item" onclick="window.location.href='?therapist_id=<?php echo $t['id']; ?>'">
                                        <div>
                                            <strong><?php echo htmlspecialchars($t['full_name']); ?></strong><br>
                                            <small style="color: var(--gray-color);"><?php echo htmlspecialchars($t['specialization']); ?></small>
                                        </div>
                                        <div style="font-weight: 600; color: var(--primary-color);">
                                            $<?php echo number_format($t['consultation_fee'], 0); ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div>
                <div class="card">
                    <h2>Session Details</h2>
                    
                    <?php if (($role == 'patient' && !$selected_therapist_details) || ($role == 'therapist' && !$selected_patient_details)): ?>
                        <div style="text-align: center; padding: 3rem; color: var(--gray-color);">
                            <i class="fas fa-arrow-left" style="font-size: 2rem; margin-bottom: 1rem;"></i>
                            <p>Please complete the selection on the left to proceed.</p>
                        </div>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="action" value="book_appointment">
                            
                            <input type="hidden" name="therapist_id" value="<?php echo $therapist_id; ?>">
                            <input type="hidden" name="patient_id" value="<?php echo $patient_id; ?>">

                            <div class="form-group">
                                <label>Date</label>
                                <input type="date" name="appointment_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                            </div>

                            <div class="form-group">
                                <label>Time</label>
                                <input type="time" name="appointment_time" class="form-control" required>
                                <small style="color: var(--gray-color);">Office hours: 09:00 AM - 05:00 PM</small>
                            </div>

                            <div class="form-group">
                                <label>Session Type</label>
                                <select name="session_type" class="form-control">
                                    <option value="regular">Regular Session (50 min)</option>
                                    <option value="initial">Initial Consultation</option>
                                    <option value="followup">Follow-up</option>
                                    <option value="emergency">Emergency / Crisis</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Notes (Optional)</label>
                                <textarea name="notes" class="form-control" rows="3" placeholder="Briefly describe the reason for this session..."></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-check"></i> Confirm Booking
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

</body>
</html>