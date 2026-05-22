<?php
session_start();

// 1. Check if user is logged in as therapist
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'therapist') {
    header("Location: login.php");
    exit();
}

// 2. Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- AUTO-FIX: Create 'invoices' table if missing ---
$conn->query("
    CREATE TABLE IF NOT EXISTS invoices (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT(11) DEFAULT 0,
        therapist_id INT(11) NOT NULL,
        patient_id INT(11) NOT NULL,
        invoice_number VARCHAR(50) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        due_date DATE NOT NULL,
        payment_date DATE DEFAULT NULL,
        status ENUM('pending','paid','overdue','cancelled') DEFAULT 'pending',
        description TEXT,
        payment_method VARCHAR(50),
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY invoice_number (invoice_number),
        KEY therapist_id (therapist_id),
        KEY patient_id (patient_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");
// --- END AUTO-FIX ---

$therapist_id = $_SESSION['user_id'];

// 3. Get Billing Statistics
$stats_query = $conn->prepare("
    SELECT 
        COUNT(*) as total_invoices,
        SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as total_paid,
        SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) as total_pending,
        SUM(CASE WHEN status = 'overdue' THEN amount ELSE 0 END) as total_overdue,
        SUM(amount) as total_revenue
    FROM invoices 
    WHERE therapist_id = ?
");
$stats_query->bind_param("i", $therapist_id);
$stats_query->execute();
$billing_stats = $stats_query->get_result()->fetch_assoc();
$stats_query->close();

// 4. Get Invoices List
$invoices = [];
$invoices_query = $conn->prepare("
    SELECT i.*, u.full_name as patient_name, u.email as patient_email
    FROM invoices i
    JOIN users u ON i.patient_id = u.id
    WHERE i.therapist_id = ?
    ORDER BY i.due_date DESC
");
$invoices_query->bind_param("i", $therapist_id);
$invoices_query->execute();
$invoices_result = $invoices_query->get_result();
while ($row = $invoices_result->fetch_assoc()) {
    $invoices[] = $row;
}
$invoices_query->close();

// 5. Get Recent Payments
$payments = [];
$pay_query = $conn->prepare("
    SELECT i.*, u.full_name as patient_name
    FROM invoices i
    JOIN users u ON i.patient_id = u.id
    WHERE i.therapist_id = ? AND i.status = 'paid'
    ORDER BY i.updated_at DESC LIMIT 5
");
$pay_query->bind_param("i", $therapist_id);
$pay_query->execute();
$pay_result = $pay_query->get_result();
while ($row = $pay_result->fetch_assoc()) {
    $payments[] = $row;
}
$pay_query->close();

// 6. Get Patients for Dropdown
$patients = [];
$pat_query = $conn->prepare("
    SELECT DISTINCT u.id, u.full_name, u.email 
    FROM appointments a 
    JOIN users u ON a.patient_id = u.id 
    WHERE a.therapist_id = ?
");
$pat_query->bind_param("i", $therapist_id);
$pat_query->execute();
$pat_result = $pat_query->get_result();
while ($row = $pat_result->fetch_assoc()) {
    $patients[] = $row;
}
$pat_query->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing - MindCare Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Unified Design System */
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
        .btn-success { background: var(--success-color); color: white; }

        /* Page Layout */
        .container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
        .page-header { background: white; padding: 2rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center; }
        .page-header h1 { color: var(--secondary-color); margin: 0; font-size: 1.8rem; }
        
        /* Stats Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: var(--border-radius); box-shadow: var(--box-shadow); text-align: center; border-bottom: 4px solid transparent; }
        .stat-card:nth-child(1) { border-color: var(--secondary-color); }
        .stat-card:nth-child(2) { border-color: var(--success-color); }
        .stat-card:nth-child(3) { border-color: var(--warning-color); }
        .stat-card:nth-child(4) { border-color: var(--danger-color); }
        .stat-value { font-size: 1.8rem; font-weight: 700; color: var(--dark-color); }
        .stat-label { color: var(--gray-color); font-size: 0.9rem; margin-top: 0.5rem; }

        /* Grid Layout */
        .main-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 2rem; }
        
        .card { background: white; border-radius: var(--border-radius); box-shadow: var(--box-shadow); padding: 1.5rem; margin-bottom: 1.5rem; }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; border-bottom: 1px solid #f0f0f0; padding-bottom: 1rem; }
        .card-header h2 { font-size: 1.25rem; color: var(--secondary-color); margin: 0; }

        /* Tables */
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 1rem; color: var(--gray-color); font-weight: 500; font-size: 0.9rem; border-bottom: 2px solid #f0f0f0; }
        td { padding: 1rem; border-bottom: 1px solid #f0f0f0; color: var(--dark-color); }
        tr:last-child td { border-bottom: none; }
        
        .status-badge { padding: 0.3rem 0.8rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600; display: inline-block; }
        .status-paid { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-overdue { background: #f8d7da; color: #721c24; }

        /* Payment List */
        .payment-item { display: flex; justify-content: space-between; align-items: center; padding: 1rem 0; border-bottom: 1px solid #f0f0f0; }
        .payment-item:last-child { border-bottom: none; }
        .payment-info h4 { margin: 0 0 0.2rem 0; color: var(--dark-color); font-size: 1rem; }
        .payment-date { font-size: 0.85rem; color: var(--gray-color); }
        .payment-amount { font-weight: 700; color: var(--success-color); }

        /* Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center; }
        .modal-content { background: white; padding: 2rem; border-radius: var(--border-radius); width: 90%; max-width: 600px; box-shadow: 0 20px 50px rgba(0,0,0,0.2); }
        
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; font-size: 0.9rem; }
        .form-control { width: 100%; padding: 0.8rem; border: 2px solid #e2e8f0; border-radius: 8px; font-family: inherit; font-size: 0.95rem; }

        @media (max-width: 900px) { .main-grid { grid-template-columns: 1fr; } }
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
                <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
                <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
                <li><a href="billing.php" class="active"><i class="fas fa-receipt"></i> Billing</a></li>
                <li><a href="profile.php"><i class="fas fa-user-circle"></i> Profile</a></li>
                <li><a href="logout.php" class="btn btn-secondary">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>Financial Management</h1>
                <p style="color: var(--gray-color);">Track revenue, invoices, and payments.</p>
            </div>
            <div style="display: flex; gap: 10px;">
                <button class="btn btn-primary" onclick="openModal()"><i class="fas fa-plus"></i> New Invoice</button>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value">$<?php echo number_format($billing_stats['total_revenue'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">$<?php echo number_format($billing_stats['total_paid'] ?? 0, 2); ?></div>
                <div class="stat-label">Collected</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">$<?php echo number_format($billing_stats['total_pending'] ?? 0, 2); ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">$<?php echo number_format($billing_stats['total_overdue'] ?? 0, 2); ?></div>
                <div class="stat-label">Overdue</div>
            </div>
        </div>

        <div class="main-grid">
            <div>
                <div class="card">
                    <div class="card-header">
                        <h2>Recent Invoices</h2>
                        <select class="form-control" style="width: auto; padding: 0.4rem;" onchange="filterInvoices(this.value)">
                            <option value="all">All Status</option>
                            <option value="paid">Paid</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                    
                    <div class="table-responsive">
                        <?php if (empty($invoices)): ?>
                            <div style="text-align: center; padding: 2rem; color: var(--gray-color);">No invoices found.</div>
                        <?php else: ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Invoice #</th>
                                        <th>Patient</th>
                                        <th>Date</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($invoices as $inv): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($inv['invoice_number']); ?></strong></td>
                                            <td>
                                                <?php echo htmlspecialchars($inv['patient_name']); ?><br>
                                                <small style="color: #999;"><?php echo htmlspecialchars($inv['patient_email']); ?></small>
                                            </td>
                                            <td><?php echo date('M d, Y', strtotime($inv['due_date'])); ?></td>
                                            <td><strong>$<?php echo number_format($inv['amount'], 2); ?></strong></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $inv['status']; ?>">
                                                    <?php echo ucfirst($inv['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-secondary" style="padding: 0.4rem 0.8rem;"><i class="fas fa-eye"></i></button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div>
                <div class="card">
                    <div class="card-header">
                        <h2>Recent Payments</h2>
                    </div>
                    <?php if (empty($payments)): ?>
                        <p style="text-align: center; color: #999; padding: 1rem;">No recent payments.</p>
                    <?php else: ?>
                        <?php foreach ($payments as $pay): ?>
                            <div class="payment-item">
                                <div class="payment-info">
                                    <h4><?php echo htmlspecialchars($pay['patient_name']); ?></h4>
                                    <div class="payment-date"><?php echo date('M d', strtotime($pay['updated_at'])); ?></div>
                                </div>
                                <div class="payment-amount">+$<?php echo number_format($pay['amount'], 2); ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2>Quick Actions</h2>
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <button class="btn btn-secondary" style="justify-content: flex-start;"><i class="fas fa-file-export"></i> Export Report</button>
                        <button class="btn btn-secondary" style="justify-content: flex-start;"><i class="fas fa-envelope"></i> Send Reminders</button>
                        <button class="btn btn-secondary" style="justify-content: flex-start;"><i class="fas fa-cog"></i> Settings</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="newInvoiceModal" class="modal">
        <div class="modal-content">
            <h2 style="color: var(--secondary-color); margin-bottom: 1.5rem;">Create New Invoice</h2>
            <form>
                <div class="form-group">
                    <label>Patient</label>
                    <select class="form-control">
                        <option>Select Patient...</option>
                        <?php foreach ($patients as $p): ?>
                            <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Amount ($)</label>
                        <input type="number" class="form-control" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label>Due Date</label>
                        <input type="date" class="form-control">
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea class="form-control" rows="2"></textarea>
                </div>
                <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
                    <button type="button" class="btn btn-secondary" style="flex:1" onclick="closeModal()">Cancel</button>
                    <button type="button" class="btn btn-primary" style="flex:1">Create Invoice</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal() {
            document.getElementById('newInvoiceModal').style.display = 'flex';
        }
        function closeModal() {
            document.getElementById('newInvoiceModal').style.display = 'none';
        }
        window.onclick = function(e) {
            if (e.target.classList.contains('modal')) {
                closeModal();
            }
        }
    </script>

    <footer style="background: white; margin-top: 4rem; padding: 3rem 0; text-align: center; color: var(--gray-color); border-top: 1px solid #e2e8f0;">
        <p>&copy; 2024 MindCare Connect • Billing & Finance</p>
    </footer>

</body>
</html>