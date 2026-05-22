<?php
session_start();

// Check if user is logged in as therapist
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'therapist') {
    header("Location: login.php");
    exit();
}

$therapist_id = $_SESSION['user_id'];

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mindcare_connect";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = "";
$error = "";

// Get therapist availability
$availability = [];
$availability_query = $conn->prepare("
    SELECT * FROM therapist_availability 
    WHERE therapist_id = ? 
    ORDER BY day_of_week, start_time
");
$availability_query->bind_param("i", $therapist_id);
$availability_query->execute();
$availability_result = $availability_query->get_result();
while ($row = $availability_result->fetch_assoc()) {
    $availability[] = $row;
}
$availability_query->close();

// Get existing availability slots grouped by day
$availability_by_day = [];
foreach ($availability as $slot) {
    $day = $slot['day_of_week'];
    if (!isset($availability_by_day[$day])) {
        $availability_by_day[$day] = [];
    }
    $availability_by_day[$day][] = $slot;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action == 'add_slot') {
        $day_of_week = intval($_POST['day_of_week'] ?? 0);
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        $session_duration = intval($_POST['session_duration'] ?? 50);
        $max_sessions = intval($_POST['max_sessions'] ?? 8);
        
        // Validate time
        if (strtotime($start_time) >= strtotime($end_time)) {
            $error = "End time must be after start time";
        } else {
            $check_query = $conn->prepare("
                SELECT id FROM therapist_availability 
                WHERE therapist_id = ? AND day_of_week = ? 
                AND (
                    (start_time <= ? AND end_time >= ?) OR
                    (start_time <= ? AND end_time >= ?) OR
                    (start_time >= ? AND end_time <= ?)
                )
            ");
            $check_query->bind_param("iissssss", 
                $therapist_id, $day_of_week,
                $start_time, $start_time,
                $end_time, $end_time,
                $start_time, $end_time
            );
            $check_query->execute();
            $check_result = $check_query->get_result();
            
            if ($check_result->num_rows > 0) {
                $error = "Time slot overlaps with existing availability";
            } else {
                $insert_query = $conn->prepare("
                    INSERT INTO therapist_availability 
                    (therapist_id, day_of_week, start_time, end_time, session_duration, max_sessions, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?, 1)
                ");
                $insert_query->bind_param("iissii", 
                    $therapist_id, $day_of_week, $start_time, $end_time, 
                    $session_duration, $max_sessions
                );
                
                if ($insert_query->execute()) {
                    $message = "Time slot added successfully!";
                    // Refresh availability data
                    $availability = [];
                    $availability_query = $conn->prepare("
                        SELECT * FROM therapist_availability 
                        WHERE therapist_id = ? 
                        ORDER BY day_of_week, start_time
                    ");
                    $availability_query->bind_param("i", $therapist_id);
                    $availability_query->execute();
                    $availability_result = $availability_query->get_result();
                    while ($row = $availability_result->fetch_assoc()) {
                        $availability[] = $row;
                    }
                    $availability_query->close();
                    
                    // Reset availability_by_day
                    $availability_by_day = [];
                    foreach ($availability as $slot) {
                        $day = $slot['day_of_week'];
                        if (!isset($availability_by_day[$day])) {
                            $availability_by_day[$day] = [];
                        }
                        $availability_by_day[$day][] = $slot;
                    }
                } else {
                    $error = "Error adding time slot: " . $conn->error;
                }
                $insert_query->close();
            }
            $check_query->close();
        }
    }
    elseif ($action == 'update_slot') {
        $slot_id = intval($_POST['slot_id'] ?? 0);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $update_query = $conn->prepare("
            UPDATE therapist_availability 
            SET is_active = ? 
            WHERE id = ? AND therapist_id = ?
        ");
        $update_query->bind_param("iii", $is_active, $slot_id, $therapist_id);
        
        if ($update_query->execute()) {
            $message = "Time slot updated successfully!";
            // Refresh availability data
            $availability = [];
            $availability_query = $conn->prepare("
                SELECT * FROM therapist_availability 
                WHERE therapist_id = ? 
                ORDER BY day_of_week, start_time
            ");
            $availability_query->bind_param("i", $therapist_id);
            $availability_query->execute();
            $availability_result = $availability_query->get_result();
            while ($row = $availability_result->fetch_assoc()) {
                $availability[] = $row;
            }
            $availability_query->close();
            
            // Reset availability_by_day
            $availability_by_day = [];
            foreach ($availability as $slot) {
                $day = $slot['day_of_week'];
                if (!isset($availability_by_day[$day])) {
                    $availability_by_day[$day] = [];
                }
                $availability_by_day[$day][] = $slot;
            }
        } else {
            $error = "Error updating time slot: " . $conn->error;
        }
        $update_query->close();
    }
    elseif ($action == 'delete_slot') {
        $slot_id = intval($_POST['slot_id'] ?? 0);
        
        $delete_query = $conn->prepare("
            DELETE FROM therapist_availability 
            WHERE id = ? AND therapist_id = ?
        ");
        $delete_query->bind_param("ii", $slot_id, $therapist_id);
        
        if ($delete_query->execute()) {
            $message = "Time slot deleted successfully!";
            // Refresh availability data
            $availability = [];
            $availability_query = $conn->prepare("
                SELECT * FROM therapist_availability 
                WHERE therapist_id = ? 
                ORDER BY day_of_week, start_time
            ");
            $availability_query->bind_param("i", $therapist_id);
            $availability_query->execute();
            $availability_result = $availability_query->get_result();
            while ($row = $availability_result->fetch_assoc()) {
                $availability[] = $row;
            }
            $availability_query->close();
            
            // Reset availability_by_day
            $availability_by_day = [];
            foreach ($availability as $slot) {
                $day = $slot['day_of_week'];
                if (!isset($availability_by_day[$day])) {
                    $availability_by_day[$day] = [];
                }
                $availability_by_day[$day][] = $slot;
            }
        } else {
            $error = "Error deleting time slot: " . $conn->error;
        }
        $delete_query->close();
    }
}

// Get therapist consultation fee for default session duration
$fee_query = $conn->prepare("
    SELECT consultation_fee FROM therapists WHERE user_id = ?
");
$fee_query->bind_param("i", $therapist_id);
$fee_query->execute();
$fee_result = $fee_query->get_result();
$therapist_fee = $fee_result->fetch_assoc()['consultation_fee'] ?? 100;
$fee_query->close();

$conn->close();

// Days of week mapping
$days_of_week = [
    1 => 'Monday',
    2 => 'Tuesday', 
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    7 => 'Sunday'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Availability - MindCare Connect</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #4a6fa5;
            --secondary-color: #166088;
            --accent-color: #17a2b8;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --light-color: #f8f9fa;
            --gray-color: #6c757d;
            --dark-color: #343a40;
            --border-radius: 12px;
            --box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e4edf5 100%);
            color: #333;
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Emergency Banner */
        .emergency-banner {
            background: linear-gradient(135deg, #ff6b6b, #ff8e8e);
            color: white;
            text-align: center;
            padding: 12px 20px;
            font-size: 0.95rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 2px 10px rgba(255, 107, 107, 0.3);
        }

        .emergency-banner a {
            color: white;
            text-decoration: underline;
            font-weight: 600;
        }

        /* Navigation */
        .navbar {
            background: white;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 1rem 0;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .nav-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .nav-logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--secondary-color);
            transition: var(--transition);
        }

        .nav-logo:hover {
            color: var(--primary-color);
            transform: translateY(-2px);
        }

        .nav-links {
            display: flex;
            list-style: none;
            gap: 1.5rem;
            align-items: center;
        }

        .nav-links a {
            color: var(--dark-color);
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: var(--border-radius);
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 500;
        }

        .nav-links a:hover {
            background: var(--light-color);
            color: var(--primary-color);
            transform: translateY(-2px);
        }

        .nav-links a.active {
            background: var(--primary-color);
            color: white;
            box-shadow: 0 4px 12px rgba(74, 111, 165, 0.3);
        }

        /* Main Container */
        .availability-container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        /* Header */
        .availability-header {
            background: white;
            border-radius: var(--border-radius);
            padding: 2rem;
            box-shadow: var(--box-shadow);
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-left: 5px solid #45aaf2;
        }

        .header-content h1 {
            color: var(--secondary-color);
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        /* Alerts */
        .alert {
            padding: 1.2rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            animation: slideIn 0.5s ease;
            border-left: 4px solid transparent;
        }

        @keyframes slideIn {
            from { transform: translateX(-20px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        .alert-success {
            background: linear-gradient(135deg, #d4f7e0, #e8f8ee);
            color: #155724;
            border-left-color: #28a745;
        }

        .alert-danger {
            background: linear-gradient(135deg, #ffe0e0, #f8e8e8);
            color: #721c24;
            border-left-color: #dc3545;
        }

        /* Main Grid */
        .availability-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        @media (max-width: 1100px) {
            .availability-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Cards */
        .availability-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.8rem;
            box-shadow: var(--box-shadow);
            transition: var(--transition);
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .availability-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #f1f5f9;
        }

        .card-header h2 {
            color: var(--secondary-color);
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        /* Forms */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--dark-color);
        }

        .form-control {
            width: 100%;
            padding: 0.9rem 1.2rem;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 1rem;
            transition: var(--transition);
            background: white;
            font-family: 'Poppins', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(74, 111, 165, 0.15);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        /* Buttons */
        .btn {
            padding: 0.9rem 1.8rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            text-decoration: none;
            font-size: 1rem;
            font-family: 'Poppins', sans-serif;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            box-shadow: 0 4px 15px rgba(74, 111, 165, 0.3);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #3a5a8c, #0d4a6c);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(74, 111, 165, 0.4);
        }

        .btn-secondary {
            background: #edf2f7;
            color: var(--dark-color);
            border: 2px solid #cbd5e0;
        }

        .btn-secondary:hover {
            background: #e2e8f0;
            transform: translateY(-2px);
        }

        .btn-success {
            background: linear-gradient(135deg, #26de81, #20bf6b);
            color: white;
            box-shadow: 0 4px 15px rgba(38, 222, 129, 0.3);
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #20bf6b, #1e9d5f);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(38, 222, 129, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, #fc5c65, #eb3b5a);
            color: white;
            box-shadow: 0 4px 15px rgba(252, 92, 101, 0.3);
        }

        .btn-danger:hover {
            background: linear-gradient(135deg, #eb3b5a, #d63031);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(252, 92, 101, 0.4);
        }

        .btn-small {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        /* Time Slots */
        .time-slots-container {
            max-height: 500px;
            overflow-y: auto;
            padding-right: 0.5rem;
        }

        .time-slots-container::-webkit-scrollbar {
            width: 6px;
        }

        .time-slots-container::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 10px;
        }

        .time-slots-container::-webkit-scrollbar-thumb {
            background: #cbd5e0;
            border-radius: 10px;
        }

        .day-section {
            margin-bottom: 2rem;
            padding: 1.5rem;
            background: #f8fafc;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }

        .day-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #e2e8f0;
        }

        .day-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--secondary-color);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .time-slots-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .time-slot-card {
            padding: 1rem;
            background: white;
            border-radius: 8px;
            border: 2px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: var(--transition);
        }

        .time-slot-card:hover {
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .time-slot-card.inactive {
            opacity: 0.6;
            background: #f8f9fa;
        }

        .time-slot-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .time-range {
            font-weight: 600;
            color: var(--dark-color);
            font-size: 1.1rem;
        }

        .slot-details {
            color: var(--gray-color);
            font-size: 0.9rem;
        }

        .slot-actions {
            display: flex;
            gap: 0.5rem;
        }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .toggle-slider {
            background-color: var(--success-color);
        }

        input:checked + .toggle-slider:before {
            transform: translateX(26px);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            background: #f8fafc;
            border-radius: 10px;
            border: 2px dashed #cbd5e0;
        }

        .empty-state i {
            font-size: 3.5rem;
            color: #cbd5e0;
            margin-bottom: 1.5rem;
        }

        .empty-state h3 {
            color: var(--secondary-color);
            margin-bottom: 0.75rem;
        }

        .empty-state p {
            color: var(--gray-color);
            margin-bottom: 1.5rem;
            max-width: 400px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Weekly Preview */
        .weekly-preview {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 0.5rem;
            margin-top: 1.5rem;
        }

        .day-preview {
            text-align: center;
            padding: 1rem 0.5rem;
            border-radius: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .day-preview.active {
            background: linear-gradient(135deg, #4a6fa5, #166088);
            color: white;
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(74, 111, 165, 0.3);
        }

        .day-name {
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .slot-count {
            font-size: 0.85rem;
            opacity: 0.8;
        }

        /* Stats */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .stat-item {
            text-align: center;
            padding: 1rem;
            background: #f8fafc;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary-color);
            line-height: 1;
        }

        .stat-label {
            font-size: 0.9rem;
            color: var(--gray-color);
            margin-top: 0.5rem;
        }

        /* Footer */
        .footer {
            background: white;
            margin-top: 3rem;
            padding: 2rem 0;
            border-top: 1px solid #e2e8f0;
        }

        .footer-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 1rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }

        .footer-section h3 {
            color: var(--secondary-color);
            margin-bottom: 1rem;
            font-size: 1.2rem;
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 0.5rem;
        }

        .footer-links a {
            color: var(--gray-color);
            text-decoration: none;
            transition: var(--transition);
        }

        .footer-links a:hover {
            color: var(--primary-color);
            padding-left: 5px;
        }

        .footer-bottom {
            max-width: 1400px;
            margin: 2rem auto 0;
            padding: 1rem;
            text-align: center;
            color: var(--gray-color);
            border-top: 1px solid #e2e8f0;
            font-size: 0.9rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .nav-container {
                flex-direction: column;
                gap: 1rem;
            }
            
            .nav-links {
                width: 100%;
                justify-content: center;
                flex-wrap: wrap;
            }
            
            .availability-header {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }
            
            .weekly-preview {
                grid-template-columns: repeat(4, 1fr);
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .time-slot-card {
                flex-direction: column;
                align-items: stretch;
                gap: 1rem;
            }
            
            .slot-actions {
                justify-content: flex-end;
            }
        }

        @media (max-width: 480px) {
            .weekly-preview {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <!-- Emergency Banner -->
    <div class="emergency-banner">
        <i class="fas fa-exclamation-triangle"></i>
        <span>In crisis? Please visit <a href="emergency.php">Emergency Resources</a> immediately. This platform is not for emergencies.</span>
    </div>

    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <!-- Logo -->
            <a href="index.php" class="nav-logo">
                <i class="fas fa-brain"></i>
                <span>MindCare Connect</span>
            </a>

            <!-- Navigation Links -->
            <ul class="nav-links">
                <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="my_appointments.php"><i class="fas fa-calendar-check"></i> Schedule</a></li>
                <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                <li><a href="session_notes.php"><i class="fas fa-file-medical-alt"></i> Notes</a></li>
                <li><a href="billing.php"><i class="fas fa-receipt"></i> Billing</a></li>
                <li><a href="manage_availability.php" class="active"><i class="fas fa-calendar-alt"></i> Availability</a></li>
                <li><a href="therapist_profile.php"><i class="fas fa-user-md"></i> Profile</a></li>
                <li><a href="logout.php" class="btn btn-secondary">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a></li>
            </ul>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="availability-container">
        <!-- Header -->
        <div class="availability-header">
            <div class="header-content">
                <h1>
                    <i class="fas fa-calendar-alt"></i> Manage Availability
                </h1>
                <p style="color: var(--gray-color);">Set your weekly schedule for patient appointments</p>
            </div>
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle fa-lg"></i> 
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>
        
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle fa-lg"></i> 
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <!-- Availability Content -->
        <div class="availability-grid">
            <!-- Left Column - Add Time Slot -->
            <div>
                <div class="availability-card">
                    <div class="card-header">
                        <h2><i class="fas fa-plus-circle"></i> Add Time Slot</h2>
                    </div>
                    
                    <form method="POST" action="" id="addSlotForm">
                        <input type="hidden" name="action" value="add_slot">
                        
                        <div class="form-group">
                            <label for="day_of_week"><i class="fas fa-calendar-day"></i> Day of Week *</label>
                            <select id="day_of_week" name="day_of_week" class="form-control" required>
                                <option value="">Select Day</option>
                                <?php foreach ($days_of_week as $day_num => $day_name): ?>
                                    <option value="<?php echo $day_num; ?>">
                                        <?php echo $day_name; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="start_time"><i class="fas fa-clock"></i> Start Time *</label>
                                <input type="time" id="start_time" name="start_time" 
                                       class="form-control" value="09:00" required>
                            </div>
                            <div class="form-group">
                                <label for="end_time"><i class="fas fa-clock"></i> End Time *</label>
                                <input type="time" id="end_time" name="end_time" 
                                       class="form-control" value="17:00" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="session_duration"><i class="fas fa-hourglass-half"></i> Session Duration (minutes) *</label>
                                <select id="session_duration" name="session_duration" class="form-control" required>
                                    <option value="30">30 minutes</option>
                                    <option value="45">45 minutes</option>
                                    <option value="50" selected>50 minutes (Standard)</option>
                                    <option value="60">60 minutes</option>
                                    <option value="90">90 minutes</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="max_sessions"><i class="fas fa-users"></i> Max Sessions per Day</label>
                                <input type="number" id="max_sessions" name="max_sessions" 
                                       class="form-control" min="1" max="20" value="8" required>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-top: 2rem;">
                            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 1.2rem;">
                                <i class="fas fa-plus"></i> Add Time Slot
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Quick Stats -->
                <div class="availability-card">
                    <div class="card-header">
                        <h2><i class="fas fa-chart-line"></i> Availability Stats</h2>
                    </div>
                    
                    <div class="stats-grid">
                        <div class="stat-item">
                            <div class="stat-number" id="totalSlots">
                                <?php echo count($availability); ?>
                            </div>
                            <div class="stat-label">Time Slots</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number" id="activeSlots">
                                <?php 
                                    $active_count = 0;
                                    foreach ($availability as $slot) {
                                        if ($slot['is_active']) $active_count++;
                                    }
                                    echo $active_count;
                                ?>
                            </div>
                            <div class="stat-label">Active Slots</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number">
                                <?php echo count($availability_by_day); ?>
                            </div>
                            <div class="stat-label">Days Available</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number">
                                $<?php echo number_format($therapist_fee, 2); ?>
                            </div>
                            <div class="stat-label">Hourly Rate</div>
                        </div>
                    </div>
                    
                    <div class="weekly-preview">
                        <?php for ($day = 1; $day <= 7; $day++): ?>
                            <div class="day-preview <?php echo isset($availability_by_day[$day]) ? 'active' : ''; ?>">
                                <div class="day-name">
                                    <?php echo substr($days_of_week[$day], 0, 3); ?>
                                </div>
                                <div class="slot-count">
                                    <?php 
                                        echo isset($availability_by_day[$day]) 
                                            ? count($availability_by_day[$day]) . ' slots' 
                                            : 'None';
                                    ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column - Current Schedule -->
            <div>
                <div class="availability-card">
                    <div class="card-header">
                        <h2><i class="fas fa-calendar-week"></i> Current Schedule</h2>
                        <button class="btn btn-secondary btn-small" id="refreshBtn">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                    </div>
                    
                    <?php if (empty($availability)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-plus"></i>
                            <h3>No Availability Set</h3>
                            <p>Add your first time slot to start accepting appointments. Patients can only book when you're available.</p>
                        </div>
                    <?php else: ?>
                        <div class="time-slots-container">
                            <?php foreach ($days_of_week as $day_num => $day_name): ?>
                                <?php if (isset($availability_by_day[$day_num])): ?>
                                    <div class="day-section">
                                        <div class="day-header">
                                            <div class="day-title">
                                                <i class="fas fa-calendar-day"></i>
                                                <?php echo $day_name; ?>
                                            </div>
                                            <span style="color: var(--gray-color); font-size: 0.9rem;">
                                                <?php echo count($availability_by_day[$day_num]); ?> slot(s)
                                            </span>
                                        </div>
                                        
                                        <div class="time-slots-list">
                                            <?php foreach ($availability_by_day[$day_num] as $slot): ?>
                                                <div class="time-slot-card <?php echo !$slot['is_active'] ? 'inactive' : ''; ?>">
                                                    <div class="time-slot-info">
                                                        <div>
                                                            <div class="time-range">
                                                                <?php echo date('g:i A', strtotime($slot['start_time'])); ?> - 
                                                                <?php echo date('g:i A', strtotime($slot['end_time'])); ?>
                                                            </div>
                                                            <div class="slot-details">
                                                                <?php echo $slot['session_duration']; ?> min sessions • 
                                                                Max <?php echo $slot['max_sessions']; ?> sessions/day
                                                            </div>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="slot-actions">
                                                        <form method="POST" action="" style="display: inline;">
                                                            <input type="hidden" name="action" value="update_slot">
                                                            <input type="hidden" name="slot_id" value="<?php echo $slot['id']; ?>">
                                                            <label class="toggle-switch" title="Toggle Availability">
                                                                <input type="checkbox" name="is_active" 
                                                                       <?php echo $slot['is_active'] ? 'checked' : ''; ?>
                                                                       onchange="this.form.submit()">
                                                                <span class="toggle-slider"></span>
                                                            </label>
                                                        </form>
                                                        
                                                        <form method="POST" action="" style="display: inline;"
                                                              onsubmit="return confirm('Delete this time slot?');">
                                                            <input type="hidden" name="action" value="delete_slot">
                                                            <input type="hidden" name="slot_id" value="<?php echo $slot['id']; ?>">
                                                            <button type="submit" class="btn btn-danger btn-small" title="Delete">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Tips & Guidelines -->
                <div class="availability-card">
                    <div class="card-header">
                        <h2><i class="fas fa-lightbulb"></i> Best Practices</h2>
                    </div>
                    
                    <div style="color: var(--gray-color);">
                        <div style="margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #eee;">
                            <strong style="color: var(--secondary-color); display: block; margin-bottom: 0.25rem;">
                                <i class="fas fa-check-circle"></i> Consistency
                            </strong>
                            <p>Maintain consistent hours for better patient retention.</p>
                        </div>
                        
                        <div style="margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #eee;">
                            <strong style="color: var(--secondary-color); display: block; margin-bottom: 0.25rem;">
                                <i class="fas fa-clock"></i> Buffer Time
                            </strong>
                            <p>Include 10-minute buffers between sessions for notes.</p>
                        </div>
                        
                        <div style="margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #eee;">
                            <strong style="color: var(--secondary-color); display: block; margin-bottom: 0.25rem;">
                                <i class="fas fa-calendar-times"></i> Time Off
                            </strong>
                            <p>Remember to block time for vacations and holidays.</p>
                        </div>
                        
                        <div>
                            <strong style="color: var(--secondary-color); display: block; margin-bottom: 0.25rem;">
                                <i class="fas fa-bell"></i> Notifications
                            </strong>
                            <p>Patients will see real-time availability updates.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-section">
                <h3>Schedule Management</h3>
                <p style="color: var(--gray-color);">Professional scheduling and availability tools.</p>
            </div>
            
            <div class="footer-section">
                <h3>Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="my_appointments.php"><i class="fas fa-calendar"></i> Appointments</a></li>
                    <li><a href="my_patients.php"><i class="fas fa-users"></i> Patients</a></li>
                    <li><a href="billing.php"><i class="fas fa-receipt"></i> Billing</a></li>
                </ul>
            </div>
            
            <div class="footer-section">
                <h3>Support</h3>
                <ul class="footer-links">
                    <li><a href="#"><i class="fas fa-question-circle"></i> Scheduling Help</a></li>
                    <li><a href="#"><i class="fas fa-headset"></i> Technical Support</a></li>
                    <li><a href="#"><i class="fas fa-calendar-alt"></i> Calendar Integration</a></li>
                    <li><a href="emergency.php"><i class="fas fa-exclamation-triangle"></i> Emergency Protocol</a></li>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p>&copy; 2024 MindCare Connect • Availability Management • <i class="fas fa-lock"></i> Secure & Updated</p>
            <p style="margin-top: 0.5rem; font-size: 0.8rem; color: var(--gray-color);">
                <i class="fas fa-info-circle"></i> Changes take effect immediately for new appointments
            </p>
        </div>
    </footer>

    <script>
        // Form validation
        document.getElementById('addSlotForm').addEventListener('submit', function(e) {
            const startTime = document.getElementById('start_time').value;
            const endTime = document.getElementById('end_time').value;
            
            if (startTime >= endTime) {
                e.preventDefault();
                alert('End time must be after start time');
                return false;
            }
            
            const sessionDuration = parseInt(document.getElementById('session_duration').value);
            const totalMinutes = calculateMinutesBetween(startTime, endTime);
            const maxSessions = Math.floor(totalMinutes / sessionDuration);
            
            if (maxSessions < 1) {
                e.preventDefault();
                alert('Time slot is too short for the selected session duration. Please increase the time slot or decrease session duration.');
                return false;
            }
            
            return true;
        });
        
        function calculateMinutesBetween(startTime, endTime) {
            const start = new Date(`2000-01-01T${startTime}`);
            const end = new Date(`2000-01-01T${endTime}`);
            if (end < start) {
                end.setDate(end.getDate() + 1); // Handle overnight
            }
            return (end - start) / (1000 * 60);
        }
        
        // Auto-calculate max sessions
        document.getElementById('session_duration').addEventListener('change', updateMaxSessions);
        document.getElementById('start_time').addEventListener('change', updateMaxSessions);
        document.getElementById('end_time').addEventListener('change', updateMaxSessions);
        
        function updateMaxSessions() {
            const startTime = document.getElementById('start_time').value;
            const endTime = document.getElementById('end_time').value;
            const sessionDuration = parseInt(document.getElementById('session_duration').value);
            
            if (startTime && endTime && sessionDuration) {
                const totalMinutes = calculateMinutesBetween(startTime, endTime);
                const maxSessions = Math.floor(totalMinutes / sessionDuration);
                document.getElementById('max_sessions').value = maxSessions;
                
                // Show warning if too few sessions
                if (maxSessions < 1) {
                    document.getElementById('max_sessions').style.borderColor = 'var(--danger-color)';
                    document.getElementById('max_sessions').style.boxShadow = '0 0 0 3px rgba(220, 53, 69, 0.15)';
                } else {
                    document.getElementById('max_sessions').style.borderColor = '';
                    document.getElementById('max_sessions').style.boxShadow = '';
                }
            }
        }
        
        // Initialize max sessions on load
        updateMaxSessions();
        
        // Refresh button
        document.getElementById('refreshBtn').addEventListener('click', function() {
            this.disabled = true;
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Refreshing...';
            
            setTimeout(() => {
                location.reload();
            }, 500);
        });
        
        // Animate stats
        function animateStats() {
            const statNumbers = document.querySelectorAll('.stat-number');
            statNumbers.forEach(stat => {
                const originalText = stat.textContent;
                const number = parseInt(originalText.replace(/[^0-9]/g, ''));
                const isCurrency = originalText.includes('$');
                
                let counter = 0;
                const increment = number / 20;
                
                if (number > 0) {
                    stat.textContent = isCurrency ? '$0' : '0';
                    
                    const timer = setInterval(() => {
                        counter += increment;
                        if (counter >= number) {
                            stat.textContent = originalText;
                            clearInterval(timer);
                        } else {
                            if (isCurrency) {
                                stat.textContent = '$' + Math.floor(counter);
                            } else {
                                stat.textContent = Math.floor(counter);
                            }
                        }
                    }, 30);
                }
            });
        }
        
        // Animate time slots on load
        document.addEventListener('DOMContentLoaded', function() {
            animateStats();
            
            const timeSlots = document.querySelectorAll('.time-slot-card');
            timeSlots.forEach((slot, index) => {
                slot.style.opacity = '0';
                slot.style.transform = 'translateX(-20px)';
                
                setTimeout(() => {
                    slot.style.transition = 'all 0.5s ease';
                    slot.style.opacity = '1';
                    slot.style.transform = 'translateX(0)';
                }, index * 100);
            });
        });
        
        // Day preview hover effect
        const dayPreviews = document.querySelectorAll('.day-preview');
        dayPreviews.forEach(preview => {
            preview.addEventListener('mouseenter', function() {
                const dayNum = Array.from(dayPreviews).indexOf(this) + 1;
                const daySlots = document.querySelectorAll('.day-section');
                daySlots.forEach(slot => {
                    if (slot.querySelector('.day-title').textContent.includes(this.querySelector('.day-name').textContent)) {
                        slot.style.transform = 'scale(1.02)';
                        slot.style.boxShadow = '0 8px 25px rgba(0, 0, 0, 0.1)';
                    }
                });
            });
            
            preview.addEventListener('mouseleave', function() {
                const daySlots = document.querySelectorAll('.day-section');
                daySlots.forEach(slot => {
                    slot.style.transform = '';
                    slot.style.boxShadow = '';
                });
            });
        });
        
        // Auto-fill time suggestions
        const timeSuggestions = {
            'morning': ['09:00', '12:00'],
            'afternoon': ['13:00', '17:00'],
            'evening': ['17:00', '20:00'],
            'full_day': ['09:00', '17:00']
        };
        
        // Add time suggestion buttons
        const formContainer = document.querySelector('.availability-card form');
        const suggestionHTML = `
            <div style="margin-bottom: 1rem;">
                <div style="font-size: 0.9rem; color: var(--gray-color); margin-bottom: 0.5rem;">
                    <i class="fas fa-bolt"></i> Quick Presets:
                </div>
                <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                    <button type="button" class="btn btn-secondary btn-small" data-start="09:00" data-end="12:00">
                        Morning
                    </button>
                    <button type="button" class="btn btn-secondary btn-small" data-start="13:00" data-end="17:00">
                        Afternoon
                    </button>
                    <button type="button" class="btn btn-secondary btn-small" data-start="17:00" data-end="20:00">
                        Evening
                    </button>
                    <button type="button" class="btn btn-secondary btn-small" data-start="09:00" data-end="17:00">
                        Full Day
                    </button>
                </div>
            </div>
        `;
        
        const startTimeInput = document.getElementById('start_time');
        startTimeInput.insertAdjacentHTML('afterend', suggestionHTML);
        
        // Add event listeners to suggestion buttons
        document.querySelectorAll('[data-start]').forEach(button => {
            button.addEventListener('click', function() {
                document.getElementById('start_time').value = this.getAttribute('data-start');
                document.getElementById('end_time').value = this.getAttribute('data-end');
                updateMaxSessions();
            });
        });
    </script>
</body>
</html>