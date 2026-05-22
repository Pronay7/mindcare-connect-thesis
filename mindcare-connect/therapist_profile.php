<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patient') {
    header("Location: login.php");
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

$therapist_id = $_SESSION['user_id'];
$therapist_details = [];
$verification_status = "pending";

$therapist_query = $conn->prepare("
    SELECT u.*, t.* 
    FROM users u 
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

$message = "";
$error = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'];
    
    switch ($action) {
        case 'update_personal':
            $full_name = trim($_POST['full_name']);
            $phone = trim($_POST['phone']);
            $date_of_birth = $_POST['date_of_birth'];
            $gender = $_POST['gender'];
            $address = trim($_POST['address']);
            $city = trim($_POST['city']);
            $state = trim($_POST['state']);
            $zip_code = trim($_POST['zip_code']);
            
            $update = $conn->prepare("UPDATE users SET full_name = ?, phone = ?, date_of_birth = ?, gender = ?, address = ?, city = ?, state = ?, zip_code = ? WHERE id = ?");
            $update->bind_param("ssssssssi", $full_name, $phone, $date_of_birth, $gender, $address, $city, $state, $zip_code, $therapist_id);
            
            if ($update->execute()) {
                $_SESSION['full_name'] = $full_name;
                $message = "Personal information updated successfully!";
                $therapist_details['full_name'] = $full_name;
                $therapist_details['phone'] = $phone;
                $therapist_details['date_of_birth'] = $date_of_birth;
                $therapist_details['gender'] = $gender;
                $therapist_details['address'] = $address;
                $therapist_details['city'] = $city;
                $therapist_details['state'] = $state;
                $therapist_details['zip_code'] = $zip_code;
            } else {
                $error = "Error updating personal information.";
            }
            $update->close();
            break;
            
        case 'update_professional':
            $license_number = trim($_POST['license_number']);
            $specialization = $_POST['specialization'];
            $qualification = trim($_POST['qualification']);
            $years_experience = intval($_POST['years_experience']);
            $consultation_fee = floatval($_POST['consultation_fee']);
            $bio = trim($_POST['bio']);
            $languages = trim($_POST['languages']);
            $therapy_approach = trim($_POST['therapy_approach']);
            $emergency_protocol = trim($_POST['emergency_protocol']);
            
            $update = $conn->prepare("
                UPDATE therapists SET 
                    license_number = ?, 
                    specialization = ?, 
                    qualification = ?, 
                    years_experience = ?, 
                    consultation_fee = ?, 
                    bio = ?, 
                    languages = ?, 
                    therapy_approach = ?,
                    emergency_protocol = ?,
                    is_verified_by_admin = 0,
                    updated_at = NOW()
                WHERE user_id = ?
            ");
            $update->bind_param("sssidssssi", 
                $license_number, $specialization, $qualification, $years_experience, 
                $consultation_fee, $bio, $languages, $therapy_approach, $emergency_protocol, $therapist_id
            );
            
            if ($update->execute()) {
                $message = "Professional information updated! Your profile will be reviewed by admin for verification.";
                $therapist_details['license_number'] = $license_number;
                $therapist_details['specialization'] = $specialization;
                $therapist_details['qualification'] = $qualification;
                $therapist_details['years_experience'] = $years_experience;
                $therapist_details['consultation_fee'] = $consultation_fee;
                $therapist_details['bio'] = $bio;
                $therapist_details['languages'] = $languages;
                $therapist_details['therapy_approach'] = $therapy_approach;
                $therapist_details['emergency_protocol'] = $emergency_protocol;
                $therapist_details['is_verified_by_admin'] = 0;
                $verification_status = 'pending';
            } else {
                $error = "Error updating professional information.";
            }
            $update->close();
            break;
            
        case 'change_password':
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            if (!password_verify($current_password, $therapist_details['password_hash'])) {
                $error = "Current password is incorrect.";
            } elseif ($new_password !== $confirm_password) {
                $error = "New passwords do not match.";
            } elseif (strlen($new_password) < 8) {
                $error = "New password must be at least 8 characters long.";
            } else {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                $update = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $update->bind_param("si", $password_hash, $therapist_id);
                
                if ($update->execute()) {
                    $message = "Password changed successfully!";
                } else {
                    $error = "Error changing password.";
                }
                $update->close();
            }
            break;
            
        case 'upload_photo':
            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
                $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                $max_size = 5 * 1024 * 1024; 
                
                if (in_array($_FILES['profile_picture']['type'], $allowed_types) && 
                    $_FILES['profile_picture']['size'] <= $max_size) {
                    
                    $upload_dir = 'uploads/profile_pictures/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $file_ext = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
                    $filename = 'therapist_' . $therapist_id . '_' . time() . '.' . $file_ext;
                    $destination = $upload_dir . $filename;
                    
                    if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $destination)) {
                        $update = $conn->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                        $update->bind_param("si", $filename, $therapist_id);
                        
                        if ($update->execute()) {
                            $message = "Profile picture updated successfully!";
                            $therapist_details['profile_picture'] = $filename;
                        } else {
                            $error = "Error updating profile picture in database.";
                        }
                        $update->close();
                    } else {
                        $error = "Error uploading file.";
                    }
                } else {
                    $error = "Invalid file type or file too large (max 5MB).";
                }
            } else {
                $error = "Please select a valid image file.";
            }
            break;
    }
}

$stats_query = $conn->prepare("
    SELECT 
        COUNT(*) as total_sessions,
        COUNT(DISTINCT patient_id) as total_patients,
        AVG(rating) as avg_rating,
        SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as total_revenue
    FROM appointments 
    WHERE therapist_id = ?
");
$stats_query->bind_param("i", $therapist_id);
$stats_query->execute();
$stats_result = $stats_query->get_result();
$stats = $stats_result->fetch_assoc();

$reviews_query = $conn->prepare("
    SELECT r.*, u.full_name as patient_name 
    FROM reviews r
    JOIN users u ON r.patient_id = u.id
    WHERE r.therapist_id = ?
    ORDER BY r.created_at DESC
    LIMIT 3
");
$reviews_query->bind_param("i", $therapist_id);
$reviews_query->execute();
$reviews_result = $reviews_query->get_result();
$recent_reviews = [];
while ($row = $reviews_result->fetch_assoc()) {
    $recent_reviews[] = $row;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        .profile-container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .profile-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding: 1.5rem;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
        }
        
        .verification-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .badge-verified {
            background-color: #d4edda;
            color: var(--success-color);
        }
        
        .badge-pending {
            background-color: #fff3cd;
            color: var(--warning-color);
        }
        
        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 2rem;
        }
        
        .profile-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .card-header h2 {
            color: var(--secondary-color);
            font-size: 1.3rem;
        }
        
        .profile-avatar {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            margin: 0 auto 1.5rem;
            overflow: hidden;
            border: 4px solid white;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
        }
        
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-avatar-placeholder {
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 4rem;
            font-weight: 700;
        }
        
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin: 1.5rem 0;
        }
        
        .profile-stat {
            text-align: center;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
        }
        
        .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
            line-height: 1;
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: var(--gray-color);
            margin-top: 0.5rem;
        }
        
        .tab-navigation {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 0.5rem;
        }
        
        .tab-btn {
            padding: 0.75rem 1.5rem;
            background: none;
            border: none;
            color: var(--gray-color);
            font-weight: 500;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: var(--transition);
        }
        
        .tab-btn:hover {
            color: var(--secondary-color);
        }
        
        .tab-btn.active {
            color: var(--primary-color);
            border-bottom-color: var(--primary-color);
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        .review-item {
            padding: 1rem;
            border: 1px solid #eee;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
        }
        
        .review-rating {
            color: #ffc107;
            margin-bottom: 0.5rem;
        }
        
        .photo-upload-area {
            border: 2px dashed #ddd;
            border-radius: var(--border-radius);
            padding: 2rem;
            text-align: center;
            margin: 1rem 0;
            cursor: pointer;
        }
        
        .photo-preview {
            width: 200px;
            height: 200px;
            border-radius: 50%;
            object-fit: cover;
            margin: 0 auto 1rem;
            display: block;
            border: 4px solid white;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
        }
        
        .password-strength {
            height: 4px;
            background: #eee;
            border-radius: 2px;
            margin-top: 0.5rem;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            transition: width 0.3s;
        }
        
        .password-requirements {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: var(--border-radius);
            margin: 1rem 0;
            font-size: 0.9rem;
        }
        
        .specialization-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin: 1rem 0;
        }
        
        .specialization-tag {
            padding: 0.25rem 0.75rem;
            background: var(--primary-color);
            color: white;
            border-radius: 20px;
            font-size: 0.9rem;
        }
        
        .bio-preview {
            padding: 1.5rem;
            background: #f8f9fa;
            border-radius: var(--border-radius);
            line-height: 1.6;
            margin: 1.5rem 0;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately. This platform is not for emergencies.</span>
    </div>

    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="nav-logo" style="text-decoration: none;">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>

            <ul class="nav-links">
                <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Schedule</a></li>
                <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
                <li><a href="billing.php"><i class="fas fa-receipt"></i> Billing</a></li>
                <li><a href="therapist_profile.php" class="active"><i class="fas fa-user-md"></i> Profile</a></li>
                <li><a href="logout.php" class="btn btn-secondary" style="padding: 0.5rem 1.5rem;">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a></li>
            </ul>
        </div>
    </nav>

    <div class="profile-container">
        <div class="profile-header">
            <div>
                <h1 style="display: flex; align-items: center; gap: 1rem; margin-bottom: 0.5rem;">
                    My Professional Profile
                    <span class="verification-badge badge-<?php echo $verification_status; ?>">
                        <i class="fas fa-<?php echo $verification_status == 'verified' ? 'check-circle' : 'clock'; ?>"></i>
                        <?php echo ucfirst($verification_status); ?>
                    </span>
                </h1>
                <p style="color: var(--gray-color);">
                    Manage your professional information and credentials
                </p>
            </div>
            <div>
                <a href="public_profile.php?id=<?php echo $therapist_id; ?>" target="_blank" class="btn btn-primary">
                    <i class="fas fa-eye"></i> View Public Profile
                </a>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" style="margin-bottom: 1.5rem;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($message): ?>
            <div class="alert alert-success" style="margin-bottom: 1.5rem;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="profile-grid">
            <div>
                <div class="profile-card">
                    <div class="text-center">
                        <div class="profile-avatar">
                            <?php if (!empty($therapist_details['profile_picture'])): ?>
                                <img src="uploads/profile_pictures/<?php echo htmlspecialchars($therapist_details['profile_picture']); ?>" 
                                     alt="<?php echo htmlspecialchars($therapist_details['full_name']); ?>">
                            <?php else: ?>
                                <div class="profile-avatar-placeholder">
                                    <?php echo strtoupper(substr($therapist_details['full_name'], 0, 1)); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <h2 style="color: var(--secondary-color); margin-bottom: 0.5rem;">
                            Dr. <?php echo htmlspecialchars($therapist_details['full_name']); ?>
                        </h2>
                        
                        <p style="color: var(--gray-color); margin-bottom: 0.5rem;">
                            <i class="fas fa-graduation-cap"></i> <?php echo htmlspecialchars($therapist_details['qualification']); ?>
                        </p>
                        
                        <div class="specialization-tags" style="justify-content: center;">
                            <?php 
                            $specializations = explode(',', $therapist_details['specialization']);
                            foreach ($specializations as $spec): 
                                if (trim($spec)): ?>
                                    <span class="specialization-tag"><?php echo htmlspecialchars(trim($spec)); ?></span>
                                <?php endif;
                            endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="profile-stats">
                        <div class="profile-stat">
                            <div class="stat-number"><?php echo $stats['total_patients'] ?? 0; ?></div>
                            <div class="stat-label">Patients</div>
                        </div>
                        <div class="profile-stat">
                            <div class="stat-number"><?php echo $stats['total_sessions'] ?? 0; ?></div>
                            <div class="stat-label">Sessions</div>
                        </div>
                        <div class="profile-stat">
                            <div class="stat-number"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?></div>
                            <div class="stat-label">Rating</div>
                        </div>
                        <div class="profile-stat">
                            <div class="stat-number">$<?php echo number_format($stats['total_revenue'] ?? 0, 0); ?></div>
                            <div class="stat-label">Revenue</div>
                        </div>
                    </div>
                    
                    <div style="margin-top: 1.5rem;">
                        <h4 style="color: var(--secondary-color); margin-bottom: 1rem;">
                            <i class="fas fa-id-card"></i> Professional Details
                        </h4>
                        
                        <div class="info-list">
                            <div class="info-item" style="display: flex; justify-content: space-between; padding: 0.5rem 0; border-bottom: 1px solid #eee;">
                                <span style="color: var(--gray-color);">License #</span>
                                <span style="font-weight: 600;"><?php echo htmlspecialchars($therapist_details['license_number']); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; justify-content: space-between; padding: 0.5rem 0; border-bottom: 1px solid #eee;">
                                <span style="color: var(--gray-color);">Experience</span>
                                <span style="font-weight: 600;"><?php echo $therapist_details['years_experience']; ?> years</span>
                            </div>
                            <div class="info-item" style="display: flex; justify-content: space-between; padding: 0.5rem 0; border-bottom: 1px solid #eee;">
                                <span style="color: var(--gray-color);">Session Fee</span>
                                <span style="font-weight: 600;">$<?php echo number_format($therapist_details['consultation_fee'], 2); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; justify-content: space-between; padding: 0.5rem 0;">
                                <span style="color: var(--gray-color);">Languages</span>
                                <span style="font-weight: 600;"><?php echo htmlspecialchars($therapist_details['languages'] ?: 'English'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <?php if (!empty($recent_reviews)): ?>
                <div class="profile-card">
                    <div class="card-header">
                        <h2><i class="fas fa-star"></i> Recent Reviews</h2>
                    </div>
                    
                    <?php foreach ($recent_reviews as $review): ?>
                        <div class="review-item">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                <strong><?php echo htmlspecialchars($review['patient_name']); ?></strong>
                                <span style="color: var(--gray-color); font-size: 0.9rem;">
                                    <?php echo date('M j, Y', strtotime($review['created_at'])); ?>
                                </span>
                            </div>
                            <div class="review-rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <p style="color: var(--gray-color); font-size: 0.9rem; line-height: 1.4; margin-top: 0.5rem;">
                                <?php echo htmlspecialchars($review['comment']); ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                    
                    <a href="reviews.php" class="btn btn-secondary" style="width: 100%; margin-top: 1rem;">
                        View All Reviews
                    </a>
                </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="tab-navigation">
                    <button class="tab-btn active" data-tab="personal">
                        <i class="fas fa-user"></i> Personal
                    </button>
                    <button class="tab-btn" data-tab="professional">
                        <i class="fas fa-graduation-cap"></i> Professional
                    </button>
                    <button class="tab-btn" data-tab="photo">
                        <i class="fas fa-camera"></i> Photo
                    </button>
                    <button class="tab-btn" data-tab="password">
                        <i class="fas fa-key"></i> Password
                    </button>
                </div>
                <div id="personalTab" class="tab-content active">
                    <div class="profile-card">
                        <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                            <i class="fas fa-user-edit"></i> Personal Information
                        </h2>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="update_personal">
                            
                            <div class="form-group">
                                <label for="full_name">Full Name *</label>
                                <input type="text" id="full_name" name="full_name" 
                                       value="<?php echo htmlspecialchars($therapist_details['full_name']); ?>" 
                                       required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="email">Email Address *</label>
                                    <input type="email" id="email" value="<?php echo htmlspecialchars($therapist_details['email']); ?>" 
                                           disabled style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius); background: #f8f9fa; color: var(--gray-color);">
                                    <small style="color: var(--gray-color);">Contact support to change email</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="phone">Phone Number *</label>
                                    <input type="tel" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($therapist_details['phone']); ?>" 
                                           required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="date_of_birth">Date of Birth</label>
                                    <input type="date" id="date_of_birth" name="date_of_birth" 
                                           value="<?php echo htmlspecialchars($therapist_details['date_of_birth']); ?>" 
                                           style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                </div>
                                
                                <div class="form-group">
                                    <label for="gender">Gender</label>
                                    <select id="gender" name="gender" style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                        <option value="">Select Gender</option>
                                        <option value="male" <?php echo $therapist_details['gender'] == 'male' ? 'selected' : ''; ?>>Male</option>
                                        <option value="female" <?php echo $therapist_details['gender'] == 'female' ? 'selected' : ''; ?>>Female</option>
                                        <option value="other" <?php echo $therapist_details['gender'] == 'other' ? 'selected' : ''; ?>>Other</option>
                                        <option value="prefer_not_to_say" <?php echo $therapist_details['gender'] == 'prefer_not_to_say' ? 'selected' : ''; ?>>Prefer not to say</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="address">Address</label>
                                <textarea id="address" name="address" rows="3" style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);"><?php echo htmlspecialchars($therapist_details['address'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="city">City</label>
                                    <input type="text" id="city" name="city" 
                                           value="<?php echo htmlspecialchars($therapist_details['city'] ?? ''); ?>" 
                                           style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                </div>
                                
                                <div class="form-group">
                                    <label for="state">State</label>
                                    <input type="text" id="state" name="state" 
                                           value="<?php echo htmlspecialchars($therapist_details['state'] ?? ''); ?>" 
                                           style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="zip_code">Zip Code</label>
                                <input type="text" id="zip_code" name="zip_code" 
                                       value="<?php echo htmlspecialchars($therapist_details['zip_code'] ?? ''); ?>" 
                                       style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                            </div>
                            
                            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 1.5rem; padding: 1rem;">
                                <i class="fas fa-save"></i> Save Personal Information
                            </button>
                        </form>
                    </div>
                </div>

                <div id="professionalTab" class="tab-content">
                    <div class="profile-card">
                        <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                            <i class="fas fa-graduation-cap"></i> Professional Information
                        </h2>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="update_professional">
                            
                            <div class="form-group">
                                <label for="license_number">License Number *</label>
                                <input type="text" id="license_number" name="license_number" 
                                       value="<?php echo htmlspecialchars($therapist_details['license_number']); ?>" 
                                       required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                <small style="color: var(--gray-color);">Changes require admin re-verification</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="specialization">Specialization *</label>
                                <select id="specialization" name="specialization" required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                    <option value="">Select Specialization</option>
                                    <option value="Clinical Psychology" <?php echo $therapist_details['specialization'] == 'Clinical Psychology' ? 'selected' : ''; ?>>Clinical Psychology</option>
                                    <option value="Counseling Psychology" <?php echo $therapist_details['specialization'] == 'Counseling Psychology' ? 'selected' : ''; ?>>Counseling Psychology</option>
                                    <option value="Psychiatry" <?php echo $therapist_details['specialization'] == 'Psychiatry' ? 'selected' : ''; ?>>Psychiatry</option>
                                    <option value="Marriage & Family Therapy" <?php echo $therapist_details['specialization'] == 'Marriage & Family Therapy' ? 'selected' : ''; ?>>Marriage & Family Therapy</option>
                                    <option value="Trauma Therapy" <?php echo $therapist_details['specialization'] == 'Trauma Therapy' ? 'selected' : ''; ?>>Trauma Therapy</option>
                                    <option value="Child & Adolescent Therapy" <?php echo $therapist_details['specialization'] == 'Child & Adolescent Therapy' ? 'selected' : ''; ?>>Child & Adolescent Therapy</option>
                                    <option value="Addiction Counseling" <?php echo $therapist_details['specialization'] == 'Addiction Counseling' ? 'selected' : ''; ?>>Addiction Counseling</option>
                                    <option value="Other" <?php echo $therapist_details['specialization'] == 'Other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="qualification">Highest Qualification *</label>
                                <input type="text" id="qualification" name="qualification" 
                                       value="<?php echo htmlspecialchars($therapist_details['qualification']); ?>" 
                                       required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);" 
                                       placeholder="e.g., PhD in Clinical Psychology">
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="years_experience">Years of Experience *</label>
                                    <input type="number" id="years_experience" name="years_experience" 
                                           value="<?php echo $therapist_details['years_experience']; ?>" 
                                           required min="0" max="50" style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                </div>
                                
                                <div class="form-group">
                                    <label for="consultation_fee">Consultation Fee ($) *</label>
                                    <input type="number" id="consultation_fee" name="consultation_fee" 
                                           value="<?php echo $therapist_details['consultation_fee']; ?>" 
                                           required min="0" step="0.01" style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="languages">Languages Spoken</label>
                                <input type="text" id="languages" name="languages" 
                                       value="<?php echo htmlspecialchars($therapist_details['languages']); ?>" 
                                       style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);" 
                                       placeholder="e.g., English, Spanish, French">
                            </div>
                            
                            <div class="form-group">
                                <label for="therapy_approach">Therapy Approach *</label>
                                <textarea id="therapy_approach" name="therapy_approach" rows="4" 
                                          required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);"
                                          placeholder="Describe your therapeutic approach (e.g., CBT, Psychodynamic, etc.)"><?php echo htmlspecialchars($therapist_details['therapy_approach'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="bio">Professional Bio *</label>
                                <textarea id="bio" name="bio" rows="6" required 
                                          style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);"
                                          placeholder="Tell patients about your background, approach, specialties, etc."><?php echo htmlspecialchars($therapist_details['bio']); ?></textarea>
                                <div style="text-align: right; margin-top: 0.5rem;">
                                    <small style="color: var(--gray-color);" id="bioCounter">0 characters</small>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="emergency_protocol">Emergency Protocol</label>
                                <textarea id="emergency_protocol" name="emergency_protocol" rows="3" 
                                          style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);"
                                          placeholder="Describe your emergency response protocol"><?php echo htmlspecialchars($therapist_details['emergency_protocol'] ?? ''); ?></textarea>
                            </div>
                            
                            <div style="background: #fff3cd; padding: 1rem; border-radius: var(--border-radius); margin: 1.5rem 0; border: 1px solid #ffeaa7;">
                                <i class="fas fa-exclamation-triangle" style="color: #856404;"></i>
                                <strong>Verification Notice:</strong> Updating professional information requires admin re-verification. 
                                Your profile will show as "Pending Verification" until approved.
                            </div>
                            
                            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 1rem;">
                                <i class="fas fa-save"></i> Update Professional Information
                            </button>
                        </form>
                    </div>
                </div>

                <div id="photoTab" class="tab-content">
                    <div class="profile-card">
                        <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                            <i class="fas fa-camera"></i> Profile Photo
                        </h2>
                        
                        <div class="text-center">
                            <?php if (!empty($therapist_details['profile_picture'])): ?>
                                <img src="uploads/profile_pictures/<?php echo htmlspecialchars($therapist_details['profile_picture']); ?>" 
                                     alt="Current Profile Photo" 
                                     class="photo-preview">
                            <?php else: ?>
                                <div class="photo-preview" style="background: #f0f0f0; display: flex; align-items: center; justify-content: center; font-size: 3rem; color: var(--gray-color);">
                                    <i class="fas fa-user-md"></i>
                                </div>
                            <?php endif; ?>
                            
                            <div class="photo-upload-area" onclick="document.getElementById('profile_picture').click()">
                                <i class="fas fa-cloud-upload-alt" style="font-size: 3rem; color: var(--gray-color); margin-bottom: 1rem;"></i>
                                <p>Click to upload or drag and drop</p>
                                <p style="color: var(--gray-color); font-size: 0.9rem;">JPG, PNG or GIF (Max 5MB)</p>
                            </div>
                            
                            <form method="POST" action="" enctype="multipart/form-data" id="photoForm">
                                <input type="hidden" name="action" value="upload_photo">
                                <input type="file" id="profile_picture" name="profile_picture" 
                                       accept="image/*" style="display: none;" onchange="previewPhoto(event)">
                                
                                <div id="photoPreview" style="display: none; margin-top: 1rem;">
                                    <h4>Preview:</h4>
                                    <img id="newPhotoPreview" class="photo-preview" src="" alt="Preview">
                                </div>
                                
                                <div style="margin-top: 1.5rem;">
                                    <button type="button" onclick="resetPhoto()" class="btn btn-secondary" style="margin-right: 0.5rem;">
                                        <i class="fas fa-times"></i> Cancel
                                    </button>
                                    <button type="submit" class="btn btn-primary" id="uploadBtn" disabled>
                                        <i class="fas fa-upload"></i> Upload Photo
                                    </button>
                                </div>
                            </form>
                            
                            <div style="background: #d1ecf1; padding: 1rem; border-radius: var(--border-radius); margin-top: 1.5rem; border: 1px solid #bee5eb;">
                                <i class="fas fa-info-circle" style="color: #0c5460;"></i>
                                <strong>Photo Guidelines:</strong> Use a professional headshot with good lighting. 
                                Face should be clearly visible. Square or portrait orientation recommended.
                            </div>
                        </div>
                    </div>
                </div>

                <div id="passwordTab" class="tab-content">
                    <div class="profile-card">
                        <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                            <i class="fas fa-key"></i> Change Password
                        </h2>
                        
                        <form method="POST" action="" id="passwordForm">
                            <input type="hidden" name="action" value="change_password">
                            
                            <div class="form-group">
                                <label for="current_password">Current Password *</label>
                                <input type="password" id="current_password" name="current_password" 
                                       required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);">
                            </div>
                            
                            <div class="form-group">
                                <label for="new_password">New Password *</label>
                                <input type="password" id="new_password" name="new_password" 
                                       required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);" 
                                       minlength="8" oninput="checkPasswordStrength(this.value)">
                                <div class="password-strength">
                                    <div class="password-strength-bar" id="passwordStrengthBar"></div>
                                </div>
                                <small style="color: var(--gray-color);" id="passwordStrengthText">Password strength</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="confirm_password">Confirm New Password *</label>
                                <input type="password" id="confirm_password" name="confirm_password" 
                                       required style="width: 100%; padding: 0.8rem; border: 2px solid #e1e5eb; border-radius: var(--border-radius);" 
                                       minlength="8" oninput="checkPasswordMatch()">
                                <small style="color: var(--gray-color);" id="passwordMatchText"></small>
                            </div>
                            
                            <div class="password-requirements">
                                <i class="fas fa-shield-alt"></i>
                                <strong>Password Requirements:</strong>
                                <ul style="margin-top: 0.5rem; margin-bottom: 0;">
                                    <li>At least 8 characters long</li>
                                    <li>Include uppercase and lowercase letters</li>
                                    <li>Include at least one number</li>
                                    <li>Include at least one special character</li>
                                </ul>
                            </div>
                            
                            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 1rem;" id="passwordSubmitBtn" disabled>
                                <i class="fas fa-sync-alt"></i> Change Password
                            </button>
                        </form>
                    </div>
                </div>
                
                <div class="profile-card">
                    <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">
                        <i class="fas fa-file-alt"></i> Professional Bio Preview
                    </h2>
                    
                    <div class="bio-preview">
                        <?php if (!empty($therapist_details['bio'])): ?>
                            <?php echo nl2br(htmlspecialchars($therapist_details['bio'])); ?>
                        <?php else: ?>
                            <p style="color: var(--gray-color); text-align: center; font-style: italic;">
                                Your professional bio will appear here. Please complete your professional information.
                            </p>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!empty($therapist_details['therapy_approach'])): ?>
                    <div style="margin-top: 1.5rem;">
                        <h4 style="color: var(--secondary-color); margin-bottom: 1rem;">
                            <i class="fas fa-hands-helping"></i> Therapy Approach
                        </h4>
                        <p><?php echo nl2br(htmlspecialchars($therapist_details['therapy_approach'])); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer" style="margin-top: 3rem;">
        <div class="footer-content">
            <div class="footer-section">
                <h3>Therapist Portal</h3>
                <p>Professional profile management.</p>
            </div>
            
            <div class="footer-section">
                <h3>Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="my_patients.php">Patient Management</a></li>
                    <li><a href="session_notes.php">Clinical Documentation</a></li>
                </ul>
            </div>
            
            <div class="footer-section">
                <h3>Support</h3>
                <ul class="footer-links">
                    <li><a href="#">Profile Verification</a></li>
                    <li><a href="#">Technical Support</a></li>
                    <li><a href="#">Admin Contact</a></li>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p>&copy; 2024 MindCare Connect • Therapist Profile • License #<?php echo htmlspecialchars($therapist_details['license_number']); ?></p>
        </div>
    </footer>

    <script>
        // Tab functionality
        document.querySelectorAll('.tab-btn').forEach(button => {
            button.addEventListener('click', function() {
                // Remove active class from all buttons and tabs
                document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
                document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
                
                // Add active class to clicked button
                this.classList.add('active');
                
                // Show corresponding tab
                const tabId = this.getAttribute('data-tab') + 'Tab';
                document.getElementById(tabId).classList.add('active');
            });
        });
        
        // Photo preview
        function previewPhoto(event) {
            const file = event.target.files[0];
            const preview = document.getElementById('newPhotoPreview');
            const uploadBtn = document.getElementById('uploadBtn');
            const previewDiv = document.getElementById('photoPreview');
            
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    previewDiv.style.display = 'block';
                    uploadBtn.disabled = false;
                };
                reader.readAsDataURL(file);
            }
        }
        
        function resetPhoto() {
            document.getElementById('profile_picture').value = '';
            document.getElementById('photoPreview').style.display = 'none';
            document.getElementById('uploadBtn').disabled = true;
        }
        
        // Password strength checker
        function checkPasswordStrength(password) {
            let strength = 0;
            
            // Length check
            if (password.length >= 8) strength += 25;
            if (password.length >= 12) strength += 25;
            
            // Character type checks
            if (/[A-Z]/.test(password)) strength += 25;
            if (/[a-z]/.test(password)) strength += 25;
            if (/[0-9]/.test(password)) strength += 25;
            if (/[^A-Za-z0-9]/.test(password)) strength += 25;
            
            // Cap at 100
            strength = Math.min(strength, 100);
            
            const bar = document.getElementById('passwordStrengthBar');
            const text = document.getElementById('passwordStrengthText');
            
            bar.className = 'password-strength-bar';
            
            if (strength < 25) {
                bar.classList.add('password-weak');
                bar.style.width = '25%';
                bar.style.backgroundColor = 'var(--danger-color)';
                text.textContent = 'Weak';
                text.style.color = 'var(--danger-color)';
            } else if (strength < 50) {
                bar.classList.add('password-fair');
                bar.style.width = '50%';
                bar.style.backgroundColor = 'var(--warning-color)';
                text.textContent = 'Fair';
                text.style.color = 'var(--warning-color)';
            } else if (strength < 75) {
                bar.classList.add('password-good');
                bar.style.width = '75%';
                bar.style.backgroundColor = '#17a2b8';
                text.textContent = 'Good';
                text.style.color = '#17a2b8';
            } else {
                bar.classList.add('password-strong');
                bar.style.width = '100%';
                bar.style.backgroundColor = 'var(--success-color)';
                text.textContent = 'Strong';
                text.style.color = 'var(--success-color)';
            }
            
            checkPasswordValidity();
        }
        
        // Password match checker
        function checkPasswordMatch() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const text = document.getElementById('passwordMatchText');
            const confirmField = document.getElementById('confirm_password');
            
            if (confirmPassword === '') {
                text.textContent = '';
                confirmField.style.borderColor = '';
            } else if (newPassword === confirmPassword) {
                text.textContent = 'Passwords match';
                text.style.color = 'var(--success-color)';
                confirmField.style.borderColor = 'var(--success-color)';
            } else {
                text.textContent = 'Passwords do not match';
                text.style.color = 'var(--danger-color)';
                confirmField.style.borderColor = 'var(--danger-color)';
            }
            
            checkPasswordValidity();
        }
        
        function checkPasswordValidity() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const currentPassword = document.getElementById('current_password').value;
            const submitBtn = document.getElementById('passwordSubmitBtn');
            
            const isValid = newPassword.length >= 8 && 
                           newPassword === confirmPassword && 
                           currentPassword.length > 0 &&
                           checkPasswordRequirements(newPassword);
            
            submitBtn.disabled = !isValid;
        }
        
        function checkPasswordRequirements(password) {
            const hasUpper = /[A-Z]/.test(password);
            const hasLower = /[a-z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            const hasSpecial = /[^A-Za-z0-9]/.test(password);
            
            return hasUpper && hasLower && hasNumber && hasSpecial;
        }
        
        // Bio character counter
        document.addEventListener('DOMContentLoaded', function() {
            const bioField = document.getElementById('bio');
            const bioCounter = document.getElementById('bioCounter');
            
            if (bioField && bioCounter) {
                function updateBioCounter() {
                    const length = bioField.value.length;
                    bioCounter.textContent = `${length} characters`;
                    
                    if (length < 200) {
                        bioCounter.style.color = 'var(--danger-color)';
                    } else if (length < 500) {
                        bioCounter.style.color = 'var(--warning-color)';
                    } else {
                        bioCounter.style.color = 'var(--success-color)';
                    }
                }
                
                bioField.addEventListener('input', updateBioCounter);
                updateBioCounter();
            }
            
            // Initialize password fields
            checkPasswordStrength('');
            checkPasswordMatch();
            
            // Set max date for date of birth (must be 21+)
            const dobField = document.getElementById('date_of_birth');
            if (dobField) {
                const today = new Date();
                const minDate = new Date(today.getFullYear() - 100, today.getMonth(), today.getDate());
                const maxDate = new Date(today.getFullYear() - 21, today.getMonth(), today.getDate());
                
                dobField.min = minDate.toISOString().split('T')[0];
                dobField.max = maxDate.toISOString().split('T')[0];
            }
        });
    </script>
</body>
</html>