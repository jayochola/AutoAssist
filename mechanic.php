<?php
// mechanic.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
include('connection.php');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

// Check if user has mechanic role
$user_id = $_SESSION['id'];
$check_mechanic_role = "SELECT * FROM role_assignment 
                       WHERE role_assignment_user_id = ? 
                       AND role_assignment_role_id = 2";
$stmt = mysqli_prepare($conn, $check_mechanic_role);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $mechanic_role_exists = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($mechanic_role_exists) == 0) {
        $_SESSION['error'] = "You need to upgrade to a mechanic account to access this page";
        header("Location: driver.php");
        exit();
    }
    mysqli_stmt_close($stmt);
} else {
    die("Error in mechanic role check: " . mysqli_error($conn));
}

$username = $_SESSION['username'];

// Handle Accept Appointment
if (isset($_POST['accept_appointment'])) {
    $appointment_id = intval($_POST['appointment_id']);
    
    // Check if appointment is still available
    $check_appointment = "SELECT * FROM appointments 
                         WHERE appointment_id = ? 
                         AND appointment_status = 'pending'";
    $stmt = mysqli_prepare($conn, $check_appointment);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $appointment_id);
        mysqli_stmt_execute($stmt);
        $appointment_result = mysqli_stmt_get_result($stmt);
        
        if (mysqli_num_rows($appointment_result) > 0) {
            $appointment_data = mysqli_fetch_assoc($appointment_result);
            
            // Accept the appointment
            $accept_query = "UPDATE appointments 
                            SET appointment_status = 'confirmed',
                                appointment_mechanic_id = ?,
                                appointment_accepted_at = NOW()
                            WHERE appointment_id = ?";
            $stmt2 = mysqli_prepare($conn, $accept_query);
            if ($stmt2) {
                mysqli_stmt_bind_param($stmt2, "ii", $user_id, $appointment_id);
                
                if (mysqli_stmt_execute($stmt2)) {
                    $_SESSION['success'] = "Appointment accepted successfully!";
                } else {
                    $_SESSION['error'] = "Failed to accept appointment. Please try again.";
                }
                mysqli_stmt_close($stmt2);
            }
        } else {
            $_SESSION['error'] = "This appointment is no longer available.";
        }
        mysqli_stmt_close($stmt);
    }
    
    header("Location: mechanic.php");
    exit();
}

// Handle Cancel Appointment
if (isset($_POST['cancel_appointment'])) {
    $appointment_id = intval($_POST['appointment_id']);
    $cancellation_reason = mysqli_real_escape_string($conn, $_POST['cancellation_reason'] ?? 'No reason provided');
    
    // Update appointment status to cancelled
    $update_query = "UPDATE appointments 
                    SET appointment_status = 'cancelled_by_mechanic',
                        appointment_cancellation_reason = ?,
                        appointment_cancelled_at = NOW()
                    WHERE appointment_id = ? 
                    AND appointment_mechanic_id = ?";
    $stmt = mysqli_prepare($conn, $update_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "sii", $cancellation_reason, $appointment_id, $user_id);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = "Appointment cancelled successfully!";
        } else {
            $_SESSION['error'] = "Failed to cancel appointment. Please try again.";
        }
        mysqli_stmt_close($stmt);
    }
    
    header("Location: mechanic.php");
    exit();
}

// Handle Start Job
if (isset($_POST['start_job'])) {
    $appointment_id = intval($_POST['appointment_id']);
    
    $start_query = "UPDATE appointments 
                   SET appointment_status = 'in_progress'
                   WHERE appointment_id = ? 
                   AND appointment_mechanic_id = ? 
                   AND appointment_status = 'confirmed'";
    $stmt = mysqli_prepare($conn, $start_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $user_id);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = "Job started successfully!";
        }
        mysqli_stmt_close($stmt);
    }
    header("Location: mechanic.php");
    exit();
}

// Handle Complete Job
if (isset($_POST['complete_job'])) {
    $appointment_id = intval($_POST['appointment_id']);
    $actual_duration = intval($_POST['actual_duration']);
    $completion_notes = mysqli_real_escape_string($conn, $_POST['completion_notes'] ?? '');
    
    $complete_query = "UPDATE appointments 
                      SET appointment_status = 'completed',
                          appointment_actual_duration = ?,
                          appointment_notes = CONCAT(COALESCE(appointment_notes, ''), ' \\nMechanic Notes: ', ?),
                          appointment_completed_at = NOW()
                      WHERE appointment_id = ? 
                      AND appointment_mechanic_id = ? 
                      AND appointment_status = 'in_progress'";
    $stmt = mysqli_prepare($conn, $complete_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "isii", $actual_duration, $completion_notes, $appointment_id, $user_id);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = "Job completed successfully!";
        }
        mysqli_stmt_close($stmt);
    }
    header("Location: mechanic.php");
    exit();
}

// FETCH ALL AVAILABLE APPOINTMENTS FOR MECHANIC TO SELECT
$available_appointments_query = "SELECT 
    a.appointment_id,
    a.appointment_date,
    a.appointment_status,
    a.appointment_location_name,
    a.appointment_latitude,
    a.appointment_longitude,
    s.service_name,
    s.service_price,
    s.service_duration,
    v.vehicle_model,
    v.vehicle_year,
    v.vehicle_color,
    v.vehicle_license_plate,
    u.user_name,
    u.user_phone,
    u.user_email
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
JOIN users u ON a.appointment_user_id = u.user_id
WHERE a.appointment_status = 'pending'
ORDER BY a.appointment_date ASC";

$available_appointments_result = mysqli_query($conn, $available_appointments_query);

// FETCH MECHANIC'S ACCEPTED APPOINTMENTS
$my_appointments_query = "SELECT 
    a.appointment_id,
    a.appointment_date,
    a.appointment_status,
    a.appointment_accepted_at,
    a.appointment_estimated_duration,
    a.appointment_actual_duration,
    a.appointment_location_name,
    a.appointment_latitude,
    a.appointment_longitude,
    s.service_name,
    s.service_price,
    s.service_duration,
    v.vehicle_model,
    v.vehicle_year,
    v.vehicle_color,
    u.user_name,
    u.user_phone,
    u.user_email
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
JOIN users u ON a.appointment_user_id = u.user_id
WHERE a.appointment_mechanic_id = ?
AND a.appointment_status IN ('confirmed', 'in_progress', 'completed')
ORDER BY 
    CASE a.appointment_status
        WHEN 'in_progress' THEN 1
        WHEN 'confirmed' THEN 2
        WHEN 'completed' THEN 3
        ELSE 4
    END,
    a.appointment_date ASC";

$stmt = mysqli_prepare($conn, $my_appointments_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $my_appointments_result = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);
} else {
    $my_appointments_result = false;
}

// Get mechanic stats
$stats = [
    'available_requests' => 0,
    'my_active_jobs' => 0,
    'jobs_in_progress' => 0,
    'completed_jobs' => 0,
    'total_earnings' => 0
];

// Count available requests
$available_count_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_status = 'pending'";
$result = mysqli_query($conn, $available_count_query);
if ($result) {
    $row = mysqli_fetch_assoc($result);
    $stats['available_requests'] = $row['count'];
}

// Count my active jobs
$active_count_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_mechanic_id = ? AND appointment_status = 'confirmed'";
$stmt = mysqli_prepare($conn, $active_count_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    $stats['my_active_jobs'] = $row['count'];
    mysqli_stmt_close($stmt);
}

// Count jobs in progress
$progress_count_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_mechanic_id = ? AND appointment_status = 'in_progress'";
$stmt = mysqli_prepare($conn, $progress_count_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    $stats['jobs_in_progress'] = $row['count'];
    mysqli_stmt_close($stmt);
}

// Count completed jobs and earnings
$completed_query = "SELECT COUNT(*) as job_count, COALESCE(SUM(s.service_price), 0) as total_earnings
                   FROM appointments a
                   JOIN services s ON a.appointment_service_id = s.service_id
                   WHERE a.appointment_mechanic_id = ? 
                   AND a.appointment_status = 'completed'";
$stmt = mysqli_prepare($conn, $completed_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result && $row = mysqli_fetch_assoc($result)) {
        $stats['completed_jobs'] = $row['job_count'];
        $stats['total_earnings'] = $row['total_earnings'];
    }
    mysqli_stmt_close($stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mechanic Dashboard - AutoAssist</title>
    <link rel="stylesheet" href="driver.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 25px;
            border-radius: 10px;
            width: 500px;
            max-width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        
        .modal-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
        }
        
        .job-status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1ecf1; color: #0c5460; }
        .status-in_progress { background: #d4edda; color: #155724; }
        .status-completed { background: #e2e3e5; color: #383d41; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .appointment-card {
            border-left: 4px solid var(--primary);
        }
        
        .job-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 15px;
        }
        
        .job-actions .btn {
            flex: 1;
            min-width: 120px;
            text-align: center;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
            border-left: 4px solid var(--primary);
        }
        
        .stat-number {
            font-size: 2em;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9em;
        }
        
        .earnings-stat {
            border-left-color: #28a745;
        }
        
        .earnings-stat .stat-number {
            color: #28a745;
        }
        
        .rating-stat {
            border-left-color: #ffc107;
        }
        
        .rating-stat .stat-number {
            color: #ffc107;
        }
        
        .service-price {
            font-weight: bold;
            color: #28a745;
            font-size: 1.1em;
        }
        
        .location-info {
            background: #f8f9fa;
            padding: 8px;
            border-radius: 5px;
            margin: 8px 0;
            font-size: 0.9em;
        }
        
        .no-profile-banner {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
            text-align: center;
        }
        
        .appointment-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .appointment-item {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #3498db;
        }
        
        .appointment-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .appointment-title {
            font-size: 1.2em;
            font-weight: bold;
            color: #2c3e50;
            margin: 0;
        }
        
        .appointment-details {
            margin: 15px 0;
        }
        
        .detail-row {
            display: flex;
            margin-bottom: 8px;
            font-size: 0.9em;
        }
        
        .detail-label {
            font-weight: bold;
            color: #666;
            min-width: 100px;
        }
        
        .detail-value {
            color: #2c3e50;
            flex: 1;
        }
        
        .location-link {
            color: #3498db;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .location-link:hover {
            text-decoration: underline;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        .btn {
            padding: 10px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            transition: all 0.3s;
            font-size: 14px;
        }
        
        .btn-primary {
            background: #3498db;
            color: white;
        }
        
        .btn-success {
            background: #27ae60;
            color: white;
        }
        
        .btn-warning {
            background: #f39c12;
            color: white;
        }
        
        .btn-danger {
            background: #e74c3c;
            color: white;
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid #3498db;
            color: #3498db;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .section {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin: 25px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #f1f1f1;
            padding-bottom: 15px;
        }
        
        .section-title {
            font-size: 1.5em;
            color: #2c3e50;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .badge {
            background: #3498db;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.9em;
            font-weight: bold;
        }
        
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
            font-weight: bold;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="logo">
                <img src="images/logo.png" alt="AutoAssist">
                <h1>Auto<span>Assist</span></h1>
            </div>
            <div class="nav-links">
                <a href="mechanic.php" class="nav-link active">
                    <i class="fas fa-tachometer-alt"></i> Mechanic Dashboard
                </a>
                <a href="driver.php" class="nav-link">
                    <i class="fas fa-car"></i> Driver Dashboard
                </a>
                <a href="available_requests.php" class="nav-link">
                    <i class="fas fa-list"></i> Available Requests
                </a>
                <a href="my_jobs.php" class="nav-link">
                    <i class="fas fa-tasks"></i> My Jobs
                </a>
                <a href="mechanic_profile.php" class="nav-link">
                    <i class="fas fa-user-cog"></i> Mechanic Profile
                </a>
                <a href="earnings.php" class="nav-link">
                    <i class="fas fa-money-bill-wave"></i> Earnings
                </a>
                <a href="reports.php" class="nav-link">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
                <a href="logout.php" class="nav-link">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <h2>Mechanic Dashboard</h2>
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($username, 0, 1)); ?>
                    </div>
                    <div>
                        <div class="user-name"><?php echo htmlspecialchars($username); ?></div>
                        <div class="user-roles">Mechanic</div>
                    </div>
                </div>
            </div>

            <!-- Success/Error Messages -->
            <?php if(isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>
            
            <?php if(isset($_SESSION['error'])): ?>
                <div class="alert alert-error">
                    <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>
            
            <div class="welcome-section">
                <h1>Welcome to Your Mechanic Dashboard! 🔧</h1>
                <p>Manage your service requests, track your jobs, and grow your mechanic business with AutoAssist.</p>
                
                <!-- Stats Grid -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $stats['available_requests']; ?></div>
                        <div class="stat-label">Available Requests</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $stats['my_active_jobs']; ?></div>
                        <div class="stat-label">Confirmed Jobs</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $stats['jobs_in_progress']; ?></div>
                        <div class="stat-label">In Progress</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $stats['completed_jobs']; ?></div>
                        <div class="stat-label">Completed Jobs</div>
                    </div>
                    <div class="stat-card earnings-stat">
                        <div class="stat-number">Kshs <?php echo number_format($stats['total_earnings'], 2); ?></div>
                        <div class="stat-label">Total Earnings</div>
                    </div>
                </div>
            </div>

            <!-- Available Appointments Section -->
            <div class="section">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-list"></i> Available Appointments</h3>
                    <span class="badge"><?php echo $stats['available_requests']; ?> available</span>
                </div>
                
                <?php if($available_appointments_result && mysqli_num_rows($available_appointments_result) > 0): ?>
                    <div class="appointment-list">
                        <?php while($appointment = mysqli_fetch_assoc($available_appointments_result)): ?>
                            <div class="appointment-item">
                                <div class="appointment-header">
                                    <h4 class="appointment-title"><?php echo htmlspecialchars($appointment['service_name']); ?></h4>
                                    <span class="job-status-badge status-pending">Available</span>
                                </div>
                                
                                <div class="appointment-details">
                                    <div class="detail-row">
                                        <span class="detail-label">Price:</span>
                                        <span class="detail-value service-price">Kshs <?php echo number_format($appointment['service_price'], 2); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Duration:</span>
                                        <span class="detail-value"><?php echo $appointment['service_duration']; ?> minutes</span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Vehicle:</span>
                                        <span class="detail-value">
                                            <?php echo htmlspecialchars($appointment['vehicle_model']); ?> 
                                            (<?php echo $appointment['vehicle_year']; ?>)
                                        </span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">License Plate:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($appointment['vehicle_license_plate']); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Customer:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($appointment['user_name']); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Phone:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($appointment['user_phone']); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Date & Time:</span>
                                        <span class="detail-value"><?php echo date('M j, Y g:i A', strtotime($appointment['appointment_date'])); ?></span>
                                    </div>
                                    <?php if($appointment['appointment_location_name']): ?>
                                    <div class="detail-row">
                                        <span class="detail-label">Location:</span>
                                        <span class="detail-value">
                                            <?php echo htmlspecialchars($appointment['appointment_location_name']); ?>
                                            <?php if($appointment['appointment_latitude'] && $appointment['appointment_longitude']): ?>
                                            <br>
                                            <a href="https://maps.google.com/?q=<?php echo $appointment['appointment_latitude']; ?>,<?php echo $appointment['appointment_longitude']; ?>" 
                                               target="_blank" class="location-link">
                                                <i class="fas fa-map-marker-alt"></i> View on Map
                                            </a>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="action-buttons">
                                    <form method="POST" action="mechanic.php" style="flex: 1;">
                                        <input type="hidden" name="appointment_id" value="<?php echo $appointment['appointment_id']; ?>">
                                        <button type="submit" name="accept_appointment" class="btn btn-success" 
                                                onclick="return confirm('Are you sure you want to accept this appointment?')">
                                            <i class="fas fa-check"></i> Accept Appointment
                                        </button>
                                    </form>
                                    <a href="tel:<?php echo htmlspecialchars($appointment['user_phone']); ?>" class="btn btn-primary">
                                        <i class="fas fa-phone"></i> Call Customer
                                    </a>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="appointment-item">
                        <h4>No Available Appointments</h4>
                        <p>There are no pending appointments at the moment. Please check back later.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- My Appointments Section -->
            <div class="section">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-tasks"></i> My Appointments</h3>
                    <span class="badge"><?php echo $stats['my_active_jobs'] + $stats['jobs_in_progress']; ?> active</span>
                </div>
                
                <?php if($my_appointments_result && mysqli_num_rows($my_appointments_result) > 0): ?>
                    <div class="appointment-list">
                        <?php while($appointment = mysqli_fetch_assoc($my_appointments_result)): ?>
                            <div class="appointment-item">
                                <div class="appointment-header">
                                    <h4 class="appointment-title"><?php echo htmlspecialchars($appointment['service_name']); ?></h4>
                                    <span class="job-status-badge status-<?php echo $appointment['appointment_status']; ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $appointment['appointment_status'])); ?>
                                    </span>
                                </div>
                                
                                <div class="appointment-details">
                                    <div class="detail-row">
                                        <span class="detail-label">Price:</span>
                                        <span class="detail-value service-price">Kshs <?php echo number_format($appointment['service_price'], 2); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Customer:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($appointment['user_name']); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Phone:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($appointment['user_phone']); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Vehicle:</span>
                                        <span class="detail-value"><?php echo htmlspecialchars($appointment['vehicle_model']); ?></span>
                                    </div>
                                    <div class="detail-row">
                                        <span class="detail-label">Date & Time:</span>
                                        <span class="detail-value"><?php echo date('M j, Y g:i A', strtotime($appointment['appointment_date'])); ?></span>
                                    </div>
                                    <?php if($appointment['appointment_accepted_at']): ?>
                                    <div class="detail-row">
                                        <span class="detail-label">Accepted:</span>
                                        <span class="detail-value"><?php echo date('M j, Y g:i A', strtotime($appointment['appointment_accepted_at'])); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if($appointment['appointment_location_name']): ?>
                                    <div class="detail-row">
                                        <span class="detail-label">Service Location:</span>
                                        <span class="detail-value">
                                            <?php echo htmlspecialchars($appointment['appointment_location_name']); ?>
                                            <?php if($appointment['appointment_latitude'] && $appointment['appointment_longitude']): ?>
                                            <br>
                                            <a href="https://maps.google.com/?q=<?php echo $appointment['appointment_latitude']; ?>,<?php echo $appointment['appointment_longitude']; ?>" 
                                               target="_blank" class="location-link">
                                                <i class="fas fa-map-marker-alt"></i> View on Map
                                            </a>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="action-buttons">
                                    <?php if($appointment['appointment_status'] == 'confirmed'): ?>
                                        <form method="POST" action="mechanic.php" style="flex: 1;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $appointment['appointment_id']; ?>">
                                            <button type="submit" name="start_job" class="btn btn-warning">
                                                <i class="fas fa-play"></i> Start Job
                                            </button>
                                        </form>
                                    <?php elseif($appointment['appointment_status'] == 'in_progress'): ?>
                                        <button type="button" class="btn btn-success" style="flex: 1;"
                                                onclick="openCompleteModal(<?php echo $appointment['appointment_id']; ?>, <?php echo $appointment['appointment_estimated_duration'] ?: $appointment['service_duration']; ?>)">
                                            <i class="fas fa-check-circle"></i> Complete Job
                                        </button>
                                    <?php endif; ?>
                                    
                                    <?php if(in_array($appointment['appointment_status'], ['confirmed', 'in_progress'])): ?>
                                        <button type="button" class="btn btn-danger"
                                                onclick="openCancelModal(<?php echo $appointment['appointment_id']; ?>)">
                                            <i class="fas fa-times"></i> Cancel
                                        </button>
                                    <?php endif; ?>
                                    
                                    <a href="tel:<?php echo htmlspecialchars($appointment['user_phone']); ?>" class="btn btn-primary">
                                        <i class="fas fa-phone"></i> Call
                                    </a>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="appointment-item">
                        <h4>No Appointments Yet</h4>
                        <p>You haven't accepted any appointments yet. Browse the available appointments above to get started.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Cancel Appointment Modal -->
    <div id="cancelModal" class="modal">
        <div class="modal-content">
            <h3>Cancel Appointment</h3>
            <form method="POST" action="mechanic.php" id="cancelForm">
                <input type="hidden" name="appointment_id" id="cancelAppointmentId">
                <div class="form-group">
                    <label for="cancellation_reason">Reason for Cancellation:</label>
                    <textarea name="cancellation_reason" id="cancellation_reason" 
                              placeholder="Please provide a reason for cancellation (this will be shared with the customer)..." required></textarea>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-outline" onclick="closeCancelModal()">Cancel</button>
                    <button type="submit" name="cancel_appointment" class="btn btn-danger">Confirm Cancellation</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Complete Job Modal -->
    <div id="completeModal" class="modal">
        <div class="modal-content">
            <h3>Complete Job</h3>
            <form method="POST" action="mechanic.php" id="completeForm">
                <input type="hidden" name="appointment_id" id="completeAppointmentId">
                <div class="form-group">
                    <label for="actual_duration">Actual Duration (minutes):</label>
                    <input type="number" name="actual_duration" id="actual_duration" 
                           min="1" max="480" required>
                    <small>Estimated duration: <span id="estimatedDuration">0</span> minutes</small>
                </div>
                <div class="form-group">
                    <label for="completion_notes">Completion Notes:</label>
                    <textarea name="completion_notes" id="completion_notes" 
                              placeholder="Add any notes about the job completion..."></textarea>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-outline" onclick="closeCompleteModal()">Cancel</button>
                    <button type="submit" name="complete_job" class="btn btn-success">Mark as Complete</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openCancelModal(appointmentId) {
            document.getElementById('cancelAppointmentId').value = appointmentId;
            document.getElementById('cancelModal').style.display = 'block';
        }
        
        function closeCancelModal() {
            document.getElementById('cancelModal').style.display = 'none';
            document.getElementById('cancellation_reason').value = '';
        }
        
        function openCompleteModal(appointmentId, estimatedDuration) {
            document.getElementById('completeAppointmentId').value = appointmentId;
            document.getElementById('actual_duration').value = estimatedDuration;
            document.getElementById('estimatedDuration').textContent = estimatedDuration;
            document.getElementById('completeModal').style.display = 'block';
        }
        
        function closeCompleteModal() {
            document.getElementById('completeModal').style.display = 'none';
            document.getElementById('completion_notes').value = '';
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            var cancelModal = document.getElementById('cancelModal');
            var completeModal = document.getElementById('completeModal');
            
            if (event.target == cancelModal) {
                closeCancelModal();
            }
            if (event.target == completeModal) {
                closeCompleteModal();
            }
        }
        
        // Auto-refresh every 60 seconds for new requests
        setInterval(function() {
            // Only refresh if not in a modal
            if (document.getElementById('cancelModal').style.display === 'none' && 
                document.getElementById('completeModal').style.display === 'none') {
                location.reload();
            }
        }, 60000);
    </script>
</body>
</html>