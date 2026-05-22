<?php
session_start();

// Log admin activity if admin is logging out
if (isset($_SESSION['admin_id'])) {
    // Database connection for logging
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "mindcare_connect";
    
    $conn = new mysqli($servername, $username, $password, $dbname);
    if (!$conn->connect_error) {
        $admin_id = $_SESSION['admin_id'];
        $ip_address = $_SERVER['REMOTE_ADDR'];
        $user_agent = $_SERVER['HTTP_USER_AGENT'];
        
        $log_stmt = $conn->prepare("INSERT INTO admin_activity_log (admin_id, activity_type, description, ip_address, user_agent) VALUES (?, 'logout', 'Admin logged out of the system', ?, ?)");
        $log_stmt->bind_param("iss", $admin_id, $ip_address, $user_agent);
        $log_stmt->execute();
        $log_stmt->close();
        $conn->close();
    }
}

// Destroy all session variables
$_SESSION = array();

// Destroy the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Redirect to login page
header("Location: login.php?logout=success");
exit();
?>