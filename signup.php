<?php
// Start session
session_start();

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize variables
$error = "";
$success = "";
$full_name = $email = $username = $phone = $dob = $gender = "";
$role = isset($_GET['role']) ? $_GET['role'] : 'patient';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get form data
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $username = trim($_POST['username']);
    $phone = trim($_POST['phone']);
    $dob = $_POST['dob'];
    $gender = $_POST['gender'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = $_POST['role'];
    
    // Additional fields for therapists
    $license_number = isset($_POST['license_number']) ? trim($_POST['license_number']) : '';
    $specialization = isset($_POST['specialization']) ? trim($_POST['specialization']) : '';
    $qualification = isset($_POST['qualification']) ? trim($_POST['qualification']) : '';
    $years_experience = isset($_POST['years_experience']) ? intval($_POST['years_experience']) : 0;
    $consultation_fee = isset($_POST['consultation_fee']) ? floatval($_POST['consultation_fee']) : 0;
    $bio = isset($_POST['bio']) ? trim($_POST['bio']) : '';
    
    // Validate required fields
    if (empty($full_name) || empty($email) || empty($username) || empty($password)) {
        $error = "Please fill in all required fields.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } else {
        // Check if email already exists
        $check_email = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check_email->bind_param("s", $email);
        $check_email->execute();
        $check_email->store_result();
        
        if ($check_email->num_rows > 0) {
            $error = "Email already registered. Please use a different email or login.";
        } else {
            // Check if username already exists
            $check_username = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $check_username->bind_param("s", $username);
            $check_username->execute();
            $check_username->store_result();
            
            if ($check_username->num_rows > 0) {
                $error = "Username already taken. Please choose a different username.";
            } else {
                // Hash password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Insert into users table
                    $stmt = $conn->prepare("INSERT INTO users (email, password_hash, role, full_name, username, phone, date_of_birth, gender, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $is_verified = ($role == 'patient') ? 1 : 0; // Patients are auto-verified, therapists need admin verification
                    $stmt->bind_param("ssssssssi", $email, $password_hash, $role, $full_name, $username, $phone, $dob, $gender, $is_verified);
                    
                    if ($stmt->execute()) {
                        $user_id = $stmt->insert_id;
                        
                        // If therapist, insert into therapists table
                        if ($role == 'therapist') {
                            $therapist_stmt = $conn->prepare("INSERT INTO therapists (user_id, license_number, specialization, qualification, years_experience, consultation_fee, bio, is_verified_by_admin) VALUES (?, ?, ?, ?, ?, ?, ?, 0)");
                            $therapist_stmt->bind_param("isssids", $user_id, $license_number, $specialization, $qualification, $years_experience, $consultation_fee, $bio);
                            
                            if (!$therapist_stmt->execute()) {
                                throw new Exception("Error creating therapist profile: " . $conn->error);
                            }
                        }
                        
                        // Commit transaction
                        $conn->commit();
                        
                        // Set success message
                        $success = "Registration successful! ";
                        if ($role == 'patient') {
                            $success .= "You can now login and start your journey.";
                        } else {
                            $success .= "Your therapist account is pending admin verification. You'll be notified once verified.";
                        }
                        
                        // Clear form
                        $full_name = $email = $username = $phone = $dob = $gender = "";
                        
                    } else {
                        throw new Exception("Error creating account: " . $conn->error);
                    }
                    
                } catch (Exception $e) {
                    // Rollback transaction on error
                    $conn->rollback();
                    $error = $e->getMessage();
                }
            }
        }
        $check_email->close();
        if (isset($check_username)) {
            $check_username->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
</head>
<body>
    <!-- Emergency Banner -->
    <div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately. This platform is not for emergencies.</span>
    </div>

    <!-- Main Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <!-- Logo -->
            <a href="index.php" class="nav-logo" style="text-decoration: none;">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>

            <!-- Navigation Links -->
            <ul class="nav-links">
                <li><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                <li><a href="login.php"><i class="fas fa-sign-in-alt"></i> Login</a></li>
                <li><a href="signup.php?role=patient" class="btn btn-primary" style="padding: 0.5rem 1.5rem;">
                    <i class="fas fa-user-plus"></i> Sign Up
                </a></li>
            </ul>
        </div>
    </nav>

    <!-- Signup Form -->
    <div class="auth-container">
        <div class="auth-header">
            <h1>Create Your Account</h1>
            <p>Join MindCare Connect as <?php echo ucfirst($role); ?></p>
            <div style="margin-top: 1rem;">
                <a href="signup.php?role=patient" class="btn <?php echo ($role == 'patient') ? 'btn-primary' : 'btn-secondary'; ?>" style="padding: 0.5rem 1rem;">
                    Patient
                </a>
                <a href="signup.php?role=therapist" class="btn <?php echo ($role == 'therapist') ? 'btn-primary' : 'btn-secondary'; ?>" style="padding: 0.5rem 1rem;">
                    Therapist
                </a>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="error-message" id="errorMessage" style="display: block;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success-message" id="successMessage" style="display: block;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" id="signupForm">
            <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">
            
            <!-- Basic Information -->
            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($full_name); ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
            </div>

            <div class="form-group">
                <label for="username">Username *</label>
                <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($phone); ?>">
                </div>
                
                <div class="form-group">
                    <label for="dob">Date of Birth</label>
                    <input type="date" id="dob" name="dob" value="<?php echo htmlspecialchars($dob); ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="gender">Gender</label>
                <select id="gender" name="gender">
                    <option value="">Select Gender</option>
                    <option value="male" <?php echo ($gender == 'male') ? 'selected' : ''; ?>>Male</option>
                    <option value="female" <?php echo ($gender == 'female') ? 'selected' : ''; ?>>Female</option>
                    <option value="other" <?php echo ($gender == 'other') ? 'selected' : ''; ?>>Other</option>
                    <option value="prefer_not_to_say" <?php echo ($gender == 'prefer_not_to_say') ? 'selected' : ''; ?>>Prefer not to say</option>
                </select>
            </div>

            <!-- Password Fields -->
            <div class="form-row">
                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required minlength="8">
                    <small style="color: var(--gray-color);">Minimum 8 characters</small>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="8">
                </div>
            </div>

            <!-- Therapist Specific Fields -->
            <?php if ($role == 'therapist'): ?>
                <div id="therapistFields" style="border-top: 2px solid var(--accent-color); padding-top: 1rem; margin-top: 1rem;">
                    <h3 style="color: var(--secondary-color); margin-bottom: 1rem;">Professional Information</h3>
                    
                    <div class="form-group">
                        <label for="license_number">License Number *</label>
                        <input type="text" id="license_number" name="license_number" value="<?php echo isset($license_number) ? htmlspecialchars($license_number) : ''; ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="specialization">Specialization *</label>
                        <select id="specialization" name="specialization" required>
                            <option value="">Select Specialization</option>
                            <option value="clinical_psychology" <?php echo (isset($specialization) && $specialization == 'clinical_psychology') ? 'selected' : ''; ?>>Clinical Psychology</option>
                            <option value="counseling_psychology" <?php echo (isset($specialization) && $specialization == 'counseling_psychology') ? 'selected' : ''; ?>>Counseling Psychology</option>
                            <option value="psychiatry" <?php echo (isset($specialization) && $specialization == 'psychiatry') ? 'selected' : ''; ?>>Psychiatry</option>
                            <option value="marriage_family_therapy" <?php echo (isset($specialization) && $specialization == 'marriage_family_therapy') ? 'selected' : ''; ?>>Marriage & Family Therapy</option>
                            <option value="trauma_therapy" <?php echo (isset($specialization) && $specialization == 'trauma_therapy') ? 'selected' : ''; ?>>Trauma Therapy</option>
                            <option value="child_adolescent" <?php echo (isset($specialization) && $specialization == 'child_adolescent') ? 'selected' : ''; ?>>Child & Adolescent Therapy</option>
                            <option value="addiction_counseling" <?php echo (isset($specialization) && $specialization == 'addiction_counseling') ? 'selected' : ''; ?>>Addiction Counseling</option>
                            <option value="other" <?php echo (isset($specialization) && $specialization == 'other') ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="qualification">Highest Qualification *</label>
                        <input type="text" id="qualification" name="qualification" value="<?php echo isset($qualification) ? htmlspecialchars($qualification) : ''; ?>" required placeholder="e.g., PhD in Clinical Psychology">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="years_experience">Years of Experience *</label>
                            <input type="number" id="years_experience" name="years_experience" value="<?php echo isset($years_experience) ? htmlspecialchars($years_experience) : '0'; ?>" required min="0">
                        </div>
                        
                        <div class="form-group">
                            <label for="consultation_fee">Consultation Fee ($) *</label>
                            <input type="number" id="consultation_fee" name="consultation_fee" value="<?php echo isset($consultation_fee) ? htmlspecialchars($consultation_fee) : '0'; ?>" required min="0" step="0.01">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="bio">Professional Bio *</label>
                        <textarea id="bio" name="bio" rows="4" required placeholder="Tell us about your professional background, approach to therapy, etc."><?php echo isset($bio) ? htmlspecialchars($bio) : ''; ?></textarea>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Terms and Conditions -->
            <div class="form-check">
                <input type="checkbox" id="terms" name="terms" required>
                <label for="terms">I agree to the <a href="#" style="color: var(--primary-color);">Terms of Service</a> and <a href="#" style="color: var(--primary-color);">Privacy Policy</a> *</label>
            </div>

            <div class="form-check">
                <input type="checkbox" id="emergency_acknowledge" name="emergency_acknowledge" required>
                <label for="emergency_acknowledge">I acknowledge that this platform is <strong>NOT for emergencies</strong> *</label>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                <i class="fas fa-user-plus"></i> Create Account
            </button>

            <p style="text-align: center; margin-top: 1rem;">
                Already have an account? <a href="login.php" style="color: var(--primary-color);">Login here</a>
            </p>
        </form>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-section">
                <h3>MindCare Connect</h3>
                <p>Secure, professional mental health services.</p>
            </div>
            
            <div class="footer-section">
                <h3>Need Help?</h3>
                <ul class="footer-links">
                    <li><a href="login.php">Login Assistance</a></li>
                    <li><a href="emergency.php">Emergency Resources</a></li>
                    <li><a href="#">Contact Support</a></li>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p>&copy; 2024 MindCare Connect. All rights reserved. | <strong>NOT FOR EMERGENCIES</strong></p>
        </div>
    </footer>

    <script>
        // Form validation
        document.getElementById('signupForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const terms = document.getElementById('terms').checked;
            const emergencyAck = document.getElementById('emergency_acknowledge').checked;
            
            // Check passwords match
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                document.getElementById('confirm_password').focus();
                return false;
            }
            
            // Check password strength
            if (password.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters long!');
                document.getElementById('password').focus();
                return false;
            }
            
            // Check terms and emergency acknowledgment
            if (!terms || !emergencyAck) {
                e.preventDefault();
                alert('You must agree to the terms and acknowledge that this platform is not for emergencies.');
                return false;
            }
            
            // Therapist specific validation
            const role = '<?php echo $role; ?>';
            if (role === 'therapist') {
                const license = document.getElementById('license_number').value;
                const fee = document.getElementById('consultation_fee').value;
                
                if (!license.trim()) {
                    e.preventDefault();
                    alert('License number is required for therapists.');
                    document.getElementById('license_number').focus();
                    return false;
                }
                
                if (parseFloat(fee) <= 0) {
                    e.preventDefault();
                    alert('Consultation fee must be greater than 0.');
                    document.getElementById('consultation_fee').focus();
                    return false;
                }
            }
            
            return true;
        });
        
        // Real-time password strength check
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const strengthIndicator = document.createElement('div');
            strengthIndicator.id = 'passwordStrength';
            
            let strength = 0;
            let message = '';
            let color = '';
            
            // Check password length
            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            
            // Check for uppercase, lowercase, numbers, special chars
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            // Determine strength level
            if (strength <= 2) {
                message = 'Weak password';
                color = 'var(--danger-color)';
            } else if (strength <= 4) {
                message = 'Moderate password';
                color = 'var(--warning-color)';
            } else {
                message = 'Strong password';
                color = 'var(--success-color)';
            }
            
            // Update or create indicator
            let indicator = document.getElementById('passwordStrength');
            if (!indicator) {
                indicator = strengthIndicator;
                this.parentNode.appendChild(indicator);
            }
            
            indicator.innerHTML = `<small style="color: ${color};">${message}</small>`;
            indicator.style.marginTop = '5px';
        });
        
        // Clear error/success messages after 5 seconds
        setTimeout(() => {
            const errorMsg = document.getElementById('errorMessage');
            const successMsg = document.getElementById('successMessage');
            
            if (errorMsg) errorMsg.style.display = 'none';
            if (successMsg) successMsg.style.display = 'none';
        }, 5000);
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>