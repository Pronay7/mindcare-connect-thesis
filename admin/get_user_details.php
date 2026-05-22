<?php
session_start();

// Security Check
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] != 'admin') {
    echo '<div style="text-align:center; padding:2rem; color:red;">Access Denied</div>';
    exit();
}

// Database Connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if (isset($_GET['id'])) {
    $user_id = intval($_GET['id']);

    // 1. Fetch Basic User Info
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user) {
        // 2. Fetch Therapist Details (if applicable)
        $therapist = null;
        if ($user['role'] == 'therapist') {
            $t_stmt = $conn->prepare("SELECT * FROM therapists WHERE user_id = ?");
            $t_stmt->bind_param("i", $user_id);
            $t_stmt->execute();
            $therapist = $t_stmt->get_result()->fetch_assoc();
            $t_stmt->close();
        }
        
        // --- PROFESSIONAL LAYOUT OUTPUT ---
        ?>
        <div style="background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); padding: 2rem; border-radius: 12px; text-align: center; margin-bottom: 2rem;">
            <div style="width: 80px; height: 80px; margin: 0 auto 1rem; border-radius: 50%; background: linear-gradient(135deg, #5d9cec, #3867d6); color: white; display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 700; box-shadow: 0 4px 15px rgba(93, 156, 236, 0.4);">
                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
            </div>
            
            <h2 style="margin: 0; color: #2d3748; font-size: 1.5rem;"><?php echo htmlspecialchars($user['full_name']); ?></h2>
            <div style="margin-top: 0.5rem; display: flex; align-items: center; justify-content: center; gap: 0.5rem;">
                <span style="padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;
                    <?php echo $user['role'] == 'admin' ? 'background:#e2e8f0; color:#2d3748;' : 
                              ($user['role'] == 'therapist' ? 'background:#d1ecf1; color:#0c5460;' : 
                              'background:#d4edda; color:#155724;'); ?>">
                    <?php echo $user['role']; ?>
                </span>
                
                <?php if ($user['is_active']): ?>
                    <span style="color: #28a745; font-size: 0.85rem;"><i class="fas fa-check-circle"></i> Active</span>
                <?php else: ?>
                    <span style="color: #dc3545; font-size: 0.85rem;"><i class="fas fa-ban"></i> Inactive</span>
                <?php endif; ?>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
            
            <div style="background: white; padding: 1.5rem; border-radius: 12px; border: 1px solid #eee;">
                <h4 style="margin: 0 0 1rem 0; color: #5d9cec; border-bottom: 2px solid #f0f0f0; padding-bottom: 0.5rem;">
                    <i class="fas fa-user-circle"></i> Personal Info
                </h4>
                
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0; letter-spacing: 0.5px;">Email</label>
                    <div style="font-weight: 500; color: #2d3748;"><?php echo htmlspecialchars($user['email']); ?></div>
                </div>
                
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0; letter-spacing: 0.5px;">Username</label>
                    <div style="font-weight: 500; color: #2d3748;">@<?php echo htmlspecialchars($user['username']); ?></div>
                </div>

                <div style="margin-bottom: 1rem;">
                    <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0; letter-spacing: 0.5px;">Phone</label>
                    <div style="font-weight: 500; color: #2d3748;"><?php echo htmlspecialchars($user['phone'] ?: 'N/A'); ?></div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0;">DOB</label>
                        <div style="font-weight: 500;"><?php echo $user['date_of_birth'] ? date('M j, Y', strtotime($user['date_of_birth'])) : '-'; ?></div>
                    </div>
                    <div>
                        <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0;">Gender</label>
                        <div style="font-weight: 500; text-transform: capitalize;"><?php echo htmlspecialchars($user['gender'] ?: '-'); ?></div>
                    </div>
                </div>
            </div>

            <div style="background: white; padding: 1.5rem; border-radius: 12px; border: 1px solid #eee;">
                <?php if ($user['role'] == 'therapist' && $therapist): ?>
                    <h4 style="margin: 0 0 1rem 0; color: #5d9cec; border-bottom: 2px solid #f0f0f0; padding-bottom: 0.5rem;">
                        <i class="fas fa-briefcase"></i> Professional Profile
                    </h4>
                    
                    <div style="margin-bottom: 1rem;">
                        <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0;">Specialization</label>
                        <div style="font-weight: 600; color: #2d3748;"><?php echo htmlspecialchars($therapist['specialization'] ?: 'General'); ?></div>
                    </div>

                    <div style="margin-bottom: 1rem;">
                        <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0;">License</label>
                        <div style="font-family: monospace; background: #f7fafc; padding: 0.2rem 0.5rem; border-radius: 4px; display: inline-block;">
                            <?php echo htmlspecialchars($therapist['license_number']); ?>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                        <div>
                            <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0;">Experience</label>
                            <div style="font-weight: 500;"><?php echo $therapist['years_experience']; ?> Years</div>
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0;">Fee</label>
                            <div style="font-weight: 600; color: #28a745;">$<?php echo number_format($therapist['consultation_fee'], 2); ?></div>
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.75rem; text-transform: uppercase; color: #a0aec0;">Status</label>
                        <?php if ($therapist['is_verified_by_admin']): ?>
                            <div style="color: #155724; font-weight: 600; font-size: 0.9rem;"><i class="fas fa-certificate"></i> Verified Therapist</div>
                        <?php else: ?>
                            <div style="color: #856404; font-weight: 600; font-size: 0.9rem;"><i class="fas fa-clock"></i> Verification Pending</div>
                        <?php endif; ?>
                    </div>

                <?php else: ?>
                    <h4 style="margin: 0 0 1rem 0; color: #5d9cec; border-bottom: 2px solid #f0f0f0; padding-bottom: 0.5rem;">
                        <i class="fas fa-chart-line"></i> Account Stats
                    </h4>
                    <div style="text-align: center; padding: 2rem 0; color: #718096;">
                        <i class="fas fa-history" style="font-size: 2rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                        <div>Joined on<br><strong><?php echo date('F j, Y', strtotime($user['created_at'])); ?></strong></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    } else {
        echo '<p style="text-align:center; color:#718096;">User not found.</p>';
    }
}
$conn->close();
?>