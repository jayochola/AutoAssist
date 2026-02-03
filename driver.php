<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
include('connection.php');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];
$username = $_SESSION['username'];

// Handle location selection
if (isset($_POST['set_location'])) {
    $location_name = mysqli_real_escape_string($conn, $_POST['location_name']);
    $latitude = mysqli_real_escape_string($conn, $_POST['latitude']);
    $longitude = mysqli_real_escape_string($conn, $_POST['longitude']);
    
    if (!is_numeric($latitude) || !is_numeric($longitude)) {
        $_SESSION['error'] = "Invalid coordinates provided. Please click on the map to select a location.";
        header("Location: driver.php");
        exit();
    }
    
    // Check if user already has a location
    $check_location = "SELECT * FROM location WHERE location_user_id = ?";
    $stmt = mysqli_prepare($conn, $check_location);
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $location_exists = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($location_exists) > 0) {
        // Update existing location
        $update_location = "UPDATE location SET location_name = ?, location_latitude = ?, location_longitude = ? WHERE location_user_id = ?";
        $stmt = mysqli_prepare($conn, $update_location);
        mysqli_stmt_bind_param($stmt, "ssdi", $location_name, $latitude, $longitude, $user_id);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = "Location updated successfully!";
        } else {
            $_SESSION['error'] = "Error updating location: " . mysqli_error($conn);
        }
    } else {
        // Insert new location
        $insert_location = "INSERT INTO location (location_user_id, location_name, location_latitude, location_longitude) VALUES (?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $insert_location);
        mysqli_stmt_bind_param($stmt, "issd", $user_id, $location_name, $latitude, $longitude);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = "Location saved successfully!";
        } else {
            $_SESSION['error'] = "Error saving location: " . mysqli_error($conn);
        }
    }
    
    header("Location: driver.php");
    exit();
}

// CREATE - Handle service booking
if (isset($_POST['book_service'])) {
    error_log("Booking service attempt for user: " . $user_id);
    error_log("POST data: " . print_r($_POST, true));
    
    $service_id = intval($_POST['service_id']);
    $vehicle_id = intval($_POST['vehicle_id']);
    $appointment_date_str = mysqli_real_escape_string($conn, $_POST['appointment_date']);
    $appointment_time_str = mysqli_real_escape_string($conn, $_POST['appointment_time']);
    $appointment_notes = mysqli_real_escape_string($conn, $_POST['appointment_notes']);
    
    // Combine date and time
    $appointment_datetime = $appointment_date_str . ' ' . $appointment_time_str . ':00';
    $appointment_timestamp = strtotime($appointment_datetime);
    
    error_log("Combined datetime: " . $appointment_datetime);
    error_log("Timestamp: " . $appointment_timestamp);
    
    if ($appointment_timestamp < time()) {
        $_SESSION['error'] = "Appointment date must be in the future";
        header("Location: driver.php");
        exit();
    }
    
    $insert_appointment = "INSERT INTO appointments (appointment_user_id, appointment_vehicle_id, appointment_service_id, appointment_date, appointment_notes) VALUES (?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $insert_appointment);
    mysqli_stmt_bind_param($stmt, "iiiss", $user_id, $vehicle_id, $service_id, $appointment_datetime, $appointment_notes);
    
    if (mysqli_stmt_execute($stmt)) {
        error_log("Booking successful for user: " . $user_id);
        $_SESSION['success'] = "Service booked successfully!";
    } else {
        $error_msg = "Error booking service: " . mysqli_error($conn);
        error_log($error_msg);
        $_SESSION['error'] = $error_msg;
    }
    
    header("Location: driver.php");
    exit();
}

// READ - Handle viewing appointment details
if (isset($_GET['view_appointment'])) {
    $appointment_id = intval($_GET['view_appointment']);
    
    // Get appointment details
    $appointment_query = "SELECT a.*, s.service_name, s.service_price, s.service_description, 
                         v.vehicle_model, v.vehicle_license_plate, v.vehicle_year, v.vehicle_color,
                         u.username, u.email, u.phone
                         FROM appointments a 
                         JOIN services s ON a.appointment_service_id = s.service_id 
                         JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id 
                         JOIN users u ON a.appointment_user_id = u.user_id
                         WHERE a.appointment_id = ? AND a.appointment_user_id = ?";
    $stmt = mysqli_prepare($conn, $appointment_query);
    mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $user_id);
    mysqli_stmt_execute($stmt);
    $appointment_result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($appointment_result) === 1) {
        $appointment_details = mysqli_fetch_assoc($appointment_result);
        $_SESSION['appointment_details'] = $appointment_details;
    } else {
        $_SESSION['error'] = "Appointment not found or you don't have permission to view it.";
    }
    
    header("Location: driver.php");
    exit();
}

// UPDATE - Handle appointment update
if (isset($_POST['update_appointment'])) {
    $appointment_id = intval($_POST['appointment_id']);
    $appointment_date = mysqli_real_escape_string($conn, $_POST['appointment_date']);
    $appointment_notes = mysqli_real_escape_string($conn, $_POST['appointment_notes']);
    
    // Verify the appointment belongs to the user
    $verify_ownership = "SELECT * FROM appointments WHERE appointment_id = ? AND appointment_user_id = ?";
    $stmt = mysqli_prepare($conn, $verify_ownership);
    mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $user_id);
    mysqli_stmt_execute($stmt);
    $ownership_result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($ownership_result) === 0) {
        $_SESSION['error'] = "Appointment not found or you don't have permission to update it.";
        header("Location: driver.php");
        exit();
    }
    
    $appointment_timestamp = strtotime($appointment_date);
    if ($appointment_timestamp < time()) {
        $_SESSION['error'] = "Appointment date must be in the future";
        header("Location: driver.php");
        exit();
    }
    
    $update_appointment = "UPDATE appointments SET appointment_date = ?, appointment_notes = ? WHERE appointment_id = ?";
    $stmt = mysqli_prepare($conn, $update_appointment);
    mysqli_stmt_bind_param($stmt, "ssi", $appointment_date, $appointment_notes, $appointment_id);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['success'] = "Appointment updated successfully!";
    } else {
        $_SESSION['error'] = "Error updating appointment: " . mysqli_error($conn);
    }
    
    header("Location: driver.php");
    exit();
}

// DELETE - Handle appointment cancellation
if (isset($_POST['cancel_appointment'])) {
    $appointment_id = intval($_POST['appointment_id']);
    
    // Verify the appointment belongs to the user
    $verify_ownership = "SELECT * FROM appointments WHERE appointment_id = ? AND appointment_user_id = ?";
    $stmt = mysqli_prepare($conn, $verify_ownership);
    mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $user_id);
    mysqli_stmt_execute($stmt);
    $ownership_result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($ownership_result) === 0) {
        $_SESSION['error'] = "Appointment not found or you don't have permission to cancel it.";
        header("Location: driver.php");
        exit();
    }
    
    $cancel_appointment = "UPDATE appointments SET appointment_status = 'cancelled' WHERE appointment_id = ?";
    $stmt = mysqli_prepare($conn, $cancel_appointment);
    mysqli_stmt_bind_param($stmt, "i", $appointment_id);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['success'] = "Appointment cancelled successfully!";
    } else {
        $_SESSION['error'] = "Error cancelling appointment: " . mysqli_error($conn);
    }
    
    header("Location: driver.php");
    exit();
}

// RESTORE - Handle appointment restoration (from cancelled status)
if (isset($_POST['restore_appointment'])) {
    $appointment_id = intval($_POST['appointment_id']);
    
    // Verify the appointment belongs to the user and is cancelled
    $verify_ownership = "SELECT * FROM appointments WHERE appointment_id = ? AND appointment_user_id = ? AND appointment_status = 'cancelled'";
    $stmt = mysqli_prepare($conn, $verify_ownership);
    mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $user_id);
    mysqli_stmt_execute($stmt);
    $ownership_result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($ownership_result) === 0) {
        $_SESSION['error'] = "Appointment not found or cannot be restored.";
        header("Location: driver.php");
        exit();
    }
    
    $restore_appointment = "UPDATE appointments SET appointment_status = 'pending' WHERE appointment_id = ?";
    $stmt = mysqli_prepare($conn, $restore_appointment);
    mysqli_stmt_bind_param($stmt, "i", $appointment_id);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['success'] = "Appointment restored successfully!";
    } else {
        $_SESSION['error'] = "Error restoring appointment: " . mysqli_error($conn);
    }
    
    header("Location: driver.php");
    exit();
}

// Handle role upgrade to mechanic
if (isset($_POST['upgrade_to_mechanic'])) {
    // Check if user already has mechanic role
    $check_role = "SELECT * FROM role_assignment 
                   WHERE role_assignment_user_id = ? 
                   AND role_assignment_role_id = 2"; // 2 = Mechanic role
    $stmt = mysqli_prepare($conn, $check_role);
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $role_exists = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($role_exists) == 0) {
        // Insert mechanic role for user
        $insert_role = "INSERT INTO role_assignment (role_assignment_user_id, role_assignment_role_id) VALUES (?, 2)";
        $stmt = mysqli_prepare($conn, $insert_role);
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = "Congratulations! You are now registered as a Mechanic. You can access mechanic features.";
            // Update session to reflect new role
            $_SESSION['role'] = 'mechanic';
            
            // Redirect to mechanic.php after successful upgrade
            header("Location: mechanic.php");
            exit();
        } else {
            $_SESSION['error'] = "Error upgrading to mechanic: " . mysqli_error($conn);
        }
    } else {
        $_SESSION['error'] = "You are already registered as a Mechanic!";
    }
    
    header("Location: driver.php");
    exit();
}

// Get user's current location
$location_query = "SELECT * FROM location WHERE location_user_id = ?";
$stmt = mysqli_prepare($conn, $location_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$location_result = mysqli_stmt_get_result($stmt);
$current_location = mysqli_fetch_assoc($location_result);

// Get user's vehicles
$vehicles_query = "SELECT * FROM vehicles WHERE vehicle_user_id = ?";
$stmt = mysqli_prepare($conn, $vehicles_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$vehicles_result = mysqli_stmt_get_result($stmt);

// Get appointments (pending, confirmed, and recent cancelled)
$appointments_query = "SELECT a.*, s.service_name, s.service_price, v.vehicle_model, v.vehicle_license_plate
                      FROM appointments a 
                      JOIN services s ON a.appointment_service_id = s.service_id 
                      JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id 
                      WHERE a.appointment_user_id = ? 
                      AND (a.appointment_status IN ('pending', 'confirmed') OR 
                          (a.appointment_status = 'cancelled' AND a.appointment_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)))
                      ORDER BY a.appointment_date DESC 
                      LIMIT 10";
$stmt = mysqli_prepare($conn, $appointments_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$appointments_result = mysqli_stmt_get_result($stmt);

// Get available services
$services_query = "SELECT * FROM services WHERE service_active = TRUE";
$services_result = mysqli_query($conn, $services_query);

// Get completed appointments count
$completed_query = "SELECT COUNT(*) as completed_count FROM appointments WHERE appointment_user_id = ? AND appointment_status = 'completed'";
$stmt = mysqli_prepare($conn, $completed_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$completed_result = mysqli_stmt_get_result($stmt);
$completed_data = mysqli_fetch_assoc($completed_result);
$completed_count = $completed_data['completed_count'];

// Get vehicles count for stats
$vehicles_count = mysqli_num_rows($vehicles_result);
mysqli_data_seek($vehicles_result, 0);

// Get active appointments count
$active_appointments_query = "SELECT COUNT(*) as active_count FROM appointments WHERE appointment_user_id = ? AND appointment_status IN ('pending', 'confirmed')";
$stmt = mysqli_prepare($conn, $active_appointments_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$active_appointments_result = mysqli_stmt_get_result($stmt);
$active_appointments_data = mysqli_fetch_assoc($active_appointments_result);
$active_appointments_count = $active_appointments_data['active_count'];

// Get cancelled appointments count
$cancelled_appointments_query = "SELECT COUNT(*) as cancelled_count FROM appointments WHERE appointment_user_id = ? AND appointment_status = 'cancelled' AND appointment_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
$stmt = mysqli_prepare($conn, $cancelled_appointments_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$cancelled_appointments_result = mysqli_stmt_get_result($stmt);
$cancelled_appointments_data = mysqli_fetch_assoc($cancelled_appointments_result);
$cancelled_appointments_count = $cancelled_appointments_data['cancelled_count'];

// Check user's current roles
$user_roles_query = "SELECT r.role_name 
                     FROM role_assignment ra 
                     JOIN role r ON ra.role_assignment_role_id = r.role_id 
                     WHERE ra.role_assignment_user_id = ?";
$stmt = mysqli_prepare($conn, $user_roles_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$user_roles_result = mysqli_stmt_get_result($stmt);

$user_roles = [];
while ($role = mysqli_fetch_assoc($user_roles_result)) {
    $user_roles[] = $role['role_name'];
}

$is_mechanic = in_array('Mechanic', $user_roles);

// Debug information
$debug_info = [
    'user_id' => $user_id,
    'vehicles_count' => $vehicles_count,
    'services_count' => mysqli_num_rows($services_result),
    'has_location' => $current_location ? 'Yes' : 'No'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Dashboard - AutoAssist</title>
    <link rel="stylesheet" href="driver.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        /* Additional styles for enhanced CRUD operations */
        .booking-modal, .appointment-details-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .booking-modal.active, .appointment-details-modal.active {
            display: flex;
        }
        
        .modal-content, .appointment-details-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 600px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .detail-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .detail-label {
            font-weight: bold;
            color: #333;
        }
        
        .detail-value {
            color: #666;
            text-align: right;
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: bold;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1ecf1; color: #0c5460; }
        .status-completed { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .btn-icon {
            padding: 6px 10px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.85em;
            transition: all 0.3s ease;
        }
        
        .btn-edit { background: #17a2b8; color: white; }
        .btn-cancel { background: #dc3545; color: white; }
        .btn-restore { background: #28a745; color: white; }
        .btn-view { background: #6c757d; color: white; text-decoration: none; padding: 6px 10px; border-radius: 4px; display: inline-block; }
        
        .btn-icon:hover {
            opacity: 0.8;
            transform: translateY(-1px);
        }
        
        .notes-preview {
            cursor: pointer;
            color: #007bff;
            text-decoration: underline;
        }
        
        .notes-full {
            margin-top: 10px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
            border-left: 4px solid #007bff;
        }
        
        .no-vehicles-warning {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            margin: 15px 0;
        }
        
        .debug-info {
            display: none;
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 0;
            font-size: 0.8em;
            color: #666;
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
                <a href="driver.php" class="nav-link active">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="book_mechanic.php" class="nav-link">
                    <i class="fas fa-tools"></i> Book Mechanic
                </a>
                <a href="get_appointment_details.php" class="nav-link">
                    <i class="fas fa-list"></i> My Requests
                </a>
                <a href="vehicles.php" class="nav-link">
                    <i class="fas fa-car"></i> My Vehicles
                </a>
                <a href="profile.php" class="nav-link">
                    <i class="fas fa-user"></i> Profile
                </a>
                <?php if($is_mechanic): ?>
                <a href="mechanic.php" class="nav-link">
                    <i class="fas fa-wrench"></i> Mechanic Dashboard
                </a>
                 <a href="driver_reports.php" class="nav-link">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
                <?php endif; ?>
                <a href="logout.php" class="nav-link">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            <div class="header">
                <h2>Driver Dashboard</h2>
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($username, 0, 1)); ?>
                    </div>
                    <div>
                        <div class="user-name"><?php echo htmlspecialchars($username); ?></div>
                        <div class="user-roles">
                            <?php 
                            $role_display = [];
                            if (in_array('Driver', $user_roles) || in_array('Rider', $user_roles)) {
                                $role_display[] = 'Driver';
                            }
                            if (in_array('Mechanic', $user_roles)) {
                                $role_display[] = 'Mechanic';
                            }
                            if (in_array('Admin', $user_roles)) {
                                $role_display[] = 'Admin';
                            }
                            echo implode(' • ', $role_display);
                            ?>
                        </div>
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

            <!-- Debug Information (Hidden by default) -->
            <div class="debug-info">
                <strong>Debug Info:</strong><br>
                User ID: <?php echo $debug_info['user_id']; ?><br>
                Vehicles: <?php echo $debug_info['vehicles_count']; ?><br>
                Services: <?php echo $debug_info['services_count']; ?><br>
                Has Location: <?php echo $debug_info['has_location']; ?>
            </div>

            <!-- Welcome Section -->
            <div class="welcome-section">
                <h1>Welcome back, <?php echo htmlspecialchars($username); ?>! 👋</h1>
                <p>Manage your vehicles, book services, and track your appointments all in one place.</p>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $vehicles_count; ?></div>
                        <div class="stat-label">Registered Vehicles</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $active_appointments_count; ?></div>
                        <div class="stat-label">Active Appointments</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $completed_count; ?></div>
                        <div class="stat-label">Services Completed</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $cancelled_appointments_count; ?></div>
                        <div class="stat-label">Recent Cancellations</div>
                    </div>
                </div>

                <div class="quick-actions">
                    <a href="book_mechanic.php" class="btn">
                        <i class="fas fa-tools"></i> Request Mechanic
                    </a>
                    <a href="vehicles.php" class="btn btn-success">
                        <i class="fas fa-car"></i> Manage Vehicles
                    </a>
                    <a href="nearby_garages.php" class="btn btn-warning">
                        <i class="fas fa-map-marker-alt"></i> Find Garages
                    </a>
                    <a href="emergency.php" class="btn btn-danger">
                        <i class="fas fa-ambulance"></i> Emergency Help
                    </a>
                </div>
            </div>

            <!-- Upgrade to Mechanic Section -->
            <?php if (!$is_mechanic): ?>
            <div class="upgrade-banner">
                <div class="upgrade-content">
                    <div class="upgrade-icon">
                        <i class="fas fa-wrench"></i>
                    </div>
                    <div class="upgrade-text">
                        <h3>Become a Mechanic!</h3>
                        <p>Start earning by providing services to other drivers. Expand your business with AutoAssist's network.</p>
                        <ul class="upgrade-benefits">
                            <li><i class="fas fa-check-circle"></i> Accept service requests</li>
                            <li><i class="fas fa-check-circle"></i> Set your own schedule</li>
                            <li><i class="fas fa-check-circle"></i> Grow your customer base</li>
                            <li><i class="fas fa-check-circle"></i> Build your reputation</li>
                        </ul>
                    </div>
                    <div class="upgrade-action">
                        <form method="POST">
                            <button type="submit" name="upgrade_to_mechanic" class="btn-upgrade">
                                <i class="fas fa-star"></i> Upgrade Now
                            </button>
                        </form>
                        <p class="upgrade-note">Free upgrade - Start earning immediately</p>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="mechanic-access-banner">
                <div class="mechanic-access-content">
                    <div class="mechanic-access-icon">
                        <i class="fas fa-badge-check"></i>
                    </div>
                    <div class="mechanic-access-text">
                        <h3>You're a Verified Mechanic! 🎉</h3>
                        <p>Your account has access to both driver and mechanic features. Switch to mechanic dashboard to start accepting service requests.</p>
                    </div>
                    <div class="mechanic-access-action">
                        <a href="mechanic.php" class="btn-mechanic">
                            <i class="fas fa-tachometer-alt"></i> Go to Mechanic Dashboard
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- No Vehicles Warning -->
            <?php if($vehicles_count == 0): ?>
            <div class="no-vehicles-warning">
                <h3><i class="fas fa-exclamation-triangle"></i> No Vehicles Registered</h3>
                <p>You need to register at least one vehicle before you can book services.</p>
                <a href="vehicles.php" class="btn btn-success">
                    <i class="fas fa-plus"></i> Add Your First Vehicle
                </a>
            </div>
            <?php endif; ?>

            <!-- Location Component -->
            <div class="location-component">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-map-marker-alt"></i> Set Your Location</h3>
                </div>
                <p style="margin-bottom: 15px; opacity: 0.9;">Set your current location for faster service and better mechanic matching.</p>
                
                <form method="POST" id="locationForm">
                    <div class="search-container">
                        <input type="text" id="place_search" class="form-control" placeholder="Search for a place or address...">
                        <button type="button" id="search_button" class="btn">
                            <i class="fas fa-search"></i> Search
                        </button>
                    </div>
                    
                    <div class="map-controls">
                        <button type="button" id="get-current-location" class="btn">
                            <i class="fas fa-location-arrow"></i> Use Current Location
                        </button>
                        <button type="button" id="clear-map" class="btn btn-outline">
                            <i class="fas fa-trash"></i> Clear
                        </button>
                    </div>
                    
                    <div class="map-container">
                        <div id="map"></div>
                    </div>
                    
                    <div class="location-preview" id="locationPreview">
                        <div id="selectedLocationInfo">
                            <p>Select a location on the map to see details here</p>
                        </div>
                    </div>
                    
                    <div class="location-details" id="location_details">
                        <div id="location_info">
                            <p>Location details will appear here after selection</p>
                        </div>
                    </div>
                    
                    <input type="hidden" name="location_name" id="location_name" required>
                    <input type="hidden" name="latitude" id="latitude" required>
                    <input type="hidden" name="longitude" id="longitude" required>
                    
                    <div style="margin-top: 15px; text-align: center;">
                        <button type="submit" name="set_location" id="saveLocationBtn" class="btn btn-success" disabled>
                            <i class="fas fa-save"></i> Save Location
                        </button>
                    </div>
                </form>
                
                <div class="map-instructions">
                    <p><i class="fas fa-info-circle"></i> <strong>Instructions:</strong> Click anywhere on the map to set your location, or use the search box to find a specific address.</p>
                </div>
            </div>

            <!-- My Vehicles Section -->
            <div class="section">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-car"></i> My Vehicles</h3>
                    <a href="vehicles.php" class="btn btn-outline">View All</a>
                </div>
                <div class="cards-grid vehicles-grid">
                    <?php if($vehicles_count > 0): ?>
                        <?php while($vehicle = mysqli_fetch_assoc($vehicles_result)): ?>
                            <div class="vehicle-card">
                                <h4><?php echo htmlspecialchars($vehicle['vehicle_model']); ?></h4>
                                <p><i class="fas fa-tag"></i> License: <?php echo htmlspecialchars($vehicle['vehicle_license_plate']); ?></p>
                                <p><i class="fas fa-calendar"></i> Year: <?php echo htmlspecialchars($vehicle['vehicle_year']); ?></p>
                                <p><i class="fas fa-palette"></i> Color: <?php echo htmlspecialchars($vehicle['vehicle_color'] ?? 'N/A'); ?></p>
                                <div style="margin-top: auto; padding-top: 15px;">
                                    <button class="btn book-for-vehicle" data-vehicle-id="<?php echo $vehicle['vehicle_id']; ?>" <?php echo $vehicles_count == 0 ? 'disabled' : ''; ?>>
                                        <i class="fas fa-wrench"></i> Book Service
                                    </button>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="vehicle-card">
                            <h4>No Vehicles Registered</h4>
                            <p>Add your first vehicle to get started with AutoAssist services</p>
                            <a href="vehicles.php" class="btn">
                                <i class="fas fa-plus"></i> Add Vehicle
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Available Services -->
            <div class="section">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-concierge-bell"></i> Available Services</h3>
                    <a href="services.php" class="btn btn-outline">View All Services</a>
                </div>
                <div class="cards-grid services-grid">
                    <?php if(mysqli_num_rows($services_result) > 0): ?>
                        <?php 
                        mysqli_data_seek($services_result, 0);
                        while($service = mysqli_fetch_assoc($services_result)): 
                        ?>
                            <div class="service-card">
                                <div class="service-header">
                                    <h4 class="service-name"><?php echo htmlspecialchars($service['service_name']); ?></h4>
                                    <div class="service-price">Ksh <?php echo number_format($service['service_price'], 2); ?></div>
                                </div>
                                <p class="service-description"><?php echo htmlspecialchars($service['service_description']); ?></p>
                                
                                <div class="service-outline">
                                    <strong>Service Details:</strong>
                                    <div>Duration: <?php echo $service['service_duration']; ?> minutes</div>
                                    <div>Price: Ksh <?php echo number_format($service['service_price'], 2); ?></div>
                                </div>
                                
                                <div class="service-features">
                                    <span class="service-feature"><i class="fas fa-clock"></i> <?php echo $service['service_duration']; ?> mins</span>
                                    <span class="service-feature"><i class="fas fa-shield-alt"></i> Warranty</span>
                                </div>
                                
                                <button class="btn book-service" 
                                        data-service-id="<?php echo $service['service_id']; ?>" 
                                        data-service-name="<?php echo htmlspecialchars($service['service_name']); ?>"
                                        data-service-price="<?php echo $service['service_price']; ?>"
                                        <?php echo $vehicles_count == 0 ? 'disabled' : ''; ?>>
                                    <i class="fas fa-calendar-plus"></i> Book Now
                                </button>
                                <?php if($vehicles_count == 0): ?>
                                <p style="color: #dc3545; font-size: 0.8em; margin-top: 8px;">
                                    <i class="fas fa-exclamation-circle"></i> Add a vehicle first
                                </p>
                                <?php endif; ?>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="service-card">
                            <h4>No Services Available</h4>
                            <p>Please check back later for available services.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Appointments Management Section -->
            <div class="section">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-calendar-alt"></i> Manage Appointments</h3>
                    <a href="my_requests.php" class="btn btn-outline">View All</a>
                </div>
                
                <?php 
                mysqli_data_seek($appointments_result, 0);
                if(mysqli_num_rows($appointments_result) > 0): 
                ?>
                    <div class="appointments-table-container">
                        <table class="appointments-table">
                            <thead>
                                <tr>
                                    <th>Service</th>
                                    <th>Vehicle</th>
                                    <th>Date & Time</th>
                                    <th>Status</th>
                                    <th>Notes</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($appointment = mysqli_fetch_assoc($appointments_result)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($appointment['service_name']); ?></td>
                                        <td><?php echo htmlspecialchars($appointment['vehicle_model']); ?></td>
                                        <td><?php echo date('M j, Y g:i A', strtotime($appointment['appointment_date'])); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $appointment['appointment_status']; ?>">
                                                <?php echo ucfirst($appointment['appointment_status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if(!empty($appointment['appointment_notes'])): ?>
                                                <span class="notes-preview" 
                                                      onclick="toggleNotes(this)" 
                                                      data-full-notes="<?php echo htmlspecialchars($appointment['appointment_notes']); ?>">
                                                    <?php echo strlen($appointment['appointment_notes']) > 50 ? substr($appointment['appointment_notes'], 0, 50) . '...' : $appointment['appointment_notes']; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="no-notes">No notes</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <!-- View Details -->
                                                <button class="btn-icon btn-view view-appointment-details" 
                                                        data-appointment-id="<?php echo $appointment['appointment_id']; ?>"
                                                        title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                
                                                <?php if($appointment['appointment_status'] == 'pending' || $appointment['appointment_status'] == 'confirmed'): ?>
                                                    <!-- Edit -->
                                                    <button class="btn-icon btn-edit" 
                                                            data-appointment-id="<?php echo $appointment['appointment_id']; ?>"
                                                            data-appointment-date="<?php echo date('Y-m-d\TH:i', strtotime($appointment['appointment_date'])); ?>"
                                                            data-appointment-notes="<?php echo htmlspecialchars($appointment['appointment_notes']); ?>"
                                                            title="Edit Appointment">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    
                                                    <!-- Cancel -->
                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to cancel this appointment?');">
                                                        <input type="hidden" name="appointment_id" value="<?php echo $appointment['appointment_id']; ?>">
                                                        <button type="submit" name="cancel_appointment" class="btn-icon btn-cancel" title="Cancel Appointment">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </form>
                                                <?php elseif($appointment['appointment_status'] == 'cancelled'): ?>
                                                    <!-- Restore -->
                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to restore this appointment?');">
                                                        <input type="hidden" name="appointment_id" value="<?php echo $appointment['appointment_id']; ?>">
                                                        <button type="submit" name="restore_appointment" class="btn-icon btn-restore" title="Restore Appointment">
                                                            <i class="fas fa-undo"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="no-appointments">
                        <i class="fas fa-calendar-times"></i>
                        <h4>No Appointments Found</h4>
                        <p>You haven't booked any services yet. Get started by booking your first service!</p>
                        <button class="btn book-service" <?php echo $vehicles_count == 0 ? 'disabled' : ''; ?>>
                            <i class="fas fa-tools"></i> Book First Service
                        </button>
                        <?php if($vehicles_count == 0): ?>
                        <p style="color: #dc3545; margin-top: 10px;">
                            <i class="fas fa-exclamation-circle"></i> You need to add a vehicle first
                        </p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Booking Modal -->
    <div class="booking-modal" id="bookingModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Book Service</h3>
                <button class="close-modal">&times;</button>
            </div>
            <form method="POST" id="bookingForm">
                <input type="hidden" name="service_id" id="modal_service_id">
                
                <div class="form-group">
                    <label for="vehicle_id">Select Vehicle</label>
                    <select class="form-control" name="vehicle_id" id="vehicle_id" required>
                        <option value="">-- Select Vehicle --</option>
                        <?php
                        mysqli_data_seek($vehicles_result, 0);
                        if($vehicles_count > 0):
                            while($vehicle = mysqli_fetch_assoc($vehicles_result)): 
                        ?>
                            <option value="<?php echo $vehicle['vehicle_id']; ?>">
                                <?php echo htmlspecialchars($vehicle['vehicle_model']); ?> (<?php echo htmlspecialchars($vehicle['vehicle_license_plate']); ?>)
                            </option>
                        <?php 
                            endwhile;
                        else:
                        ?>
                            <option value="">No vehicles available - Please add a vehicle first</option>
                        <?php endif; ?>
                    </select>
                    <?php if($vehicles_count == 0): ?>
                    <p style="color: #dc3545; font-size: 0.9em; margin-top: 5px;">
                        <i class="fas fa-exclamation-circle"></i> You need to <a href="vehicles.php" style="color: #dc3545;">add a vehicle</a> first
                    </p>
                    <?php endif; ?>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="appointment_date">Preferred Date</label>
                        <input type="date" class="form-control" name="appointment_date" id="appointment_date" required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="appointment_time">Preferred Time</label>
                        <input type="time" class="form-control" name="appointment_time" id="appointment_time" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="appointment_notes">Additional Notes (Optional)</label>
                    <textarea class="form-control" name="appointment_notes" id="appointment_notes" rows="3" placeholder="Any specific requirements or issues..."></textarea>
                </div>
                
                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" name="book_service" class="btn btn-success" style="flex: 1;" <?php echo $vehicles_count == 0 ? 'disabled' : ''; ?>>
                        <i class="fas fa-check"></i> Confirm Booking
                    </button>
                    <button type="button" class="btn btn-outline close-modal" style="flex: 1;">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
                
                <?php if($vehicles_count == 0): ?>
                <div style="background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 5px; padding: 10px; margin-top: 15px;">
                    <i class="fas fa-exclamation-triangle"></i> 
                    <strong>No vehicles found.</strong> Please <a href="vehicles.php" style="color: #856404;">add a vehicle</a> to book services.
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Edit Appointment Modal -->
    <div class="booking-modal" id="editAppointmentModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Edit Appointment</h3>
                <button class="close-edit-modal">&times;</button>
            </div>
            <form method="POST" id="editAppointmentForm">
                <input type="hidden" name="appointment_id" id="edit_appointment_id">
                
                <div class="form-group">
                    <label for="edit_appointment_datetime">Date & Time</label>
                    <input type="datetime-local" class="form-control" name="appointment_date" id="edit_appointment_datetime" required>
                </div>
                
                <div class="form-group">
                    <label for="edit_appointment_notes">Additional Notes (Optional)</label>
                    <textarea class="form-control" name="appointment_notes" id="edit_appointment_notes" rows="3" placeholder="Any specific requirements or issues..."></textarea>
                </div>
                
                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" name="update_appointment" class="btn btn-success" style="flex: 1;">
                        <i class="fas fa-save"></i> Update Appointment
                    </button>
                    <button type="button" class="btn btn-outline close-edit-modal" style="flex: 1;">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Appointment Details Modal -->
    <div class="appointment-details-modal" id="appointmentDetailsModal">
        <div class="appointment-details-content">
            <div class="modal-header">
                <h3 class="modal-title">Appointment Details</h3>
                <button class="close-details-modal">&times;</button>
            </div>
            
            <div id="appointmentDetailsContent">
                <!-- Appointment details will be loaded here via JavaScript -->
            </div>
            
            <div style="margin-top: 20px; text-align: center;">
                <button type="button" class="btn btn-outline close-details-modal">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
        </div>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        // Initialize the main map
        let map, marker;
        const defaultLat = -1.2921;
        const defaultLng = 36.8219;
        
        function initMap() {
            let initialLat = document.getElementById('latitude').value || defaultLat;
            let initialLng = document.getElementById('longitude').value || defaultLng;
            
            map = L.map('map').setView([initialLat, initialLng], 13);
            
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(map);
            
            if (document.getElementById('latitude').value && document.getElementById('longitude').value) {
                marker = L.marker([initialLat, initialLng]).addTo(map)
                    .bindPopup('Your current saved location<br><small>Click elsewhere to change</small>')
                    .openPopup();
                enableSaveButton();
                showLocationPreview();
            }
            
            map.on('click', function(e) {
                const { lat, lng } = e.latlng;
                updateLocation(lat, lng);
            });
        }
        
        function updateLocation(lat, lng) {
            document.getElementById('latitude').value = lat.toFixed(6);
            document.getElementById('longitude').value = lng.toFixed(6);
            
            if (marker) {
                map.removeLayer(marker);
            }
            
            marker = L.marker([lat, lng]).addTo(map)
                .bindPopup('Your selected location<br><small>Click "Save Location" to store in database</small>')
                .openPopup();
            
            enableSaveButton();
            reverseGeocode(lat, lng);
        }
        
        function reverseGeocode(lat, lng) {
            document.getElementById('location_name').value = "Getting address...";
            document.getElementById('location_info').innerHTML = '<div class="loading">Fetching location details...</div>';
            document.getElementById('location_details').style.display = 'block';
            
            fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`)
                .then(response => response.json())
                .then(data => {
                    if (data && data.display_name) {
                        const address = data.address || {};
                        const placeName = data.display_name;
                        
                        // Parse the address to get location details
                        const locationDetails = parseLocationDetails(address, placeName);
                        
                        document.getElementById('location_name').value = locationDetails.fullAddress;
                        
                        showLocationPreview(locationDetails.fullAddress, lat, lng);
                        
                        updateLocationDetails(locationDetails, lat, lng);
                    } else {
                        const fallbackAddress = `Location at ${lat.toFixed(4)}, ${lng.toFixed(4)}`;
                        document.getElementById('location_name').value = fallbackAddress;
                        showLocationPreview(fallbackAddress, lat, lng);
                    }
                })
                .catch(error => {
                    console.error('Error reverse geocoding:', error);
                    const fallbackAddress = `Location at ${lat.toFixed(4)}, ${lng.toFixed(4)}`;
                    document.getElementById('location_name').value = fallbackAddress;
                    showLocationPreview(fallbackAddress, lat, lng);
                });
        }
        
        function parseLocationDetails(address, fullAddress) {
            // Extract location components from OpenStreetMap address object
            const county = address.county || address.state || '';
            const city = address.city || address.town || address.village || '';
            const suburb = address.suburb || '';
            const neighbourhood = address.neighbourhood || '';
            const road = address.road || '';
            const postcode = address.postcode || '';
            
            // Create a meaningful location name
            let locationName = '';
            if (city) {
                locationName = city;
                if (suburb) locationName += `, ${suburb}`;
                if (road) locationName += `, ${road}`;
            } else if (suburb) {
                locationName = suburb;
                if (road) locationName += `, ${road}`;
            } else if (neighbourhood) {
                locationName = neighbourhood;
                if (road) locationName += `, ${road}`;
            } else if (road) {
                locationName = road;
            } else {
                locationName = fullAddress.split(',')[0] || 'Selected Location';
            }
            
            return {
                fullAddress: fullAddress,
                locationName: locationName,
                county: county,
                city: city,
                suburb: suburb,
                neighbourhood: neighbourhood,
                road: road,
                postcode: postcode
            };
        }
        
        function showLocationPreview(address, lat, lng) {
            const preview = document.getElementById('locationPreview');
            const info = document.getElementById('selectedLocationInfo');
            
            info.innerHTML = `
                <p><strong>Address:</strong> ${address}</p>
                <p><strong>Coordinates:</strong> ${lat.toFixed(6)}, ${lng.toFixed(6)}</p>
            `;
            
            preview.classList.add('active');
        }
        
        function updateLocationDetails(locationDetails, lat, lng) {
            const locationInfo = document.getElementById('location_info');
            
            locationInfo.innerHTML = `
                <div class="location-item"><strong>Location Name:</strong> ${locationDetails.locationName}</div>
                <div class="location-item"><strong>County:</strong> ${locationDetails.county || 'Not specified'}</div>
                <div class="location-item"><strong>City/Town:</strong> ${locationDetails.city || 'Not specified'}</div>
                <div class="location-item"><strong>Suburb:</strong> ${locationDetails.suburb || 'Not specified'}</div>
                <div class="location-item"><strong>Neighbourhood:</strong> ${locationDetails.neighbourhood || 'Not specified'}</div>
                <div class="location-item"><strong>Road:</strong> ${locationDetails.road || 'Not specified'}</div>
                <div class="location-item"><strong>Postcode:</strong> ${locationDetails.postcode || 'Not specified'}</div>
                <div class="location-item"><strong>Coordinates:</strong> ${lat.toFixed(6)}, ${lng.toFixed(6)}</div>
                <div class="location-item" style="margin-top: 10px; font-size: 0.85em; color: #666;">
                    <strong>Full Address:</strong> ${locationDetails.fullAddress}
                </div>
            `;
            document.getElementById('location_details').style.display = 'block';
        }
        
        function enableSaveButton() {
            document.getElementById('saveLocationBtn').disabled = false;
        }
        
        function disableSaveButton() {
            document.getElementById('saveLocationBtn').disabled = true;
        }
        
        function getCurrentLocation() {
            if (navigator.geolocation) {
                document.getElementById('location_info').innerHTML = '<div class="loading">Getting your current location...</div>';
                document.getElementById('location_details').style.display = 'block';
                
                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        
                        map.setView([lat, lng], 15);
                        updateLocation(lat, lng);
                    },
                    function(error) {
                        let errorMessage = 'Unable to get current location. ';
                        switch(error.code) {
                            case error.PERMISSION_DENIED:
                                errorMessage += 'Location access was denied.';
                                break;
                            case error.POSITION_UNAVAILABLE:
                                errorMessage += 'Location information is unavailable.';
                                break;
                            case error.TIMEOUT:
                                errorMessage += 'Location request timed out.';
                                break;
                            default:
                                errorMessage += 'An unknown error occurred.';
                                break;
                        }
                        document.getElementById('location_info').innerHTML = `<div style="color: red;">${errorMessage}</div>`;
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 10000,
                        maximumAge: 60000
                    }
                );
            } else {
                alert('Geolocation is not supported by your browser. Please select location manually on the map.');
            }
        }
        
        function clearMapLocation() {
            document.getElementById('location_name').value = '';
            document.getElementById('latitude').value = '';
            document.getElementById('longitude').value = '';
            document.getElementById('locationPreview').classList.remove('active');
            document.getElementById('location_details').style.display = 'none';
            disableSaveButton();
            
            if (marker) {
                map.removeLayer(marker);
                marker = null;
            }
            
            map.setView([defaultLat, defaultLng], 13);
        }

        function searchPlace() {
            const query = document.getElementById('place_search').value.trim();
            if (!query) {
                alert('Please enter a place name to search');
                return;
            }

            document.getElementById('location_info').innerHTML = '<div class="loading">Searching for location...</div>';
            document.getElementById('location_details').style.display = 'block';

            fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(query)}&addressdetails=1&limit=5&countrycodes=ke`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(results => {
                    if (results && results.length > 0) {
                        const result = results[0];
                        const lat = parseFloat(result.lat);
                        const lng = parseFloat(result.lon);
                        
                        console.log('Search result:', result);

                        map.setView([lat, lng], 15);
                        updateLocation(lat, lng);
                        
                        document.getElementById('place_search').value = '';
                    } else {
                        document.getElementById('location_info').innerHTML = 
                            '<div style="color: red;">Location not found. Please try a different search term.</div>';
                    }
                })
                .catch(error => {
                    console.error('Search error:', error);
                    document.getElementById('location_info').innerHTML = 
                        '<div style="color: red;">Error searching for location. Please check your connection and try again.</div>';
                });
        }

        // Toggle notes display
        function toggleNotes(element) {
            const fullNotes = element.getAttribute('data-full-notes');
            const notesContainer = element.parentNode;
            
            // Check if full notes are already displayed
            const existingFullNotes = notesContainer.querySelector('.notes-full');
            if (existingFullNotes) {
                existingFullNotes.remove();
                return;
            }
            
            // Create and display full notes
            const fullNotesElement = document.createElement('div');
            fullNotesElement.className = 'notes-full';
            fullNotesElement.innerHTML = `<strong>Full Notes:</strong><br>${fullNotes}`;
            notesContainer.appendChild(fullNotesElement);
        }

        // Load appointment details
        function loadAppointmentDetails(appointmentId) {
            fetch(`get_appointment_details.php?id=${appointmentId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        displayAppointmentDetails(data.appointment);
                    } else {
                        alert('Error loading appointment details: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    // Fallback: Show basic details from the page
                    const row = document.querySelector(`[data-appointment-id="${appointmentId}"]`).closest('tr');
                    if (row) {
                        const cells = row.querySelectorAll('td');
                        const basicDetails = {
                            service_name: cells[0].textContent,
                            vehicle_model: cells[1].textContent,
                            appointment_date: cells[2].textContent,
                            appointment_status: cells[3].querySelector('.status-badge').textContent.toLowerCase(),
                            appointment_notes: cells[4].textContent
                        };
                        displayBasicAppointmentDetails(basicDetails);
                    } else {
                        alert('Error loading appointment details. Please try again.');
                    }
                });
        }

        // Display basic appointment details (fallback)
        function displayBasicAppointmentDetails(details) {
            const content = document.getElementById('appointmentDetailsContent');
            const statusClass = `status-${details.appointment_status}`;
            
            content.innerHTML = `
                <div class="detail-row">
                    <div class="detail-label">Service:</div>
                    <div class="detail-value">${details.service_name}</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Vehicle:</div>
                    <div class="detail-value">${details.vehicle_model}</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Date & Time:</div>
                    <div class="detail-value">${details.appointment_date}</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Status:</div>
                    <div class="detail-value"><span class="status-badge ${statusClass}">${details.appointment_status}</span></div>
                </div>
                ${details.appointment_notes && details.appointment_notes !== 'No notes' ? `
                <div class="detail-row">
                    <div class="detail-label">Notes:</div>
                    <div class="detail-value">${details.appointment_notes}</div>
                </div>
                ` : ''}
                <div class="detail-row">
                    <div class="detail-label">Note:</div>
                    <div class="detail-value" style="color: #666; font-size: 0.9em;">
                        Some details may not be available offline
                    </div>
                </div>
            `;
            
            document.getElementById('appointmentDetailsModal').classList.add('active');
        }

        // Display appointment details in modal
        function displayAppointmentDetails(appointment) {
            const content = document.getElementById('appointmentDetailsContent');
            const statusClass = `status-${appointment.appointment_status}`;
            
            content.innerHTML = `
                <div class="detail-row">
                    <div class="detail-label">Service:</div>
                    <div class="detail-value">${appointment.service_name}</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Vehicle:</div>
                    <div class="detail-value">${appointment.vehicle_model} (${appointment.vehicle_license_plate})</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Date & Time:</div>
                    <div class="detail-value">${new Date(appointment.appointment_date).toLocaleString()}</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Status:</div>
                    <div class="detail-value"><span class="status-badge ${statusClass}">${appointment.appointment_status}</span></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Price:</div>
                    <div class="detail-value">Ksh ${parseFloat(appointment.service_price).toFixed(2)}</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Vehicle Year:</div>
                    <div class="detail-value">${appointment.vehicle_year}</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Vehicle Color:</div>
                    <div class="detail-value">${appointment.vehicle_color || 'N/A'}</div>
                </div>
                ${appointment.appointment_notes ? `
                <div class="detail-row">
                    <div class="detail-label">Notes:</div>
                    <div class="detail-value">${appointment.appointment_notes}</div>
                </div>
                ` : ''}
                <div class="detail-row">
                    <div class="detail-label">Booked On:</div>
                    <div class="detail-value">${new Date(appointment.created_at).toLocaleString()}</div>
                </div>
            `;
            
            document.getElementById('appointmentDetailsModal').classList.add('active');
        }

        // Initialize when page loads
        document.addEventListener('DOMContentLoaded', function() {
            initMap();
            setupEventListeners();
            attemptAutoLocation();
            
            // Set minimum date for appointment booking to today
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('appointment_date').min = today;
            
            // Set default time to next hour
            const nextHour = new Date();
            nextHour.setHours(nextHour.getHours() + 1);
            nextHour.setMinutes(0);
            document.getElementById('appointment_time').value = nextHour.toTimeString().substring(0, 5);
        });

        function setupEventListeners() {
            // Location component event listeners
            document.getElementById('get-current-location').addEventListener('click', getCurrentLocation);
            document.getElementById('clear-map').addEventListener('click', clearMapLocation);
            document.getElementById('search_button').addEventListener('click', searchPlace);
            
            document.getElementById('place_search').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    searchPlace();
                }
            });

            document.getElementById('locationForm').addEventListener('submit', function(e) {
                const lat = document.getElementById('latitude').value;
                const lng = document.getElementById('longitude').value;
                const locationName = document.getElementById('location_name').value;
                
                if (!lat || !lng) {
                    e.preventDefault();
                    alert('Please select a location on the map first.');
                    return false;
                }
                
                if (!locationName || locationName === 'Getting address...') {
                    e.preventDefault();
                    alert('Please wait for the address to be loaded or enter a location name.');
                    return false;
                }
                
                return true;
            });

            // Booking modal functionality
            document.querySelectorAll('.book-service').forEach(button => {
                button.addEventListener('click', function() {
                    if (this.disabled) {
                        alert('Please add a vehicle first before booking services.');
                        window.location.href = 'vehicles.php';
                        return;
                    }
                    const serviceId = this.getAttribute('data-service-id');
                    const serviceName = this.getAttribute('data-service-name');
                    openBookingModal(serviceId, serviceName);
                });
            });
            
            document.querySelectorAll('.book-for-vehicle').forEach(button => {
                button.addEventListener('click', function() {
                    if (this.disabled) {
                        alert('Please add a vehicle first before booking services.');
                        window.location.href = 'vehicles.php';
                        return;
                    }
                    const vehicleId = this.getAttribute('data-vehicle-id');
                    document.getElementById('vehicle_id').value = vehicleId;
                    document.querySelector('.modal-title').textContent = 'Book Service for Vehicle';
                    document.getElementById('bookingModal').classList.add('active');
                });
            });
            
            document.querySelectorAll('.close-modal').forEach(button => {
                button.addEventListener('click', closeBookingModal);
            });
            
            document.getElementById('bookingModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeBookingModal();
                }
            });
            
            document.getElementById('bookingForm').addEventListener('submit', function(e) {
                const appointmentDate = document.getElementById('appointment_date').value;
                const appointmentTime = document.getElementById('appointment_time').value;
                
                if (!appointmentDate || !appointmentTime) {
                    e.preventDefault();
                    alert('Please select both date and time');
                    return false;
                }
                
                // Validation passed, allow form submission
                return true;
            });

            // Edit appointment modal functionality
            document.querySelectorAll('.btn-edit').forEach(button => {
                button.addEventListener('click', function() {
                    const appointmentId = this.getAttribute('data-appointment-id');
                    const appointmentDateTime = this.getAttribute('data-appointment-date');
                    const appointmentNotes = this.getAttribute('data-appointment-notes');
                    
                    openEditAppointmentModal(appointmentId, appointmentDateTime, appointmentNotes);
                });
            });
            
            document.querySelectorAll('.close-edit-modal').forEach(button => {
                button.addEventListener('click', closeEditAppointmentModal);
            });
            
            document.getElementById('editAppointmentModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeEditAppointmentModal();
                }
            });

            // Appointment details modal functionality
            document.querySelectorAll('.view-appointment-details').forEach(button => {
                button.addEventListener('click', function() {
                    const appointmentId = this.getAttribute('data-appointment-id');
                    loadAppointmentDetails(appointmentId);
                });
            });
            
            document.querySelectorAll('.close-details-modal').forEach(button => {
                button.addEventListener('click', closeAppointmentDetailsModal);
            });
            
            document.getElementById('appointmentDetailsModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeAppointmentDetailsModal();
                }
            });
        }

        function attemptAutoLocation() {
            const latField = document.getElementById('latitude');
            const lngField = document.getElementById('longitude');
            
            if ((!latField.value || !lngField.value) && navigator.geolocation) {
                setTimeout(() => {
                    if (confirm('Would you like to use your current location for faster service?')) {
                        getCurrentLocation();
                    }
                }, 1500);
            }
        }
        
        function openBookingModal(serviceId, serviceName) {
            document.getElementById('modal_service_id').value = serviceId;
            document.querySelector('.modal-title').textContent = `Book ${serviceName}`;
            document.getElementById('bookingModal').classList.add('active');
            
            // Reset form
            document.getElementById('vehicle_id').selectedIndex = 0;
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('appointment_date').value = today;
            
            const nextHour = new Date();
            nextHour.setHours(nextHour.getHours() + 1);
            nextHour.setMinutes(0);
            document.getElementById('appointment_time').value = nextHour.toTimeString().substring(0, 5);
            document.getElementById('appointment_notes').value = '';
        }
        
        function closeBookingModal() {
            document.getElementById('bookingModal').classList.remove('active');
        }
        
        function openEditAppointmentModal(appointmentId, appointmentDateTime, appointmentNotes) {
            document.getElementById('edit_appointment_id').value = appointmentId;
            document.getElementById('edit_appointment_datetime').value = appointmentDateTime;
            document.getElementById('edit_appointment_notes').value = appointmentNotes || '';
            
            const minDateTime = new Date();
            minDateTime.setMinutes(minDateTime.getMinutes() + 30);
            document.getElementById('edit_appointment_datetime').min = minDateTime.toISOString().slice(0, 16);
            
            document.getElementById('editAppointmentModal').classList.add('active');
        }
        
        function closeEditAppointmentModal() {
            document.getElementById('editAppointmentModal').classList.remove('active');
        }
        
        function closeAppointmentDetailsModal() {
            document.getElementById('appointmentDetailsModal').classList.remove('active');
        }
    </script>
</body>
</html>