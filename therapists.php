<?php
session_start();

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get search filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$specialization = isset($_GET['specialization']) ? $_GET['specialization'] : '';
$experience = isset($_GET['experience']) ? $_GET['experience'] : '';
$max_fee = isset($_GET['max_fee']) ? floatval($_GET['max_fee']) : 0;

// Build query
$query = "SELECT u.id, u.full_name, u.profile_picture, t.specialization, t.years_experience, t.consultation_fee, t.bio 
          FROM users u 
          JOIN therapists t ON u.id = t.user_id 
          WHERE u.is_active = 1 AND t.is_verified_by_admin = 1";

$params = [];
$types = "";

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE ? OR t.specialization LIKE ? OR t.bio LIKE ?)";
    $search_param = "%" . $search . "%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
    $types .= "sss";
}

if (!empty($specialization)) {
    $query .= " AND t.specialization = ?";
    $params[] = $specialization;
    $types .= "s";
}

if (!empty($experience) && $experience != 'any') {
    if ($experience == '5+') {
        $query .= " AND t.years_experience >= 5";
    } elseif ($experience == '10+') {
        $query .= " AND t.years_experience >= 10";
    } else {
        $exp_range = explode('-', $experience);
        $query .= " AND t.years_experience BETWEEN ? AND ?";
        $params[] = $exp_range[0];
        $params[] = $exp_range[1];
        $types .= "ii";
    }
}

if ($max_fee > 0) {
    $query .= " AND t.consultation_fee <= ?";
    $params[] = $max_fee;
    $types .= "d";
}

$query .= " ORDER BY t.years_experience DESC, t.consultation_fee ASC";

// Prepare and execute query
$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$therapists = [];
while ($row = $result->fetch_assoc()) {
    $therapists[] = $row;
}

// Get specializations for filter
$specializations_query = $conn->query("SELECT DISTINCT specialization FROM therapists WHERE specialization IS NOT NULL ORDER BY specialization");
$specializations = [];
while ($row = $specializations_query->fetch_assoc()) {
    $specializations[] = $row['specialization'];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find Therapists - MindCare Connect</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        /* Shared Styles from Patient Dashboard */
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

        /* Navbar & Banner */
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
        .btn { padding: 0.6rem 1.2rem; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; border: none; cursor: pointer; font-family: inherit; font-weight: 500; transition: var(--transition); }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { background: var(--secondary-color); transform: translateY(-2px); }
        .btn-secondary { background: #edf2f7; color: var(--dark-color); }
        .btn-secondary:hover { background: #e2e8f0; }
        .btn-accent { background: var(--success-color); color: white; }
        .btn-accent:hover { background: #20bf6b; }

        /* Page Layout */
        .therapists-container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
        
        .page-header { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; }
        .page-header h1 { color: var(--secondary-color); margin-bottom: 0.5rem; }
        .search-container { display: flex; gap: 1rem; margin-top: 1.5rem; flex-wrap: wrap; }
        
        .main-grid { display: grid; grid-template-columns: 280px 1fr; gap: 2rem; }
        
        /* Filters */
        .filters-panel { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); height: fit-content; }
        .filter-group { margin-bottom: 1.5rem; border-bottom: 1px solid #f0f0f0; padding-bottom: 1rem; }
        .filter-group:last-child { border-bottom: none; }
        .filter-group h3 { font-size: 1rem; color: var(--secondary-color); margin-bottom: 1rem; }
        .filter-options { display: flex; flex-direction: column; gap: 0.8rem; }
        .filter-checkbox { display: flex; align-items: center; gap: 0.8rem; cursor: pointer; font-size: 0.95rem; color: var(--gray-color); }
        .filter-checkbox input { accent-color: var(--primary-color); width: 16px; height: 16px; }
        .filter-checkbox:hover { color: var(--primary-color); }

        /* Therapist Cards */
        .therapists-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.5rem; }
        
        .therapist-card { background: white; border-radius: var(--border-radius); box-shadow: var(--box-shadow); overflow: hidden; transition: var(--transition); border: 1px solid #eee; }
        .therapist-card:hover { transform: translateY(-5px); border-color: var(--primary-color); }
        
        .therapist-header { padding: 1.5rem; text-align: center; background: linear-gradient(to bottom, #f8f9fa, white); border-bottom: 1px solid #f0f0f0; position: relative; }
        .verified-badge { position: absolute; top: 1rem; right: 1rem; background: var(--success-color); color: white; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 600; display: flex; align-items: center; gap: 4px; }
        
        .therapist-avatar { width: 90px; height: 90px; border-radius: 50%; background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white; display: flex; align-items: center; justify-content: center; font-size: 2.2rem; font-weight: 700; margin: 0 auto 1rem; box-shadow: 0 5px 15px rgba(93, 156, 236, 0.3); }
        
        .therapist-name { font-size: 1.25rem; font-weight: 700; color: var(--dark-color); margin-bottom: 0.25rem; }
        .therapist-specialty { color: var(--primary-color); font-weight: 500; font-size: 0.95rem; }
        
        .therapist-body { padding: 1.5rem; }
        
        .therapist-stats { display: flex; justify-content: space-between; margin-bottom: 1.5rem; padding: 1rem; background: #f8f9fa; border-radius: 12px; }
        .stat-item { text-align: center; flex: 1; }
        .stat-value { font-weight: 700; color: var(--secondary-color); font-size: 1.1rem; }
        .stat-label { font-size: 0.8rem; color: var(--gray-color); }
        .stat-divider { width: 1px; background: #e0e0e0; margin: 0 10px; }

        .therapist-bio { color: var(--gray-color); font-size: 0.9rem; line-height: 1.6; margin-bottom: 1.5rem; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; height: 4.2em; }
        
        .card-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 0.8rem; }

        /* Footer */
        .footer { background: white; margin-top: 4rem; padding: 3rem 0; border-top: 1px solid #e2e8f0; text-align: center; color: var(--gray-color); }
        .footer-content { max-width: 1400px; margin: 0 auto; display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; padding: 0 1rem; text-align: left; margin-bottom: 2rem; }
        .footer h3 { color: var(--secondary-color); margin-bottom: 1rem; }
        .footer-links { list-style: none; }
        .footer-links li { margin-bottom: 0.5rem; }
        .footer-links a { color: var(--gray-color); text-decoration: none; transition: var(--transition); }
        .footer-links a:hover { color: var(--primary-color); padding-left: 5px; }

        @media (max-width: 900px) { .main-grid { grid-template-columns: 1fr; } .filters-panel { margin-bottom: 2rem; } }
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
                <?php if(isset($_SESSION['user_id'])): ?>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="therapists.php" class="active"><i class="fas fa-user-md"></i> Find Therapists</a></li>
                    <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                    <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Session Notes</a></li>
                    <li><a href="profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                    <li><a href="logout.php" class="btn btn-secondary">Logout</a></li>
                <?php else: ?>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="therapists.php" class="active">Therapists</a></li>
                    <li><a href="login.php" class="btn btn-secondary">Login</a></li>
                    <li><a href="signup.php" class="btn btn-primary">Sign Up</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <div class="therapists-container">
        
        <div class="page-header">
            <h1>Find Your Perfect Therapist</h1>
            <p style="color: var(--gray-color);">Browse our network of licensed, verified mental health professionals.</p>
            
            <form method="GET" action="therapists.php" class="search-container">
                <input type="text" name="search" placeholder="Search by name, specialization, or bio..." 
                       value="<?php echo htmlspecialchars($search); ?>" 
                       style="flex-grow: 1; padding: 1rem; border: 2px solid #e1e5eb; border-radius: 8px; font-size: 1rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0 2rem;">
                    <i class="fas fa-search"></i> Search
                </button>
            </form>
        </div>

        <div class="main-grid">
            <div class="filters-panel">
                <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem; font-size: 1.2rem;">
                    <i class="fas fa-filter"></i> Filter Results
                </h2>
                
                <form method="GET" action="therapists.php" id="filterForm">
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                    
                    <div class="filter-group">
                        <h3>Specialization</h3>
                        <div class="filter-options">
                            <label class="filter-checkbox">
                                <input type="radio" name="specialization" value="" 
                                       <?php echo empty($specialization) ? 'checked' : ''; ?> 
                                       onchange="this.form.submit()">
                                <span>All Specializations</span>
                            </label>
                            <?php foreach ($specializations as $spec): ?>
                                <label class="filter-checkbox">
                                    <input type="radio" name="specialization" value="<?php echo htmlspecialchars($spec); ?>"
                                           <?php echo $specialization == $spec ? 'checked' : ''; ?>
                                           onchange="this.form.submit()">
                                    <span><?php echo htmlspecialchars($spec); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="filter-group">
                        <h3>Experience</h3>
                        <div class="filter-options">
                            <label class="filter-checkbox">
                                <input type="radio" name="experience" value="any"
                                       <?php echo empty($experience) ? 'checked' : ''; ?>
                                       onchange="this.form.submit()">
                                <span>Any Experience</span>
                            </label>
                            <label class="filter-checkbox">
                                <input type="radio" name="experience" value="5+"
                                       <?php echo $experience == '5+' ? 'checked' : ''; ?>
                                       onchange="this.form.submit()">
                                <span>5+ Years</span>
                            </label>
                            <label class="filter-checkbox">
                                <input type="radio" name="experience" value="10+"
                                       <?php echo $experience == '10+' ? 'checked' : ''; ?>
                                       onchange="this.form.submit()">
                                <span>10+ Years</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="filter-group">
                        <h3>Session Fee</h3>
                        <div class="filter-options">
                            <label class="filter-checkbox">
                                <input type="radio" name="max_fee" value="0"
                                       <?php echo $max_fee == 0 ? 'checked' : ''; ?>
                                       onchange="this.form.submit()">
                                <span>Any Price</span>
                            </label>
                            <label class="filter-checkbox">
                                <input type="radio" name="max_fee" value="50"
                                       <?php echo $max_fee == 50 ? 'checked' : ''; ?>
                                       onchange="this.form.submit()">
                                <span>Under $50</span>
                            </label>
                            <label class="filter-checkbox">
                                <input type="radio" name="max_fee" value="100"
                                       <?php echo $max_fee == 100 ? 'checked' : ''; ?>
                                       onchange="this.form.submit()">
                                <span>Under $100</span>
                            </label>
                        </div>
                    </div>

                    <a href="therapists.php" class="btn btn-secondary" style="width: 100%; justify-content: center; margin-top: 1rem;">
                        Reset Filters
                    </a>
                </form>
            </div>

            <div>
                <div style="margin-bottom: 1rem; color: var(--gray-color);">
                    Found <strong><?php echo count($therapists); ?></strong> therapists
                </div>

                <?php if (count($therapists) > 0): ?>
                    <div class="therapists-grid">
                        <?php foreach ($therapists as $therapist): ?>
                            <div class="therapist-card">
                                <div class="therapist-header">
                                    <div class="verified-badge"><i class="fas fa-check-circle"></i> Verified</div>
                                    <div class="therapist-avatar">
                                        <?php echo strtoupper(substr($therapist['full_name'], 0, 1)); ?>
                                    </div>
                                    <div class="therapist-name"><?php echo htmlspecialchars($therapist['full_name']); ?></div>
                                    <div class="therapist-specialty"><?php echo htmlspecialchars($therapist['specialization']); ?></div>
                                </div>
                                
                                <div class="therapist-body">
                                    <div class="therapist-stats">
                                        <div class="stat-item">
                                            <div class="stat-value"><?php echo $therapist['years_experience']; ?>+</div>
                                            <div class="stat-label">Years Exp</div>
                                        </div>
                                        <div class="stat-divider"></div>
                                        <div class="stat-item">
                                            <div class="stat-value">$<?php echo number_format($therapist['consultation_fee'], 0); ?></div>
                                            <div class="stat-label">Per Session</div>
                                        </div>
                                    </div>
                                    
                                    <div class="therapist-bio">
                                        <?php echo htmlspecialchars($therapist['bio']); ?>
                                    </div>
                                    
                                    <div class="card-actions">
                                        <a href="therapist_profile.php?id=<?php echo $therapist['id']; ?>" class="btn btn-secondary" style="justify-content: center;">
                                            Profile
                                        </a>
                                        <?php if(isset($_SESSION['user_id']) && $_SESSION['role'] == 'patient'): ?>
                                            <a href="book_appointment.php?therapist_id=<?php echo $therapist['id']; ?>" class="btn btn-accent" style="justify-content: center;">
                                                Book
                                            </a>
                                        <?php else: ?>
                                            <a href="login.php" class="btn btn-primary" style="justify-content: center;">
                                                Login to Book
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div style="text-align: center; padding: 4rem; background: white; border-radius: 16px; border: 1px dashed #ccc;">
                        <i class="fas fa-search" style="font-size: 3rem; color: #ddd; margin-bottom: 1rem;"></i>
                        <h3>No therapists found</h3>
                        <p style="color: var(--gray-color);">Try adjusting your filters or search terms.</p>
                        <a href="therapists.php" class="btn btn-secondary" style="margin-top: 1rem;">Clear Filters</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <footer class="footer">
        <div class="footer-content">
            <div class="footer-section">
                <h3>MindCare Connect</h3>
                <p>Connecting you with professional mental health support, anytime, anywhere.</p>
            </div>
            <div class="footer-section">
                <h3>Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="index.php">Home</a></li>
                    <li><a href="therapists.php">Find Therapists</a></li>
                    <li><a href="login.php">Login</a></li>
                </ul>
            </div>
            <div class="footer-section">
                <h3>Support</h3>
                <ul class="footer-links">
                    <li><a href="emergency.php">Emergency Resources</a></li>
                    <li><a href="#">Contact Us</a></li>
                    <li><a href="#">Privacy Policy</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; 2024 MindCare Connect • <strong>NOT FOR EMERGENCIES</strong></p>
        </div>
    </footer>

</body>
</html>