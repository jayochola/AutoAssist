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

// Handle export requests
if (isset($_GET['export'])) {
    $export_type = $_GET['export'];
    $start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
    $end_date = $_GET['end_date'] ?? date('Y-m-d');
    
    // Get driver's requests for the period
    $requests_query = "SELECT 
        a.appointment_id,
        DATE_FORMAT(a.appointment_date, '%Y-%m-%d') as appointment_date,
        DATE_FORMAT(a.appointment_created_at, '%Y-%m-%d %H:%i:%s') as created_at,
        a.appointment_status,
        a.appointment_notes,
        a.appointment_completed_at,
        s.service_name,
        s.service_price,
        s.service_duration,
        v.vehicle_model,
        v.vehicle_license_plate,
        u.user_name as mechanic_name,
        u.user_phone as mechanic_phone,
        u.user_email as mechanic_email,
        r.review_rating,
        r.review_comment,
        DATE_FORMAT(r.review_created_at, '%Y-%m-%d') as review_date
    FROM appointments a
    JOIN services s ON a.appointment_service_id = s.service_id
    JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
    LEFT JOIN users u ON a.appointment_mechanic_id = u.user_id
    LEFT JOIN job_reviews r ON a.appointment_id = r.review_appointment_id
    WHERE a.appointment_user_id = ?
    AND DATE(a.appointment_date) BETWEEN ? AND ?
    ORDER BY a.appointment_date DESC";
    
    $stmt = mysqli_prepare($conn, $requests_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
        mysqli_stmt_execute($stmt);
        $requests_result = mysqli_stmt_get_result($stmt);
        $requests = [];
        while ($row = mysqli_fetch_assoc($requests_result)) {
            $requests[] = $row;
        }
    }
    
    // Get summary data
    $summary_query = "SELECT 
        COUNT(*) as total_requests,
        SUM(CASE WHEN a.appointment_status = 'pending' THEN 1 ELSE 0 END) as pending_requests,
        SUM(CASE WHEN a.appointment_status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_requests,
        SUM(CASE WHEN a.appointment_status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_requests,
        SUM(CASE WHEN a.appointment_status = 'completed' THEN 1 ELSE 0 END) as completed_requests,
        SUM(CASE WHEN a.appointment_status LIKE 'cancelled%' THEN 1 ELSE 0 END) as cancelled_requests,
        SUM(CASE WHEN a.appointment_status = 'completed' THEN s.service_price ELSE 0 END) as total_spent
    FROM appointments a
    JOIN services s ON a.appointment_service_id = s.service_id
    WHERE a.appointment_user_id = ?
    AND DATE(a.appointment_date) BETWEEN ? AND ?";
    
    $stmt = mysqli_prepare($conn, $summary_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
        mysqli_stmt_execute($stmt);
        $summary_result = mysqli_stmt_get_result($stmt);
        $summary = mysqli_fetch_assoc($summary_result);
    }
    
    // Get vehicle count
    $vehicle_query = "SELECT COUNT(*) as vehicle_count FROM vehicles WHERE vehicle_user_id = ?";
    $stmt = mysqli_prepare($conn, $vehicle_query);
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $vehicle_result = mysqli_stmt_get_result($stmt);
    $vehicle_count = mysqli_fetch_assoc($vehicle_result)['vehicle_count'];
    
    // Export based on type
    switch ($export_type) {
        case 'csv':
            exportToCSV($requests, $summary, $vehicle_count, $start_date, $end_date);
            break;
        case 'excel':
            exportToExcel($requests, $summary, $vehicle_count, $start_date, $end_date);
            break;
    }
    exit();
}


$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'overview';

// Get all driver statistics
$stats = [
    'total_requests' => 0,
    'pending_requests' => 0,
    'confirmed_requests' => 0,
    'in_progress_requests' => 0,
    'completed_requests' => 0,
    'cancelled_requests' => 0,
    'total_spent' => 0,
    'avg_rating_given' => 0,
    'vehicle_count' => 0
];

// Total requests
$total_requests_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_user_id = ?";
$stmt = mysqli_prepare($conn, $total_requests_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats['total_requests'] = $result ? mysqli_fetch_assoc($result)['count'] : 0;

// Pending requests
$pending_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_user_id = ? AND appointment_status = 'pending'";
$stmt = mysqli_prepare($conn, $pending_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats['pending_requests'] = $result ? mysqli_fetch_assoc($result)['count'] : 0;

// Confirmed requests
$confirmed_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_user_id = ? AND appointment_status = 'confirmed'";
$stmt = mysqli_prepare($conn, $confirmed_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats['confirmed_requests'] = $result ? mysqli_fetch_assoc($result)['count'] : 0;

// In progress requests
$in_progress_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_user_id = ? AND appointment_status = 'in_progress'";
$stmt = mysqli_prepare($conn, $in_progress_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats['in_progress_requests'] = $result ? mysqli_fetch_assoc($result)['count'] : 0;

// Completed requests
$completed_query = "SELECT COUNT(*) as count, COALESCE(SUM(s.service_price), 0) as total_spent
                   FROM appointments a
                   JOIN services s ON a.appointment_service_id = s.service_id
                   WHERE a.appointment_user_id = ? AND a.appointment_status = 'completed'";
$stmt = mysqli_prepare($conn, $completed_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if ($result && $row = mysqli_fetch_assoc($result)) {
    $stats['completed_requests'] = $row['count'];
    $stats['total_spent'] = $row['total_spent'];
}

// Cancelled requests
$cancelled_query = "SELECT COUNT(*) as count FROM appointments WHERE appointment_user_id = ? AND appointment_status LIKE 'cancelled%'";
$stmt = mysqli_prepare($conn, $cancelled_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats['cancelled_requests'] = $result ? mysqli_fetch_assoc($result)['count'] : 0;

// Average rating given
$avg_rating_query = "SELECT COALESCE(AVG(r.review_rating), 0) as avg_rating
                    FROM job_reviews r
                    JOIN appointments a ON r.review_appointment_id = a.appointment_id
                    WHERE a.appointment_user_id = ?";
$stmt = mysqli_prepare($conn, $avg_rating_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats['avg_rating_given'] = $result ? round(mysqli_fetch_assoc($result)['avg_rating'], 1) : 0;

// Vehicle count
$vehicle_query = "SELECT COUNT(*) as count FROM vehicles WHERE vehicle_user_id = ?";
$stmt = mysqli_prepare($conn, $vehicle_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats['vehicle_count'] = $result ? mysqli_fetch_assoc($result)['count'] : 0;

// Get detailed requests for the selected period
$detailed_requests_query = "SELECT 
    a.appointment_id,
    a.appointment_date,
    a.appointment_status,
    a.appointment_notes,
    a.appointment_completed_at,
    s.service_name,
    s.service_price,
    s.service_duration,
    v.vehicle_model,
    v.vehicle_license_plate,
    u.user_name as mechanic_name,
    u.user_phone as mechanic_phone,
    r.review_rating,
    r.review_comment,
    r.review_created_at as review_date
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
LEFT JOIN users u ON a.appointment_mechanic_id = u.user_id
LEFT JOIN job_reviews r ON a.appointment_id = r.review_appointment_id
WHERE a.appointment_user_id = ?
AND DATE(a.appointment_date) BETWEEN ? AND ?
ORDER BY a.appointment_date DESC";

$stmt = mysqli_prepare($conn, $detailed_requests_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $detailed_requests_result = mysqli_stmt_get_result($stmt);
} else {
    $detailed_requests_result = false;
}

// Get pending requests specifically
$pending_requests_query = "SELECT 
    a.*,
    s.service_name,
    s.service_price,
    v.vehicle_model,
    v.vehicle_license_plate
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
WHERE a.appointment_user_id = ?
AND a.appointment_status = 'pending'
AND DATE(a.appointment_date) BETWEEN ? AND ?
ORDER BY a.appointment_date ASC";

$stmt = mysqli_prepare($conn, $pending_requests_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $pending_requests_result = mysqli_stmt_get_result($stmt);
} else {
    $pending_requests_result = false;
}

// Get service type breakdown
$service_breakdown_query = "SELECT 
    s.service_name,
    COUNT(*) as request_count,
    SUM(s.service_price) as total_spent,
    AVG(CASE WHEN a.appointment_status = 'completed' THEN s.service_duration ELSE NULL END) as avg_duration
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
WHERE a.appointment_user_id = ?
AND DATE(a.appointment_date) BETWEEN ? AND ?
GROUP BY s.service_id
ORDER BY request_count DESC";

$stmt = mysqli_prepare($conn, $service_breakdown_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $service_breakdown_result = mysqli_stmt_get_result($stmt);
} else {
    $service_breakdown_result = false;
}

// Get monthly spending trend
$monthly_spending_query = "SELECT 
    DATE_FORMAT(a.appointment_date, '%Y-%m') as month,
    COUNT(*) as request_count,
    SUM(CASE WHEN a.appointment_status = 'completed' THEN s.service_price ELSE 0 END) as monthly_spent
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
WHERE a.appointment_user_id = ?
AND DATE(a.appointment_date) BETWEEN ? AND ?
GROUP BY DATE_FORMAT(a.appointment_date, '%Y-%m')
ORDER BY month DESC";

$stmt = mysqli_prepare($conn, $monthly_spending_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $monthly_spending_result = mysqli_stmt_get_result($stmt);
} else {
    $monthly_spending_result = false;
}

// Get vehicle usage statistics
$vehicle_usage_query = "SELECT 
    v.vehicle_model,
    v.vehicle_license_plate,
    COUNT(*) as service_count,
    SUM(CASE WHEN a.appointment_status = 'completed' THEN s.service_price ELSE 0 END) as total_spent
FROM appointments a
JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
JOIN services s ON a.appointment_service_id = s.service_id
WHERE a.appointment_user_id = ?
AND DATE(a.appointment_date) BETWEEN ? AND ?
GROUP BY v.vehicle_id
ORDER BY service_count DESC";

$stmt = mysqli_prepare($conn, $vehicle_usage_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $vehicle_usage_result = mysqli_stmt_get_result($stmt);
} else {
    $vehicle_usage_result = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Reports - AutoAssist</title>
    <link rel="stylesheet" href="driver.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .reports-container {
            padding: 20px;
        }
        
        .report-header {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: relative;
        }
        
        .date-filter {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .filter-form {
            display: flex;
            gap: 15px;
            align-items: flex-end;
            flex-wrap: wrap;
        }
        
        .form-group {
            flex: 1;
            min-width: 200px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #2c3e50;
        }
        
        .form-control {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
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
        
        .btn-info {
            background: #17a2b8;
            color: white;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .export-buttons {
            margin-top: 10px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .summary-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            text-align: center;
            border-top: 4px solid #3498db;
            transition: transform 0.3s;
        }
        
        .summary-card:hover {
            transform: translateY(-5px);
        }
        
        .summary-card.pending {
            border-top-color: #f39c12;
        }
        
        .summary-card.completed {
            border-top-color: #27ae60;
        }
        
        .summary-card.spent {
            border-top-color: #9b59b6;
        }
        
        .summary-card.vehicles {
            border-top-color: #e74c3c;
        }
        
        .summary-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #2c3e50;
            margin: 10px 0;
        }
        
        .summary-label {
            color: #7f8c8d;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .summary-unit {
            font-size: 1rem;
            color: #3498db;
            font-weight: normal;
        }
        
        .charts-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .chart-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
        }
        
        .chart-title {
            font-size: 1.2rem;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f5f5f5;
        }
        
        .requests-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .table-header {
            padding: 20px;
            background: #f8f9fa;
            border-bottom: 2px solid #eee;
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: bold;
            color: #2c3e50;
            border-bottom: 2px solid #eee;
        }
        
        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }
        
        tr:hover {
            background: #f9f9f9;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1ecf1; color: #0c5460; }
        .status-in_progress { background: #d4edda; color: #155724; }
        .status-completed { background: #e2e3e5; color: #383d41; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .rating-stars {
            color: #f39c12;
        }
        
        .no-data {
            text-align: center;
            padding: 40px;
            color: #7f8c8d;
        }
        
        .no-data i {
            font-size: 3rem;
            margin-bottom: 20px;
            color: #bdc3c7;
        }
        
        .print-btn {
            float: right;
            margin-top: 10px;
        }
        
        .tab-navigation {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #f5f5f5;
            padding-bottom: 10px;
        }
        
        .tab-btn {
            padding: 10px 20px;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            cursor: pointer;
            font-weight: bold;
            color: #666;
            transition: all 0.3s;
        }
        
        .tab-btn.active {
            color: #3498db;
            border-bottom-color: #3498db;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        .pending-requests-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .request-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #f39c12;
        }
        
        .request-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .request-title {
            font-size: 1.1rem;
            font-weight: bold;
            color: #2c3e50;
            margin: 0;
        }
        
        .request-details {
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
            min-width: 120px;
        }
        
        .detail-value {
            color: #2c3e50;
        }
        
        .price-tag {
            font-size: 1.2rem;
            font-weight: bold;
            color: #27ae60;
            margin: 10px 0;
            text-align: right;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid #3498db;
            color: #3498db;
        }
        
        @media print {
            .sidebar, .date-filter, .print-btn, .action-buttons, .export-buttons {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .tab-navigation {
                display: none;
            }
            
            .tab-content {
                display: block !important;
            }
        }
        
        @media (max-width: 768px) {
            .charts-container {
                grid-template-columns: 1fr;
            }
            
            .chart-card {
                padding: 15px;
            }
            
            .summary-cards {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .pending-requests-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-form {
                flex-direction: column;
            }
            
            .form-group {
                min-width: 100%;
            }
            
            .export-buttons {
                flex-direction: column;
            }
            
            .export-buttons .btn {
                width: 100%;
            }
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
                <a href="driver.php" class="nav-link">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="book_mechanic.php" class="nav-link">
                    <i class="fas fa-tools"></i> Book Mechanic
                </a>
                <a href="my_requests.php" class="nav-link">
                    <i class="fas fa-list"></i> My Requests
                </a>
                <a href="driver_reports.php" class="nav-link active">
                    <i class="fas fa-chart-bar"></i> Reports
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
                <?php endif; ?>
                <a href="logout.php" class="nav-link">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="reports-container">
                <!-- Report Header -->
                <div class="report-header">
                    <h1><i class="fas fa-chart-bar"></i> Driver Service Reports</h1>
                    <p>Track your service requests, spending, and vehicle maintenance history</p>
                    
                    <div class="export-buttons">
                        <a href="?export=csv&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" 
                           class="btn btn-success">
                            <i class="fas fa-file-csv"></i> Export to CSV
                        </a>
                        <a href="?export=excel&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" 
                           class="btn btn-warning">
                            <i class="fas fa-file-excel"></i> Export to Excel
                        </a>
                        <button onclick="window.print()" class="btn btn-info">
                            <i class="fas fa-print"></i> Print Report
                        </button>
                    </div>
                </div>

                <!-- Date Filter -->
                <div class="date-filter">
                    <form method="GET" action="driver_reports.php" class="filter-form">
                        <div class="form-group">
                            <label for="start_date">Start Date</label>
                            <input type="date" id="start_date" name="start_date" class="form-control" 
                                   value="<?php echo $start_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="end_date">End Date</label>
                            <input type="date" id="end_date" name="end_date" class="form-control" 
                                   value="<?php echo $end_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="report_type">Report Type</label>
                            <select id="report_type" name="report_type" class="form-control">
                                <option value="overview" <?php echo $report_type == 'overview' ? 'selected' : ''; ?>>Overview</option>
                                <option value="pending" <?php echo $report_type == 'pending' ? 'selected' : ''; ?>>Pending Requests</option>
                                <option value="completed" <?php echo $report_type == 'completed' ? 'selected' : ''; ?>>Completed Services</option>
                                <option value="spending" <?php echo $report_type == 'spending' ? 'selected' : ''; ?>>Spending Analysis</option>
                            </select>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Generate Report
                        </button>
                        
                        <button type="button" onclick="resetFilters()" class="btn">
                            <i class="fas fa-redo"></i> Reset
                        </button>
                    </form>
                </div>

                <!-- Tab Navigation -->
                <div class="tab-navigation">
                    <button class="tab-btn active" onclick="switchTab('summary')">
                        <i class="fas fa-chart-pie"></i> Summary
                    </button>
                    <button class="tab-btn" onclick="switchTab('pending')">
                        <i class="fas fa-clock"></i> Pending Requests
                        <span style="background: #f39c12; color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.8rem; margin-left: 5px;">
                            <?php echo $stats['pending_requests']; ?>
                        </span>
                    </button>
                    <button class="tab-btn" onclick="switchTab('history')">
                        <i class="fas fa-history"></i> Service History
                        <span style="background: #27ae60; color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.8rem; margin-left: 5px;">
                            <?php echo $stats['completed_requests']; ?>
                        </span>
                    </button>
                    <button class="tab-btn" onclick="switchTab('analytics')">
                        <i class="fas fa-chart-line"></i> Analytics
                    </button>
                </div>

                <!-- Summary Tab -->
                <div id="summary" class="tab-content active">
                    <!-- Summary Cards -->
                    <div class="summary-cards">
                        <div class="summary-card">
                            <div class="summary-label">Total Requests</div>
                            <div class="summary-number"><?php echo $stats['total_requests']; ?></div>
                            <p>All service requests made</p>
                        </div>
                        
                        <div class="summary-card pending">
                            <div class="summary-label">Pending Requests</div>
                            <div class="summary-number"><?php echo $stats['pending_requests']; ?></div>
                            <p>Waiting for mechanic acceptance</p>
                        </div>
                        
                        <div class="summary-card">
                            <div class="summary-label">In Progress</div>
                            <div class="summary-number"><?php echo $stats['in_progress_requests']; ?></div>
                            <p>Currently being serviced</p>
                        </div>
                        
                        <div class="summary-card completed">
                            <div class="summary-label">Completed</div>
                            <div class="summary-number"><?php echo $stats['completed_requests']; ?></div>
                            <p>Successfully serviced</p>
                        </div>
                        
                        <div class="summary-card spent">
                            <div class="summary-label">Total Spent</div>
                            <div class="summary-number">
                                Kshs <?php echo number_format($stats['total_spent'], 2); ?>
                            </div>
                            <p>On completed services</p>
                        </div>
                        
                        <div class="summary-card">
                            <div class="summary-label">Avg. Rating Given</div>
                            <div class="summary-number"><?php echo $stats['avg_rating_given']; ?>/5</div>
                            <p>Your average rating to mechanics</p>
                        </div>
                        
                        <div class="summary-card vehicles">
                            <div class="summary-label">Vehicles</div>
                            <div class="summary-number"><?php echo $stats['vehicle_count']; ?></div>
                            <p>Registered vehicles</p>
                        </div>
                        
                        <div class="summary-card">
                            <div class="summary-label">Cancelled</div>
                            <div class="summary-number"><?php echo $stats['cancelled_requests']; ?></div>
                            <p>Cancelled requests</p>
                        </div>
                    </div>
                </div>

                <!-- Pending Requests Tab -->
                <div id="pending" class="tab-content">
                    <?php if($pending_requests_result && mysqli_num_rows($pending_requests_result) > 0): ?>
                        <div class="pending-requests-grid">
                            <?php while($request = mysqli_fetch_assoc($pending_requests_result)): ?>
                                <div class="request-card">
                                    <div class="request-header">
                                        <h4 class="request-title"><?php echo htmlspecialchars($request['service_name']); ?></h4>
                                        <span class="status-badge status-pending">Pending</span>
                                    </div>
                                    
                                    <div class="price-tag">
                                        Kshs <?php echo number_format($request['service_price'], 2); ?>
                                    </div>
                                    
                                    <div class="request-details">
                                        <div class="detail-row">
                                            <span class="detail-label">Vehicle:</span>
                                            <span class="detail-value">
                                                <?php echo htmlspecialchars($request['vehicle_model']); ?>
                                                (<?php echo htmlspecialchars($request['vehicle_license_plate']); ?>)
                                            </span>
                                        </div>
                                        <div class="detail-row">
                                            <span class="detail-label">Scheduled:</span>
                                            <span class="detail-value">
                                                <?php echo date('M j, Y g:i A', strtotime($request['appointment_date'])); ?>
                                            </span>
                                        </div>
                                        <div class="detail-row">
                                            <span class="detail-label">Requested:</span>
                                            <span class="detail-value">
                                                <?php echo date('M j, Y', strtotime($request['appointment_created_at'])); ?>
                                            </span>
                                        </div>
                                        <?php if($request['appointment_notes']): ?>
                                        <div class="detail-row">
                                            <span class="detail-label">Notes:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($request['appointment_notes']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="action-buttons">
                                        <form method="POST" action="driver.php" style="flex: 1;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $request['appointment_id']; ?>">
                                            <button type="submit" name="cancel_appointment" class="btn" 
                                                    onclick="return confirm('Are you sure you want to cancel this request?')">
                                                <i class="fas fa-times"></i> Cancel Request
                                            </button>
                                        </form>
                                        <a href="request_details.php?id=<?php echo $request['appointment_id']; ?>" class="btn btn-outline">
                                            <i class="fas fa-eye"></i> View Details
                                        </a>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-clock"></i>
                            <h3>No Pending Requests</h3>
                            <p>You don't have any pending service requests in the selected period.</p>
                            <a href="book_mechanic.php" class="btn btn-primary">
                                <i class="fas fa-tools"></i> Book a Service
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Service History Tab -->
                <div id="history" class="tab-content">
                    <?php if($detailed_requests_result && mysqli_num_rows($detailed_requests_result) > 0): ?>
                        <div class="requests-table">
                            <div class="table-header">
                                <h3><i class="fas fa-history"></i> Service History</h3>
                                <p>All your service requests from <?php echo date('M d, Y', strtotime($start_date)); ?> to <?php echo date('M d, Y', strtotime($end_date)); ?></p>
                            </div>
                            
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Service</th>
                                            <th>Vehicle</th>
                                            <th>Status</th>
                                            <th>Mechanic</th>
                                            <th>Price</th>
                                            <th>Rating</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($request = mysqli_fetch_assoc($detailed_requests_result)): ?>
                                            <tr>
                                                <td><?php echo date('M d, Y', strtotime($request['appointment_date'])); ?></td>
                                                <td><?php echo htmlspecialchars($request['service_name']); ?></td>
                                                <td><?php echo htmlspecialchars($request['vehicle_model']); ?></td>
                                                <td>
                                                    <span class="status-badge status-<?php echo $request['appointment_status']; ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $request['appointment_status'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if($request['mechanic_name']): ?>
                                                        <?php echo htmlspecialchars($request['mechanic_name']); ?>
                                                    <?php else: ?>
                                                        <span style="color: #95a5a6;">Not assigned</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="font-weight: bold; color: #27ae60;">
                                                    Kshs <?php echo number_format($request['service_price'], 2); ?>
                                                </td>
                                                <td>
                                                    <?php if($request['review_rating']): ?>
                                                        <div class="rating-stars">
                                                            <?php echo str_repeat('★', $request['review_rating']) . str_repeat('☆', 5 - $request['review_rating']); ?>
                                                        </div>
                                                        <small>(<?php echo $request['review_rating']; ?>/5)</small>
                                                    <?php else: ?>
                                                        <span style="color: #95a5a6;">No rating</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-history"></i>
                            <h3>No Service History</h3>
                            <p>No service requests found in the selected period.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Analytics Tab -->
                <div id="analytics" class="tab-content">
                    <!-- Charts -->
                    <div class="charts-container">
                        <!-- Service Type Breakdown Chart -->
                        <div class="chart-card">
                            <h3 class="chart-title"><i class="fas fa-chart-pie"></i> Service Type Breakdown</h3>
                            <canvas id="serviceChart" height="250"></canvas>
                        </div>
                        
                        <!-- Monthly Spending Chart -->
                        <div class="chart-card">
                            <h3 class="chart-title"><i class="fas fa-chart-line"></i> Monthly Spending</h3>
                            <canvas id="spendingChart" height="250"></canvas>
                        </div>
                        
                        <!-- Vehicle Usage Chart -->
                        <div class="chart-card">
                            <h3 class="chart-title"><i class="fas fa-car"></i> Vehicle Usage</h3>
                            <canvas id="vehicleChart" height="250"></canvas>
                        </div>
                        
                        <!-- Request Status Distribution -->
                        <div class="chart-card">
                            <h3 class="chart-title"><i class="fas fa-chart-bar"></i> Request Status Distribution</h3>
                            <div id="statusStats" style="padding: 20px;">
                                <p><strong>Pending:</strong> <?php echo $stats['pending_requests']; ?> requests</p>
                                <p><strong>Confirmed:</strong> <?php echo $stats['confirmed_requests']; ?> requests</p>
                                <p><strong>In Progress:</strong> <?php echo $stats['in_progress_requests']; ?> requests</p>
                                <p><strong>Completed:</strong> <?php echo $stats['completed_requests']; ?> requests</p>
                                <p><strong>Cancelled:</strong> <?php echo $stats['cancelled_requests']; ?> requests</p>
                                <p><strong>Completion Rate:</strong> 
                                    <?php 
                                    $completion_rate = $stats['total_requests'] > 0 ? 
                                        round(($stats['completed_requests'] / $stats['total_requests']) * 100, 1) : 0;
                                    echo $completion_rate; ?>%
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Service Breakdown Details -->
                    <div class="requests-table" style="margin-top: 30px;">
                        <div class="table-header">
                            <h3><i class="fas fa-cogs"></i> Service Type Analysis</h3>
                            <p>Breakdown by service type</p>
                        </div>
                        
                        <div class="table-container">
                            <?php if($service_breakdown_result && mysqli_num_rows($service_breakdown_result) > 0): ?>
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Service Type</th>
                                            <th>Requests</th>
                                            <th>Total Spent</th>
                                            <th>Avg. Duration</th>
                                            <th>% of Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $total_requests_all = $stats['total_requests'] ?: 1;
                                        $total_spent_all = $stats['total_spent'] ?: 1;
                                        while($service = mysqli_fetch_assoc($service_breakdown_result)): 
                                            $percentage_requests = ($service['request_count'] / $total_requests_all) * 100;
                                            $percentage_spent = ($service['total_spent'] / $total_spent_all) * 100;
                                        ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($service['service_name']); ?></td>
                                                <td><?php echo $service['request_count']; ?></td>
                                                <td style="font-weight: bold; color: #27ae60;">
                                                    Kshs <?php echo number_format($service['total_spent'], 2); ?>
                                                </td>
                                                <td><?php echo round($service['avg_duration'] ?? 0); ?> mins</td>
                                                <td>
                                                    <div style="background: #3498db; height: 20px; width: <?php echo $percentage_spent; ?>%; min-width: 20px; border-radius: 3px;"></div>
                                                    <small><?php echo round($percentage_spent, 1); ?>% of spending</small>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="no-data" style="padding: 20px;">
                                    <i class="fas fa-cogs"></i>
                                    <h3>No Service Data</h3>
                                    <p>No service breakdown available for the selected period.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Vehicle Usage Details -->
                    <div class="requests-table" style="margin-top: 30px;">
                        <div class="table-header">
                            <h3><i class="fas fa-car"></i> Vehicle Usage Analysis</h3>
                            <p>Breakdown by vehicle</p>
                        </div>
                        
                        <div class="table-container">
                            <?php if($vehicle_usage_result && mysqli_num_rows($vehicle_usage_result) > 0): ?>
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Vehicle</th>
                                            <th>Services</th>
                                            <th>Total Spent</th>
                                            <th>Avg. Cost</th>
                                            <th>Usage %</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $total_services_all = $stats['total_requests'] ?: 1;
                                        while($vehicle = mysqli_fetch_assoc($vehicle_usage_result)): 
                                            $percentage = ($vehicle['service_count'] / $total_services_all) * 100;
                                            $avg_cost = $vehicle['service_count'] > 0 ? 
                                                $vehicle['total_spent'] / $vehicle['service_count'] : 0;
                                        ?>
                                            <tr>
                                                <td>
                                                    <?php echo htmlspecialchars($vehicle['vehicle_model']); ?><br>
                                                    <small><?php echo htmlspecialchars($vehicle['vehicle_license_plate']); ?></small>
                                                </td>
                                                <td><?php echo $vehicle['service_count']; ?></td>
                                                <td style="font-weight: bold; color: #27ae60;">
                                                    Kshs <?php echo number_format($vehicle['total_spent'], 2); ?>
                                                </td>
                                                <td>Kshs <?php echo number_format($avg_cost, 2); ?></td>
                                                <td>
                                                    <div style="background: #e74c3c; height: 20px; width: <?php echo $percentage; ?>%; min-width: 20px; border-radius: 3px;"></div>
                                                    <small><?php echo round($percentage, 1); ?>%</small>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="no-data" style="padding: 20px;">
                                    <i class="fas fa-car"></i>
                                    <h3>No Vehicle Data</h3>
                                    <p>No vehicle usage data available for the selected period.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Tab switching
        function switchTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(tabName).classList.add('active');
            
            // Add active class to clicked tab button
            event.currentTarget.classList.add('active');
        }
        
        // Reset filters
        function resetFilters() {
            document.getElementById('start_date').value = '<?php echo date('Y-m-d', strtotime('-30 days')); ?>';
            document.getElementById('end_date').value = '<?php echo date('Y-m-d'); ?>';
            document.getElementById('report_type').value = 'overview';
            document.querySelector('.filter-form').submit();
        }

        <?php
        // Prepare data for service breakdown chart
        $service_data = [];
        if ($service_breakdown_result) {
            mysqli_data_seek($service_breakdown_result, 0);
            while ($row = mysqli_fetch_assoc($service_breakdown_result)) {
                $service_data[] = [
                    'service' => $row['service_name'],
                    'spent' => $row['total_spent'],
                    'requests' => $row['request_count']
                ];
            }
        }
        
        // Prepare data for monthly spending chart
        $monthly_data = [];
        if ($monthly_spending_result) {
            mysqli_data_seek($monthly_spending_result, 0);
            while ($row = mysqli_fetch_assoc($monthly_spending_result)) {
                $monthly_data[] = [
                    'month' => $row['month'],
                    'spent' => $row['monthly_spent'],
                    'requests' => $row['request_count']
                ];
            }
        }
        
        // Prepare data for vehicle usage chart
        $vehicle_data = [];
        if ($vehicle_usage_result) {
            mysqli_data_seek($vehicle_usage_result, 0);
            while ($row = mysqli_fetch_assoc($vehicle_usage_result)) {
                $vehicle_data[] = [
                    'vehicle' => $row['vehicle_model'],
                    'services' => $row['service_count'],
                    'spent' => $row['total_spent']
                ];
            }
        }
        ?>

        // Initialize Charts when page loads
        document.addEventListener('DOMContentLoaded', function() {
            // Service Type Breakdown Chart
            const serviceCtx = document.getElementById('serviceChart').getContext('2d');
            const serviceChart = new Chart(serviceCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo json_encode(array_column($service_data, 'service')); ?>,
                    datasets: [{
                        data: <?php echo json_encode(array_column($service_data, 'spent')); ?>,
                        backgroundColor: [
                            '#3498db', '#27ae60', '#f39c12', '#e74c3c', '#9b59b6',
                            '#1abc9c', '#d35400', '#c0392b', '#8e44ad', '#16a085'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'right',
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.parsed || 0;
                                    return `${label}: Kshs ${value.toFixed(2)}`;
                                }
                            }
                        }
                    }
                }
            });

            // Monthly Spending Chart
            const spendingCtx = document.getElementById('spendingChart').getContext('2d');
            const spendingChart = new Chart(spendingCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_column($monthly_data, 'month')); ?>,
                    datasets: [{
                        label: 'Monthly Spending',
                        data: <?php echo json_encode(array_column($monthly_data, 'spent')); ?>,
                        borderColor: '#27ae60',
                        backgroundColor: 'rgba(39, 174, 96, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'top',
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'Spent: Kshs ' + context.parsed.y.toFixed(2);
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'Kshs ' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });

            // Vehicle Usage Chart
            const vehicleCtx = document.getElementById('vehicleChart').getContext('2d');
            const vehicleChart = new Chart(vehicleCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode(array_column($vehicle_data, 'vehicle')); ?>,
                    datasets: [{
                        label: 'Number of Services',
                        data: <?php echo json_encode(array_column($vehicle_data, 'services')); ?>,
                        backgroundColor: '#3498db',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>

<?php
// Export functions
function exportToCSV($data, $summary, $vehicle_count, $start_date, $end_date) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=driver_report_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Add report header
    fputcsv($output, ['AutoAssist Driver Service Report']);
    fputcsv($output, ['Report Period:', $start_date . ' to ' . $end_date]);
    fputcsv($output, ['Generated On:', date('Y-m-d H:i:s')]);
    fputcsv($output, []); // Empty line
    
    // Add summary section
    fputcsv($output, ['DRIVER STATISTICS']);
    fputcsv($output, ['Total Requests', $summary['total_requests'] ?? 0]);
    fputcsv($output, ['Pending Requests', $summary['pending_requests'] ?? 0]);
    fputcsv($output, ['Confirmed Requests', $summary['confirmed_requests'] ?? 0]);
    fputcsv($output, ['In Progress Requests', $summary['in_progress_requests'] ?? 0]);
    fputcsv($output, ['Completed Requests', $summary['completed_requests'] ?? 0]);
    fputcsv($output, ['Cancelled Requests', $summary['cancelled_requests'] ?? 0]);
    fputcsv($output, ['Total Spent', 'Kshs ' . number_format($summary['total_spent'] ?? 0, 2)]);
    fputcsv($output, ['Registered Vehicles', $vehicle_count]);
    fputcsv($output, []); // Empty line
    
    // Add requests data header
    fputcsv($output, ['SERVICE REQUESTS DETAILS']);
    fputcsv($output, ['ID', 'Date', 'Scheduled Date', 'Status', 'Service', 'Vehicle', 'License Plate', 'Price', 'Duration', 'Mechanic', 'Mechanic Phone', 'Mechanic Email', 'Rating', 'Review', 'Review Date', 'Notes']);
    
    // Add requests data
    foreach ($data as $request) {
        fputcsv($output, [
            $request['appointment_id'],
            $request['created_at'],
            $request['appointment_date'],
            ucfirst(str_replace('_', ' ', $request['appointment_status'])),
            $request['service_name'],
            $request['vehicle_model'],
            $request['vehicle_license_plate'],
            'Kshs ' . number_format($request['service_price'], 2),
            $request['service_duration'] . ' mins',
            $request['mechanic_name'] ?? 'Not assigned',
            $request['mechanic_phone'] ?? '',
            $request['mechanic_email'] ?? '',
            $request['review_rating'] ?? 'N/A',
            $request['review_comment'] ?? '',
            $request['review_date'] ?? '',
            $request['appointment_notes'] ?? ''
        ]);
    }
    
    fclose($output);
    exit();
}

function exportToExcel($data, $summary, $vehicle_count, $start_date, $end_date) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename=driver_report_' . date('Y-m-d') . '.xls');
    
    echo '<html>';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<style>';
    echo 'td, th { border: 1px solid #ddd; padding: 8px; }';
    echo 'th { background-color: #f2f2f2; }';
    echo '.summary { background-color: #e8f4f8; }';
    echo '.header { background-color: #4CAF50; color: white; }';
    echo '.completed { background-color: #d4edda; }';
    echo '.pending { background-color: #fff3cd; }';
    echo '.cancelled { background-color: #f8d7da; }';
    echo '.in-progress { background-color: #d1ecf1; }';
    echo '</style>';
    echo '</head>';
    echo '<body>';
    
    // Report header
    echo '<table>';
    echo '<tr><th colspan="16" class="header">AutoAssist Driver Service Report</th></tr>';
    echo '<tr><td colspan="2"><strong>Report Period:</strong></td><td colspan="14">' . $start_date . ' to ' . $end_date . '</td></tr>';
    echo '<tr><td colspan="2"><strong>Generated On:</strong></td><td colspan="14">' . date('Y-m-d H:i:s') . '</td></tr>';
    echo '<tr><td colspan="16">&nbsp;</td></tr>';
    
    // Summary section
    echo '<tr><th colspan="16" class="summary">DRIVER STATISTICS</th></tr>';
    echo '<tr>';
    echo '<td><strong>Total Requests</strong></td><td>' . ($summary['total_requests'] ?? 0) . '</td>';
    echo '<td><strong>Pending Requests</strong></td><td>' . ($summary['pending_requests'] ?? 0) . '</td>';
    echo '<td><strong>Confirmed Requests</strong></td><td>' . ($summary['confirmed_requests'] ?? 0) . '</td>';
    echo '<td><strong>In Progress</strong></td><td>' . ($summary['in_progress_requests'] ?? 0) . '</td>';
    echo '</tr>';
    echo '<tr>';
    echo '<td><strong>Completed Requests</strong></td><td>' . ($summary['completed_requests'] ?? 0) . '</td>';
    echo '<td><strong>Cancelled Requests</strong></td><td>' . ($summary['cancelled_requests'] ?? 0) . '</td>';
    echo '<td><strong>Total Spent</strong></td><td>Kshs ' . number_format($summary['total_spent'] ?? 0, 2) . '</td>';
    echo '<td><strong>Registered Vehicles</strong></td><td>' . $vehicle_count . '</td>';
    echo '</tr>';
    echo '<tr><td colspan="16">&nbsp;</td></tr>';
    
    // Requests data header
    echo '<tr><th colspan="16">SERVICE REQUESTS DETAILS</th></tr>';
    echo '<tr>';
    echo '<th>ID</th>';
    echo '<th>Date</th>';
    echo '<th>Scheduled Date</th>';
    echo '<th>Status</th>';
    echo '<th>Service</th>';
    echo '<th>Vehicle</th>';
    echo '<th>License Plate</th>';
    echo '<th>Price</th>';
    echo '<th>Duration</th>';
    echo '<th>Mechanic</th>';
    echo '<th>Mechanic Phone</th>';
    echo '<th>Mechanic Email</th>';
    echo '<th>Rating</th>';
    echo '<th>Review</th>';
    echo '<th>Review Date</th>';
    echo '<th>Notes</th>';
    echo '</tr>';
    
    // Requests data
    $total_spent = 0;
    $completed_count = 0;
    foreach ($data as $request) {
        $status_class = '';
        switch ($request['appointment_status']) {
            case 'completed': $status_class = 'completed'; break;
            case 'pending': $status_class = 'pending'; break;
            case 'in_progress': $status_class = 'in-progress'; break;
            case 'cancelled': $status_class = 'cancelled'; break;
        }
        
        echo '<tr>';
        echo '<td>' . $request['appointment_id'] . '</td>';
        echo '<td>' . $request['created_at'] . '</td>';
        echo '<td>' . $request['appointment_date'] . '</td>';
        echo '<td class="' . $status_class . '">' . ucfirst(str_replace('_', ' ', $request['appointment_status'])) . '</td>';
        echo '<td>' . htmlspecialchars($request['service_name']) . '</td>';
        echo '<td>' . htmlspecialchars($request['vehicle_model']) . '</td>';
        echo '<td>' . htmlspecialchars($request['vehicle_license_plate']) . '</td>';
        echo '<td>Kshs ' . number_format($request['service_price'], 2) . '</td>';
        echo '<td>' . $request['service_duration'] . ' mins</td>';
        echo '<td>' . htmlspecialchars($request['mechanic_name'] ?? 'Not assigned') . '</td>';
        echo '<td>' . ($request['mechanic_phone'] ?? '') . '</td>';
        echo '<td>' . ($request['mechanic_email'] ?? '') . '</td>';
        echo '<td>' . ($request['review_rating'] ?? 'N/A') . '</td>';
        echo '<td>' . htmlspecialchars($request['review_comment'] ?? '') . '</td>';
        echo '<td>' . ($request['review_date'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($request['appointment_notes'] ?? '') . '</td>';
        echo '</tr>';
        
        if ($request['appointment_status'] === 'completed') {
            $total_spent += $request['service_price'];
            $completed_count++;
        }
    }
    
    // Summary row
    echo '<tr style="font-weight: bold;">';
    echo '<td colspan="7" style="text-align: right;">Total Completed Services:</td>';
    echo '<td colspan="2">' . $completed_count . '</td>';
    echo '<td colspan="4" style="text-align: right;">Total Spent on Completed Services:</td>';
    echo '<td colspan="3">Kshs ' . number_format($total_spent, 2) . '</td>';
    echo '</tr>';
    
    echo '</table>';
    echo '</body>';
    echo '</html>';
    exit();
}
?>