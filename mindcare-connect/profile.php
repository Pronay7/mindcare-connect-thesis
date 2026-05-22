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

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$message = "";
$error = "";

// 2. Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // --- Update Personal Info ---
    if (isset($_POST['update_profile'])) {
        $full_name = trim($_POST['full_name']);
        $phone = trim($_POST['phone']);
        $dob = $_POST['date_of_birth'];
        $gender = $_POST['gender'];
        
        if (empty($full_name)) {
            $error = "Full Name is required.";
        } else {
            $stmt = $conn->prepare("UPDATE users SET full_name = ?, phone = ?, date_of_birth = ?, gender = ? WHERE id = ?");
            $stmt->bind_param("ssssi", $full_name, $phone, $dob, $gender, $user_id);
            
            if ($stmt->execute()) {
                $message = "Profile updated successfully!";
                // Update session name if changed
                $_SESSION['full_name'] = $full_name;
            } else {
                $error = "Error updating profile: " . $conn->error;
            }
            $stmt->close();
        }
    }
    
    // --- Update Password ---
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if (empty($current_password) || empty($new_password)) {
            $error = "All password fields are required.";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match.";
        } elseif (strlen($new_password) < 6) {
            $error = "New password must be at least 6 characters.";
        } else {
            // Verify current password
            $stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            
            if (password_verify($current_password, $user['password_hash'])) {
                // Update to new password
                $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $update_stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $update_stmt->bind_param("si", $new_hash, $user_id);
                
                if ($update_stmt->execute()) {
                    $message = "Password changed successfully!";
                } else {
                    $error = "Error updating password.";
                }
                $update_stmt->close();
            } else {
                $error = "Current password is incorrect.";
            }
            $stmt->close();
        }
    }
}

// 3. Fetch User Data
$stmt = $conn->prepare("SELECT full_name, email, username, phone, date_of_birth, gender, role, created_at FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - MindCare Connect</title>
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
        .emergency-banner a { color: white; font-weight: 700; text-decoration: underline; }
        
        .navbar { background: white; padding: 1rem 0; box-shadow: 0 4px 20px rgba(0,0,0,0.08); position: sticky; top: 0; z-index: 1000; }
        .nav-container { max-width: 1400px; margin: 0 auto; padding: 0 1rem; display: flex; justify-content: space-between; align-items: center; }
        .nav-logo { text-decoration: none; font-size: 1.5rem; font-weight: 700; color: var(--secondary-color); display: flex; align-items: center; gap: 10px; }
        .nav-links { list-style: none; display: flex; gap: 1.5rem; align-items: center; }
        .nav-links a { text-decoration: none; color: var(--dark-color); font-weight: 500; transition: var(--transition); }
        .nav-links a:hover { color: var(--primary-color); }
        .nav-links a.active { color: var(--primary-color); font-weight: 600; }
        
        /* Buttons */
        .btn { padding: 0.8rem 1.5rem; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; border: none; cursor: pointer; font-family: inherit; font-weight: 500; transition: var(--transition); justify-content: center; }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { background: var(--secondary-color); transform: translateY(-2px); }
        .btn-secondary { background: #edf2f7; color: var(--dark-color); }
        .btn-secondary:hover { background: #e2e8f0; }

        /* Main Content */
        .container { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
        
        .page-header { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; display: flex; align-items: center; gap: 1.5rem; }
        .profile-avatar { width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white; font-size: 2.5rem; font-weight: 700; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
        
        .grid-layout { display: grid; grid-template-columns: 2fr 1fr; gap: 2rem; }
        
        .card { background: white; border-radius: var(--border-radius); padding: 2rem; box-shadow: var(--box-shadow); margin-bottom: 2rem; }
        .card h2 { color: var(--secondary-color); margin-bottom: 1.5rem; font-size: 1.25rem; border-bottom: 1px solid #f0f0f0; padding-bottom: 0.8rem; }
        
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
        .form-group { margin-bottom: 1.2rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: var(--dark-color); font-size: 0.95rem; }
        .form-control { width: 100%; padding: 0.8rem; border: 2px solid #e2e8f0; border-radius: 8px; font-family: inherit; font-size: 0.95rem; transition: var(--transition); }
        .form-control:focus { outline: none; border-color: var(--primary-color); background: #f0f7ff; }
        
        .info-list { list-style: none; }
        .info-list li { padding: 1rem 0; border-bottom: 1px solid #f0f0f0; display: flex; justify-content: space-between; font-size: 0.95rem; }
        .info-list li:last-child { border-bottom: none; }
        .info-label { color: var(--gray-color); }
        .info-value { font-weight: 600; color: var(--dark-color); }

        /* Footer */
        .footer { background: white; margin-top: 4rem; padding: 3rem 0; border-top: 1px solid #e2e8f0; text-align: center; color: var(--gray-color); }

        @media (max-width: 800px) { .grid-layout { grid-template-columns: 1fr; } .form-grid { grid-template-columns: 1fr; } }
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
                    <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Session Notes</a></li>
                    <li><a href="profile.php" class="active"><i class="fas fa-user-circle"></i> Profile</a></li>
                <?php else: ?>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                    <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
                     <li><a href="billing.php"><i class="fas fa-receipt"></i> Billing</a></li>
                    <li><a href="profile.php" class="active"><i class="fas fa-user-circle"></i> Profile</a></li>
                <?php endif; ?>
                <li><a href="logout.php" class="btn btn-secondary">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="container">
        
        <div class="page-header">
            <div class="profile-avatar">
                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
            </div>
            <div>
                <h1 style="color: var(--secondary-color); margin: 0; font-size: 1.8rem;"><?php echo htmlspecialchars($user['full_name']); ?></h1>
                <p style="color: var(--gray-color); margin-top: 0.25rem;">
                    <?php echo ucfirst($user['role']); ?> Account &bull; Member since <?php echo date('F Y', strtotime($user['created_at'])); ?>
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

        <div class="grid-layout">
            <div>
                <div class="card">
                    <h2><i class="fas fa-user-edit"></i> Edit Personal Information</h2>
                    <form method="POST">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Full Name</label>
                                <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Phone Number</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone']); ?>">
                            </div>
                            <div class="form-group">
                                <label>Date of Birth</label>
                                <input type="date" name="date_of_birth" class="form-control" value="<?php echo htmlspecialchars($user['date_of_birth']); ?>">
                            </div>
                            <div class="form-group">
                                <label>Gender</label>
                                <select name="gender" class="form-control">
                                    <option value="">Select...</option>
                                    <option value="male" <?php echo $user['gender'] == 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo $user['gender'] == 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo $user['gender'] == 'other' ? 'selected' : ''; ?>>Other</option>
                                    <option value="prefer_not_to_say" <?php echo $user['gender'] == 'prefer_not_to_say' ? 'selected' : ''; ?>>Prefer not to say</option>
                                </select>
                            </div>
                        </div>
                        <button type="submit" name="update_profile" class="btn btn-primary" style="margin-top: 1rem;">
                            Save Changes
                        </button>
                    </form>
                </div>
            </div>

            <div>
                <div class="card">
                    <h2><i class="fas fa-shield-alt"></i> Account Security</h2>
                    <form method="POST">
                        <div class="form-group">
                            <label>Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="new_password" class="form-control" required minlength="6">
                        </div>
                        <div class="form-group">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" required minlength="6">
                        </div>
                        <button type="submit" name="change_password" class="btn btn-secondary" style="width: 100%; margin-top: 0.5rem;">
                            Update Password
                        </button>
                    </form>
                </div>

                <div class="card">
                    <h2><i class="fas fa-info-circle"></i> Account Details</h2>
                    <ul class="info-list">
                        <li>
                            <span class="info-label">Username</span>
                            <span class="info-value">@<?php echo htmlspecialchars($user['username']); ?></span>
                        </li>
                        <li>
                            <span class="info-label">Email</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['email']); ?></span>
                        </li>
                        <li>
                            <span class="info-label">Role</span>
                            <span class="info-value" style="text-transform: capitalize;"><?php echo htmlspecialchars($user['role']); ?></span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <footer class="footer">
        <p>&copy; 2024 MindCare Connect • Your Account Settings</p>
    </footer>

</body>
</html>