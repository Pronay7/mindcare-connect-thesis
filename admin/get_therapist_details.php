<?php
session_start();

// Check if user is logged in as admin
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] != 'admin') {
    die("Unauthorized access.");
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
$therapist_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$query = $conn->prepare("
    SELECT u.*, t.*, 
           (SELECT COUNT(*) FROM appointments WHERE therapist_id = u.id) as total_appointments,
           (SELECT COUNT(*) FROM appointments WHERE therapist_id = u.id AND status = 'completed') as completed_sessions,
           (SELECT COUNT(*) FROM appointments WHERE therapist_id = u.id AND status = 'scheduled') as upcoming_sessions,
           (SELECT COUNT(DISTINCT patient_id) FROM appointments WHERE therapist_id = u.id) as total_patients
    FROM therapists t 
    JOIN users u ON t.user_id = u.id 
    WHERE t.id = ?
");
$query->bind_param("i", $therapist_id);
$query->execute();
$result = $query->get_result();
$therapist = $result->fetch_assoc();

if (!$therapist) {
    die("Therapist not found.");
}

// Get recent appointments
$appointments_query = $conn->prepare("
    SELECT a.*, u.full_name as patient_name 
    FROM appointments a 
    JOIN users u ON a.patient_id = u.id 
    WHERE a.therapist_id = ? 
    ORDER BY a.appointment_date DESC, a.appointment_time DESC 
    LIMIT 5
");
$appointments_query->bind_param("i", $therapist['user_id']);
$appointments_query->execute();
$appointments_result = $appointments_query->get_result();
$recent_appointments = [];
while ($row = $appointments_result->fetch_assoc()) {
    $recent_appointments[] = $row;
}

$conn->close();
?>

<h2 style="color: var(--secondary-color); margin-bottom: 1.5rem; display: flex; align-items: center; gap: 1rem;">
    <i class="fas fa-user-md"></i> Therapist Details
    <?php if (!$therapist['is_verified_by_admin']): ?>
        <span style="background: var(--warning-color); color: white; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem;">
            <i class="fas fa-clock"></i> Pending Verification
        </span>
    <?php elseif (!$therapist['is_active']): ?>
        <span style="background: var(--danger-color); color: white; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem;">
            <i class="fas fa-ban"></i> Suspended
        </span>
    <?php else: ?>
        <span style="background: var(--success-color); color: white; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem;">
            <i class="fas fa-check-circle"></i> Active & Verified
        </span>
    <?php endif; ?>
</h2>

<div class="therapist-details">
    <!-- Personal Information -->
    <div class="detail-item">
        <div class="detail-label">Full Name</div>
        <div class="detail-value"><?php echo htmlspecialchars($therapist['full_name']); ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Email Address</div>
        <div class="detail-value"><?php echo htmlspecialchars($therapist['email']); ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Username</div>
        <div class="detail-value">@<?php echo htmlspecialchars($therapist['username']); ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Phone Number</div>
        <div class="detail-value"><?php echo htmlspecialchars($therapist['phone'] ?: 'Not provided'); ?></div>
    </div>
    
    <!-- Professional Information -->
    <div class="detail-item">
        <div class="detail-label">License Number</div>
        <div class="detail-value" style="font-family: monospace;"><?php echo htmlspecialchars($therapist['license_number']); ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Specialization</div>
        <div class="detail-value"><?php echo htmlspecialchars($therapist['specialization']); ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Qualification</div>
        <div class="detail-value"><?php echo htmlspecialchars($therapist['qualification']); ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Years of Experience</div>
        <div class="detail-value"><?php echo $therapist['years_experience']; ?> years</div>
    </div>
    
    <!-- Practice Information -->
    <div class="detail-item">
        <div class="detail-label">Consultation Fee</div>
        <div class="detail-value">$<?php echo number_format($therapist['consultation_fee'], 2); ?> per session</div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Total Appointments</div>
        <div class="detail-value"><?php echo $therapist['total_appointments']; ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Completed Sessions</div>
        <div class="detail-value"><?php echo $therapist['completed_sessions']; ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Upcoming Sessions</div>
        <div class="detail-value"><?php echo $therapist['upcoming_sessions']; ?></div>
    </div>
    
    <!-- Account Information -->
    <div class="detail-item">
        <div class="detail-label">Account Created</div>
        <div class="detail-value"><?php echo date('F j, Y g:i A', strtotime($therapist['created_at'])); ?></div>
    </div>
    
    <div class="detail-item">
        <div class="detail-label">Last Profile Update</div>
        <div class="detail-value"><?php echo date('F j, Y g:i A', strtotime($therapist['updated_at'])); ?></div>
    </div>
    
    <?php if ($therapist['verified_at']): ?>
    <div class="detail-item">
        <div class="detail-label">Verified On</div>
        <div class="detail-value"><?php echo date('F j, Y g:i A', strtotime($therapist['verified_at'])); ?></div>
    </div>
    <?php endif; ?>
</div>

<!-- Bio -->
<div style="margin: 1.5rem 0; padding: 1rem; background: #f8f9fa; border-radius: var(--border-radius);">
    <div class="detail-label">Professional Bio</div>
    <div style="color: var(--secondary-color); line-height: 1.6;">
        <?php echo nl2br(htmlspecialchars($therapist['bio'] ?: 'No bio provided.')); ?>
    </div>
</div>

<!-- Languages -->
<?php if ($therapist['languages']): ?>
<div style="margin: 1.5rem 0; padding: 1rem; background: #f8f9fa; border-radius: var(--border-radius);">
    <div class="detail-label">Languages Spoken</div>
    <div style="color: var(--secondary-color);">
        <?php echo htmlspecialchars($therapist['languages']); ?>
    </div>
</div>
<?php endif; ?>

<!-- Availability -->
<?php if ($therapist['availability']): ?>
<div style="margin: 1.5rem 0; padding: 1rem; background: #f8f9fa; border-radius: var(--border-radius);">
    <div class="detail-label">Availability</div>
    <div style="color: var(--secondary-color);">
        <?php echo htmlspecialchars($therapist['availability']); ?>
    </div>
</div>
<?php endif; ?>

<!-- Recent Appointments -->
<?php if (!empty($recent_appointments)): ?>
<div style="margin: 1.5rem 0;">
    <h3 style="color: var(--secondary-color); margin-bottom: 1rem;">
        <i class="fas fa-history"></i> Recent Appointments
    </h3>
    <div style="background: white; border-radius: var(--border-radius); border: 1px solid #eee; overflow: hidden;">
        <?php foreach ($recent_appointments as $appointment): ?>
            <div style="padding: 1rem; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <div style="font-weight: 600;"><?php echo htmlspecialchars($appointment['patient_name']); ?></div>
                    <div style="color: var(--gray-color); font-size: 0.9rem;">
                        <?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?> 
                        at <?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?>
                    </div>
                </div>
                <div>
                    <span style="padding: 0.25rem 0.75rem; background: #e9ecef; border-radius: 20px; font-size: 0.8rem;">
                        <?php echo ucfirst($appointment['status']); ?>
                    </span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
    <button type="button" onclick="hideTherapistModal()" class="btn btn-secondary" style="flex: 1;">
        Close
    </button>
    <?php if (!$therapist['is_verified_by_admin']): ?>
        <a href="manage_therapists.php?action=verify&id=<?php echo $therapist_id; ?>" 
           class="btn btn-success" style="flex: 1;"
           onclick="return confirm('Verify this therapist? This will allow them to accept appointments.')">
            <i class="fas fa-check"></i> Verify Now
        </a>
    <?php elseif ($therapist['is_active']): ?>
        <a href="manage_therapists.php?action=suspend&id=<?php echo $therapist_id; ?>" 
           class="btn btn-warning" style="flex: 1;"
           onclick="return confirm('Suspend this therapist? They will not be able to login or accept appointments.')">
            <i class="fas fa-ban"></i> Suspend Account
        </a>
    <?php else: ?>
        <a href="manage_therapists.php?action=activate&id=<?php echo $therapist_id; ?>" 
           class="btn btn-success" style="flex: 1;"
           onclick="return confirm('Activate this therapist?')">
            <i class="fas fa-user-check"></i> Activate Account
        </a>
    <?php endif; ?>
</div>