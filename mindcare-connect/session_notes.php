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

// --- AUTO-FIX: Create 'session_notes' table if missing ---
$conn->query("
    CREATE TABLE IF NOT EXISTS session_notes (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT(11) NOT NULL,
        therapist_id INT(11) NOT NULL,
        patient_id INT(11) NOT NULL,
        note_type VARCHAR(50) NOT NULL,
        mood VARCHAR(50),
        progress INT(11),
        content TEXT,
        homework_assigned TEXT,
        next_focus TEXT,
        diagnosis TEXT,
        treatment_plan TEXT,
        risk_assessment TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY appointment_id (appointment_id),
        KEY therapist_id (therapist_id),
        KEY patient_id (patient_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");
// --- END AUTO-FIX ---

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role']; // 'patient' or 'therapist'
$message = "";
$error = "";

// Handle session notes actions (ONLY FOR THERAPISTS)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $role == 'therapist') {
    $action = $_POST['action'];
    
    switch ($action) {
        case 'save_note':
            $appointment_id = intval($_POST['appointment_id']);
            $note_content = trim($_POST['note_content']);
            $note_type = $_POST['note_type'];
            $mood = $_POST['mood'];
            $progress = $_POST['progress'];
            $homework = trim($_POST['homework']);
            $next_focus = trim($_POST['next_focus']);
            $diagnosis = trim($_POST['diagnosis']);
            $treatment_plan = trim($_POST['treatment_plan']);
            $risk_assessment = trim($_POST['risk_assessment']);
            
            // Validate appointment belongs to therapist
            $check = $conn->prepare("SELECT id, patient_id FROM appointments WHERE id = ? AND therapist_id = ?");
            $check->bind_param("ii", $appointment_id, $user_id);
            $check->execute();
            $check_result = $check->get_result();
            
            if ($check_result->num_rows === 0) {
                $error = "Invalid appointment or access denied.";
            } elseif (empty($note_content)) {
                $error = "Note content is required.";
            } else {
                $appointment = $check_result->fetch_assoc();
                $patient_id_from_appt = $appointment['patient_id'];
                
                // Save note to database
                $insert = $conn->prepare("
                    INSERT INTO session_notes (
                        appointment_id, therapist_id, patient_id, 
                        note_type, mood, progress, content, 
                        homework_assigned, next_focus, diagnosis,
                        treatment_plan, risk_assessment, created_at, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                
                $insert->bind_param("iiisssssssss", 
                    $appointment_id, $user_id, $patient_id_from_appt,
                    $note_type, $mood, $progress, $note_content,
                    $homework, $next_focus, $diagnosis,
                    $treatment_plan, $risk_assessment
                );
                
                if ($insert->execute()) {
                    $message = "Session note saved successfully!";
                    header("Location: session_notes.php?success=1");
                    exit();
                } else {
                    $error = "Error saving note: " . $conn->error;
                }
                $insert->close();
            }
            $check->close();
            break;
    }
}

// Check for success message
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $message = "Session note saved successfully!";
}

// FETCH NOTES LOGIC
if ($role == 'therapist') {
    // Therapist: See notes I created
    $query = "
        SELECT sn.*, a.appointment_date, a.appointment_time, u.full_name as other_name, u.profile_picture
        FROM session_notes sn
        JOIN appointments a ON sn.appointment_id = a.id
        JOIN users u ON sn.patient_id = u.id
        WHERE sn.therapist_id = ?
    ";
} else {
    // Patient: See notes created FOR me
    $query = "
        SELECT sn.*, a.appointment_date, a.appointment_time, u.full_name as other_name, u.profile_picture
        FROM session_notes sn
        JOIN appointments a ON sn.appointment_id = a.id
        JOIN users u ON sn.therapist_id = u.id
        WHERE sn.patient_id = ?
    ";
}

$query .= " ORDER BY sn.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$session_notes = [];
while ($row = $result->fetch_assoc()) {
    $session_notes[] = $row;
}

// Get appointments for dropdown (Therapist only)
$available_appointments = [];
if ($role == 'therapist') {
    $appt_sql = "
        SELECT a.id, a.appointment_date, a.appointment_time, u.full_name, sn.id as has_note
        FROM appointments a
        JOIN users u ON a.patient_id = u.id
        LEFT JOIN session_notes sn ON a.id = sn.appointment_id
        WHERE a.therapist_id = ? AND a.status IN ('completed', 'scheduled')
        ORDER BY a.appointment_date DESC
    ";
    $appt_stmt = $conn->prepare($appt_sql);
    $appt_stmt->bind_param("i", $user_id);
    $appt_stmt->execute();
    $appt_res = $appt_stmt->get_result();
    while ($row = $appt_res->fetch_assoc()) {
        $available_appointments[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Session Notes - MindCare Connect</title>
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
        
        /* Buttons */
        .btn { padding: 0.6rem 1.2rem; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; border: none; cursor: pointer; font-family: inherit; font-weight: 500; transition: var(--transition); font-size: 0.95rem; justify-content: center; }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { background: var(--secondary-color); transform: translateY(-2px); }
        .btn-secondary { background: #edf2f7; color: var(--dark-color); }
        .btn-secondary:hover { background: #e2e8f0; }

        /* Layout */
        .container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
        .page-header { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; }
        .page-header h1 { color: var(--secondary-color); margin: 0; font-size: 2rem; }
        .page-header p { color: var(--gray-color); margin-top: 0.5rem; }

        /* Grid Layout (Therapist 2-col, Patient 1-col) */
        .content-grid { display: grid; gap: 2rem; }
        /* If role is therapist, use 2 columns. If patient, 1 column. */
        <?php if ($role == 'therapist'): ?>
            .content-grid { grid-template-columns: 1fr 2fr; }
        <?php else: ?>
            .content-grid { grid-template-columns: 1fr; max-width: 1000px; margin: 0 auto; }
        <?php endif; ?>

        /* Cards */
        .card { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); }
        
        /* Forms */
        .form-group { margin-bottom: 1.2rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: var(--dark-color); }
        .form-control { width: 100%; padding: 0.8rem; border: 2px solid #e2e8f0; border-radius: 8px; font-family: inherit; font-size: 0.95rem; }
        .form-control:focus { outline: none; border-color: var(--primary-color); }
        textarea.form-control { resize: vertical; min-height: 100px; }

        /* Note Items */
        .note-item { background: white; border: 1px solid #f0f0f0; border-radius: 12px; margin-bottom: 1.5rem; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.02); transition: var(--transition); }
        .note-item:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(0,0,0,0.05); border-color: var(--primary-color); }
        
        .note-header { background: #f8f9fa; padding: 1rem 1.5rem; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f0f0f0; }
        .note-user { display: flex; align-items: center; gap: 10px; }
        .avatar-circle { width: 40px; height: 40px; background: var(--primary-color); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; }
        .note-meta { font-size: 0.85rem; color: var(--gray-color); }
        
        .note-body { padding: 1.5rem; }
        .note-content { font-size: 1rem; line-height: 1.7; color: #4a5568; white-space: pre-wrap; margin-bottom: 1.5rem; }
        
        .note-tags { display: flex; gap: 1rem; margin-bottom: 1rem; flex-wrap: wrap; }
        .tag { padding: 0.4rem 0.8rem; border-radius: 20px; font-size: 0.85rem; font-weight: 600; display: inline-flex; align-items: center; gap: 5px; }
        .tag-mood { background: #fff3cd; color: #856404; }
        .tag-progress { background: #d1ecf1; color: #0c5460; }
        .tag-type { background: #e2e8f0; color: var(--dark-color); }
        
        .info-box { background: #f0f7ff; padding: 1rem; border-radius: 8px; margin-top: 1rem; border-left: 4px solid var(--primary-color); }
        .info-box h4 { margin: 0 0 0.5rem 0; font-size: 0.95rem; color: var(--secondary-color); display: flex; align-items: center; gap: 8px; }
        .info-box p { margin: 0; font-size: 0.9rem; color: var(--dark-color); }

        .sensitive-box { background: #fff5f5; border-left: 4px solid var(--danger-color); padding: 1rem; border-radius: 8px; margin-top: 1rem; }
        .sensitive-box h4 { color: #c53030; font-size: 0.9rem; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 8px; }
        .sensitive-box p { font-size: 0.9rem; margin: 0; color: #2d3748; }

        /* Footer */
        .footer { background: white; margin-top: 4rem; padding: 3rem 0; border-top: 1px solid #e2e8f0; text-align: center; color: var(--gray-color); }

        @media (max-width: 900px) { .content-grid { grid-template-columns: 1fr; } }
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
                <?php if ($role == 'patient'): ?>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="therapists.php"><i class="fas fa-user-md"></i> Find Therapists</a></li>
                    <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="session_notes.php" class="active"><i class="fas fa-file-medical-alt"></i> Session Notes</a></li>
                    <li><a href="profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                <?php else: ?>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                    <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="session_notes.php" class="active"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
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
                <h1><?php echo ($role == 'therapist') ? 'Client Notes Management' : 'My Session Summaries'; ?></h1>
                <p>
                    <?php echo ($role == 'therapist') 
                    ? 'Create and manage clinical notes for your patients.' 
                    : 'Review summaries, homework, and progress from your sessions.'; ?>
                </p>
            </div>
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

        <div class="content-grid">
            
            <?php if ($role == 'therapist'): ?>
            <div>
                <div class="card">
                    <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem; font-size: 1.3rem;">
                        <i class="fas fa-plus-circle"></i> New Note
                    </h2>

                    <form method="POST">
                        <input type="hidden" name="action" value="save_note">
                        
                        <div class="form-group">
                            <label>Select Appointment</label>
                            <select name="appointment_id" class="form-control" required>
                                <option value="">-- Choose Session --</option>
                                <?php foreach ($available_appointments as $appt): ?>
                                    <option value="<?php echo $appt['id']; ?>" <?php echo ($appointment_id == $appt['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($appt['full_name']); ?> - 
                                        <?php echo date('M d, g:i A', strtotime($appt['appointment_date'].' '.$appt['appointment_time'])); ?>
                                        <?php echo $appt['has_note'] ? '(Has Note)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Note Type</label>
                            <select name="note_type" class="form-control">
                                <option>Session Note</option>
                                <option>Progress Note</option>
                                <option>Treatment Plan</option>
                                <option>Crisis Intervention</option>
                            </select>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                            <div class="form-group">
                                <label>Mood</label>
                                <select name="mood" class="form-control">
                                    <option>Very Good</option>
                                    <option>Good</option>
                                    <option selected>Neutral</option>
                                    <option>Low</option>
                                    <option>Very Low</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Progress (1-10)</label>
                                <input type="number" name="progress" min="1" max="10" value="5" class="form-control">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Clinical Summary</label>
                            <textarea name="note_content" class="form-control" required placeholder="Session details..."></textarea>
                        </div>

                        <div class="form-group">
                            <label>Homework Assigned</label>
                            <textarea name="homework" rows="2" class="form-control" placeholder="Optional..."></textarea>
                        </div>

                        <div class="form-group">
                            <label>Next Session Focus</label>
                            <textarea name="next_focus" rows="2" class="form-control" placeholder="Optional..."></textarea>
                        </div>

                        <div style="background: #fff3cd; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; border: 1px solid #ffeeba;">
                            <label style="color: #856404; margin-bottom: 0.5rem;"><i class="fas fa-lock"></i> Confidential Clinical Data</label>
                            <div class="form-group" style="margin-bottom: 0.5rem;">
                                <input type="text" name="diagnosis" placeholder="Diagnosis (Hidden from patient)" class="form-control">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <input type="text" name="risk_assessment" placeholder="Risk Assessment (Hidden from patient)" class="form-control">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary" style="width: 100%;">Save Session Note</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <div style="<?php echo ($role == 'patient') ? 'grid-column: 1 / -1;' : ''; ?>">
                
                <?php if (empty($session_notes)): ?>
                    <div style="text-align: center; padding: 4rem; background: white; border-radius: 16px; border: 1px dashed #ccc;">
                        <i class="fas fa-file-medical" style="font-size: 3rem; color: #ddd; margin-bottom: 1rem;"></i>
                        <h3 style="color: var(--secondary-color);">No notes found</h3>
                        <p style="color: var(--gray-color);">
                            <?php echo ($role == 'therapist') 
                                ? 'Select a session on the left to create your first note.' 
                                : 'Your therapist hasn\'t shared any session summaries yet.'; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <?php foreach ($session_notes as $note): ?>
                        <div class="note-item">
                            <div class="note-header">
                                <div class="note-user">
                                    <div class="avatar-circle">
                                        <?php echo strtoupper(substr($note['other_name'], 0, 1)); ?>
                                    </div>
                                    <div>
                                        <div style="font-weight: 700; color: var(--dark-color);"><?php echo htmlspecialchars($note['other_name']); ?></div>
                                        <div class="note-meta">
                                            <i class="far fa-calendar"></i> <?php echo date('F j, Y', strtotime($note['appointment_date'])); ?> 
                                            &bull; <i class="far fa-clock"></i> <?php echo date('g:i A', strtotime($note['appointment_time'])); ?>
                                        </div>
                                    </div>
                                </div>
                                <span class="tag tag-type"><?php echo htmlspecialchars($note['note_type']); ?></span>
                            </div>

                            <div class="note-body">
                                <div class="note-tags">
                                    <?php if ($note['mood']): ?>
                                        <span class="tag tag-mood"><i class="fas fa-smile"></i> Mood: <?php echo htmlspecialchars($note['mood']); ?></span>
                                    <?php endif; ?>
                                    <?php if ($note['progress']): ?>
                                        <span class="tag tag-progress"><i class="fas fa-chart-line"></i> Progress: <?php echo $note['progress']; ?>/10</span>
                                    <?php endif; ?>
                                </div>

                                <div class="note-content"><?php echo htmlspecialchars($note['content']); ?></div>

                                <?php if ($note['homework_assigned']): ?>
                                    <div class="info-box">
                                        <h4><i class="fas fa-book-reader"></i> Homework Assigned</h4>
                                        <p><?php echo nl2br(htmlspecialchars($note['homework_assigned'])); ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if ($note['next_focus']): ?>
                                    <div class="info-box" style="border-left-color: var(--secondary-color);">
                                        <h4><i class="fas fa-bullseye"></i> Next Session Focus</h4>
                                        <p><?php echo nl2br(htmlspecialchars($note['next_focus'])); ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if ($role == 'therapist' && ($note['diagnosis'] || $note['risk_assessment'])): ?>
                                    <div class="sensitive-box">
                                        <h4><i class="fas fa-user-md"></i> Clinical Only (Hidden from Patient)</h4>
                                        <?php if ($note['diagnosis']): ?>
                                            <p><strong>Diagnosis:</strong> <?php echo htmlspecialchars($note['diagnosis']); ?></p>
                                        <?php endif; ?>
                                        <?php if ($note['risk_assessment']): ?>
                                            <p style="margin-top: 5px;"><strong>Risk:</strong> <?php echo htmlspecialchars($note['risk_assessment']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

            </div>
        </div>
    </div>

    <footer class="footer">
        <p>&copy; 2025 MindCare Connect • <?php echo ($role == 'therapist') ? 'Clinical Documentation' : 'Session Summaries'; ?></p>
    </footer>

</body>
</html>