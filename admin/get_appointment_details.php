<?php
session_start();

// Check if user is logged in as admin
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] != 'admin') {
    echo '<p class="text-center text-danger">Access Denied</p>';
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

if (isset($_GET['id'])) {
    $appt_id = intval($_GET['id']);

    // Get Full Appointment Details
    $query = "
        SELECT a.*, 
               p.full_name as patient_name, p.email as patient_email, p.phone as patient_phone,
               t.full_name as therapist_name, t.email as therapist_email, th.specialization
        FROM appointments a
        JOIN users p ON a.patient_id = p.id
        JOIN users t ON a.therapist_id = t.id
        LEFT JOIN therapists th ON t.id = th.user_id
        WHERE a.id = ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $appt_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $appt = $result->fetch_assoc();
    $stmt->close();

    if ($appt) {
        // --- OUTPUT HTML ---
        ?>
        <div style="text-align: center; margin-bottom: 2rem; background: linear-gradient(135deg, #f8f9fa, #e9ecef); padding: 2rem; border-radius: 12px;">
            <h4 style="margin: 0; color: #778ca3; font-weight: 500;">Appointment ID #<?php echo $appt['id']; ?></h4>
            <h2 style="margin: 0.5rem 0; color: #3867d6;">
                <?php echo date('l, F j, Y', strtotime($appt['appointment_date'])); ?>
            </h2>
            <div style="font-size: 1.5rem; font-weight: 700; color: #2d3748;">
                <?php echo date('g:i A', strtotime($appt['appointment_time'])); ?>
            </div>
            <div style="margin-top: 1rem;">
                <span style="padding: 0.4rem 1rem; border-radius: 20px; font-weight: 600; text-transform: uppercase; font-size: 0.9rem; 
                    background: <?php echo ($appt['status']=='scheduled'?'#d4edda':($appt['status']=='cancelled'?'#f8d7da':'#d1ecf1')); ?>;
                    color: <?php echo ($appt['status']=='scheduled'?'#155724':($appt['status']=='cancelled'?'#721c24':'#0c5460')); ?>;">
                    <?php echo ucfirst($appt['status']); ?>
                </span>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
            
            <div style="background: white; border: 1px solid #eee; padding: 1.5rem; border-radius: 12px;">
                <h4 style="border-bottom: 2px solid #f0f0f0; padding-bottom: 0.5rem; margin-bottom: 1rem; color: #2d3748;">
                    <i class="fas fa-user"></i> Patient
                </h4>
                <div style="margin-bottom: 0.5rem;">
                    <label style="display: block; font-size: 0.8rem; color: #778ca3;">Name</label>
                    <div style="font-weight: 600;"><?php echo htmlspecialchars($appt['patient_name']); ?></div>
                </div>
                <div style="margin-bottom: 0.5rem;">
                    <label style="display: block; font-size: 0.8rem; color: #778ca3;">Contact</label>
                    <div><?php echo htmlspecialchars($appt['patient_email']); ?></div>
                    <div><?php echo htmlspecialchars($appt['patient_phone']); ?></div>
                </div>
            </div>

            <div style="background: white; border: 1px solid #eee; padding: 1.5rem; border-radius: 12px;">
                <h4 style="border-bottom: 2px solid #f0f0f0; padding-bottom: 0.5rem; margin-bottom: 1rem; color: #2d3748;">
                    <i class="fas fa-user-md"></i> Therapist
                </h4>
                <div style="margin-bottom: 0.5rem;">
                    <label style="display: block; font-size: 0.8rem; color: #778ca3;">Name</label>
                    <div style="font-weight: 600;"><?php echo htmlspecialchars($appt['therapist_name']); ?></div>
                </div>
                <div style="margin-bottom: 0.5rem;">
                    <label style="display: block; font-size: 0.8rem; color: #778ca3;">Specialization</label>
                    <div><?php echo htmlspecialchars($appt['specialization']); ?></div>
                </div>
            </div>
        </div>

        <div style="margin-top: 2rem; background: #fff; border: 1px solid #eee; padding: 1.5rem; border-radius: 12px;">
            <h4 style="border-bottom: 2px solid #f0f0f0; padding-bottom: 0.5rem; margin-bottom: 1rem; color: #2d3748;">
                <i class="fas fa-info-circle"></i> Session Details
            </h4>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div>
                    <label style="display: block; font-size: 0.8rem; color: #778ca3;">Type</label>
                    <div style="font-weight: 600;"><?php echo ucfirst($appt['session_type'] ?? 'Regular'); ?></div>
                </div>
                <div>
                    <label style="display: block; font-size: 0.8rem; color: #778ca3;">Duration</label>
                    <div style="font-weight: 600;"><?php echo ($appt['duration_minutes'] ?? 60); ?> mins</div>
                </div>
                <div>
                    <label style="display: block; font-size: 0.8rem; color: #778ca3;">Fee</label>
                    <div style="font-weight: 600; color: #28a745;">$<?php echo number_format($appt['amount'], 2); ?></div>
                </div>
            </div>

            <div>
                <label style="display: block; font-size: 0.8rem; color: #778ca3;">Notes / Reason</label>
                <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px; color: #4a5568;">
                    <?php echo nl2br(htmlspecialchars($appt['notes'] ?: 'No notes provided.')); ?>
                </div>
            </div>
            
            <div style="margin-top: 1rem; font-size: 0.8rem; color: #aaa; text-align: right;">
                Created on: <?php echo date('M j, Y g:i A', strtotime($appt['created_at'])); ?>
            </div>
        </div>
        <?php
    } else {
        echo '<p class="text-center">Appointment not found.</p>';
    }
} else {
    echo '<p class="text-center">Invalid Request.</p>';
}
$conn->close();
?>