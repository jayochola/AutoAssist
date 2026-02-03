<?php
include('connection.php');
session_start();

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];

// Check user role with prepared statement
$role_query = "SELECT r.role_name 
               FROM role r 
               JOIN role_assignment ra ON r.role_id = ra.role_assignment_role_id 
               WHERE ra.role_assignment_user_id = ?";
$stmt = mysqli_prepare($conn, $role_query);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $is_mechanic = false;
    $is_admin = false;
    $is_rider = false;
    
    while ($role = mysqli_fetch_assoc($result)) {
        $role_name = strtolower($role['role_name']);
        
        if ($role_name == 'mechanic') {
            $is_mechanic = true;
        }
        if ($role_name == 'admin') {
            $is_admin = true;
        }
        if ($role_name == 'rider') {
            $is_rider = true;
        }
    }
    
    mysqli_stmt_close($stmt);
    
    // Redirect based on role priority
    if ($is_admin) {
        header("Location: admin.php");
        exit();
    } elseif ($is_mechanic) {
        header("Location: mechanic.php");
        exit();
    } elseif ($is_rider) {
        header("Location: driver.php");
        exit();
    } else {
        // Default fallback if no role found
        header("Location: driver.php");
        exit();
    }
} else {
    // Handle query error
    die("Database query failed: " . mysqli_error($conn));
}

mysqli_close($conn);
?>