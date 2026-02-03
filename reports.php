<?php
// reports.php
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
$username = $_SESSION['username'];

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
}

// Handle export requests
if (isset($_GET['export'])) {
    $export_type = $_GET['export'];
    $start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
    $end_date = $_GET['end_date'] ?? date('Y-m-d');
    
    // Get mechanic's completed jobs for the period
    $completed_jobs_query = "SELECT 
        a.appointment_id,
        DATE_FORMAT(a.appointment_date, '%Y-%m-%d') as appointment_date,
        DATE_FORMAT(a.appointment_completed_at, '%Y-%m-%d %H:%i:%s') as appointment_completed_at,
        a.appointment_actual_duration,
        s.service_name,
        s.service_price,
        v.vehicle_model,
        u.user_name,
        u.user_email,
        u.user_phone,
        r.review_rating,
        r.review_comment
    FROM appointments a
    JOIN services s ON a.appointment_service_id = s.service_id
    JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
    JOIN users u ON a.appointment_user_id = u.user_id
    LEFT JOIN job_reviews r ON a.appointment_id = r.review_appointment_id
    WHERE a.appointment_mechanic_id = ?
    AND a.appointment_status = 'completed'
    AND DATE(a.appointment_completed_at) BETWEEN ? AND ?
    ORDER BY a.appointment_completed_at DESC";
    
    $stmt = mysqli_prepare($conn, $completed_jobs_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
        mysqli_stmt_execute($stmt);
        $completed_jobs_result = mysqli_stmt_get_result($stmt);
        $jobs = [];
        while ($row = mysqli_fetch_assoc($completed_jobs_result)) {
            $jobs[] = $row;
        }
    }
    
    // Get summary data
    $summary_query = "SELECT 
        COUNT(*) as total_jobs,
        SUM(s.service_price) as total_earnings,
        AVG(s.service_price) as avg_earning_per_job,
        AVG(a.appointment_actual_duration) as avg_duration
    FROM appointments a
    JOIN services s ON a.appointment_service_id = s.service_id
    WHERE a.appointment_mechanic_id = ?
    AND a.appointment_status = 'completed'
    AND DATE(a.appointment_completed_at) BETWEEN ? AND ?";
    
    $stmt = mysqli_prepare($conn, $summary_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
        mysqli_stmt_execute($stmt);
        $summary_result = mysqli_stmt_get_result($stmt);
        $summary = mysqli_fetch_assoc($summary_result);
    }
    
    // Export based on type
    switch ($export_type) {
        case 'csv':
            exportToCSV($jobs, $summary, $start_date, $end_date);
            break;
        case 'excel':
            exportToExcel($jobs, $summary, $start_date, $end_date);
            break;
    }
    exit();
}

// Regular page display logic continues...
// Get date range from GET parameters or set default (last 30 days)
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'overview';

// Get mechanic's completed jobs for the period
$completed_jobs_query = "SELECT 
    a.appointment_id,
    a.appointment_date,
    a.appointment_completed_at,
    a.appointment_actual_duration,
    s.service_name,
    s.service_price,
    v.vehicle_model,
    u.user_name,
    r.review_rating,
    r.review_comment
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
JOIN users u ON a.appointment_user_id = u.user_id
LEFT JOIN job_reviews r ON a.appointment_id = r.review_appointment_id
WHERE a.appointment_mechanic_id = ?
AND a.appointment_status = 'completed'
AND DATE(a.appointment_completed_at) BETWEEN ? AND ?
ORDER BY a.appointment_completed_at DESC";

$stmt = mysqli_prepare($conn, $completed_jobs_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $completed_jobs_result = mysqli_stmt_get_result($stmt);
} else {
    $completed_jobs_result = false;
}

// Get earnings summary
$earnings_summary_query = "SELECT 
    COUNT(*) as total_jobs,
    SUM(s.service_price) as total_earnings,
    AVG(s.service_price) as avg_earning_per_job,
    AVG(a.appointment_actual_duration) as avg_duration,
    MIN(s.service_price) as min_earning,
    MAX(s.service_price) as max_earning
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
WHERE a.appointment_mechanic_id = ?
AND a.appointment_status = 'completed'
AND DATE(a.appointment_completed_at) BETWEEN ? AND ?";

$stmt = mysqli_prepare($conn, $earnings_summary_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $earnings_summary_result = mysqli_stmt_get_result($stmt);
    $earnings_summary = $earnings_summary_result ? mysqli_fetch_assoc($earnings_summary_result) : [];
} else {
    $earnings_summary = [];
}

// Get service type breakdown
$service_breakdown_query = "SELECT 
    s.service_name,
    COUNT(*) as job_count,
    SUM(s.service_price) as total_earnings,
    AVG(a.appointment_actual_duration) as avg_duration
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
WHERE a.appointment_mechanic_id = ?
AND a.appointment_status = 'completed'
AND DATE(a.appointment_completed_at) BETWEEN ? AND ?
GROUP BY s.service_id
ORDER BY total_earnings DESC";

$stmt = mysqli_prepare($conn, $service_breakdown_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $service_breakdown_result = mysqli_stmt_get_result($stmt);
} else {
    $service_breakdown_result = false;
}

// Get monthly earnings trend
$monthly_trend_query = "SELECT 
    DATE_FORMAT(a.appointment_completed_at, '%Y-%m') as month,
    COUNT(*) as job_count,
    SUM(s.service_price) as monthly_earnings
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
WHERE a.appointment_mechanic_id = ?
AND a.appointment_status = 'completed'
AND DATE(a.appointment_completed_at) BETWEEN ? AND ?
GROUP BY DATE_FORMAT(a.appointment_completed_at, '%Y-%m')
ORDER BY month DESC";

$stmt = mysqli_prepare($conn, $monthly_trend_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $monthly_trend_result = mysqli_stmt_get_result($stmt);
} else {
    $monthly_trend_result = false;
}

// Get customer ratings
$ratings_query = "SELECT 
    r.review_rating,
    COUNT(*) as rating_count,
    AVG(r.review_rating) as avg_rating
FROM job_reviews r
JOIN appointments a ON r.review_appointment_id = a.appointment_id
WHERE a.appointment_mechanic_id = ?
AND DATE(r.review_created_at) BETWEEN ? AND ?
GROUP BY r.review_rating
ORDER BY r.review_rating DESC";

$stmt = mysqli_prepare($conn, $ratings_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $ratings_result = mysqli_stmt_get_result($stmt);
} else {
    $ratings_result = false;
}

// Get overall average rating
$overall_rating_query = "SELECT 
    COALESCE(AVG(r.review_rating), 0) as overall_avg_rating,
    COUNT(r.review_id) as total_reviews
FROM job_reviews r
JOIN appointments a ON r.review_appointment_id = a.appointment_id
WHERE a.appointment_mechanic_id = ?";
$stmt = mysqli_prepare($conn, $overall_rating_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $overall_rating_result = mysqli_stmt_get_result($stmt);
    $overall_rating = $overall_rating_result ? mysqli_fetch_assoc($overall_rating_result) : ['overall_avg_rating' => 0, 'total_reviews' => 0];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - AutoAssist Mechanic</title>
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
            padding: 20px;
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
        }
        
        .summary-card.earnings {
            border-top-color: #27ae60;
        }
        
        .summary-card.rating {
            border-top-color: #f39c12;
        }
        
        .summary-card.duration {
            border-top-color: #9b59b6;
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
        
        .jobs-table {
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
        
        @media print {
            .sidebar, .date-filter, .print-btn, .export-buttons {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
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
                <a href="mechanic.php" class="nav-link">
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
                <a href="reports.php" class="nav-link active">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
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
                    <h1><i class="fas fa-chart-bar"></i> Mechanic Performance Reports</h1>
                    <p>Analyze your performance, earnings, and customer feedback</p>
                    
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
                    <form method="GET" action="reports.php" class="filter-form">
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
                                <option value="earnings" <?php echo $report_type == 'earnings' ? 'selected' : ''; ?>>Earnings</option>
                                <option value="performance" <?php echo $report_type == 'performance' ? 'selected' : ''; ?>>Performance</option>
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

                <!-- Summary Cards -->
                <div class="summary-cards">
                    <div class="summary-card">
                        <div class="summary-label">Total Jobs</div>
                        <div class="summary-number">
                            <?php echo $earnings_summary['total_jobs'] ?? 0; ?>
                        </div>
                        <p>Completed between <?php echo date('M d, Y', strtotime($start_date)); ?> and <?php echo date('M d, Y', strtotime($end_date)); ?></p>
                    </div>
                    
                    <div class="summary-card earnings">
                        <div class="summary-label">Total Earnings</div>
                        <div class="summary-number">
                            Kshs <?php echo number_format($earnings_summary['total_earnings'] ?? 0, 2); ?>
                        </div>
                        <p>Average: Kshs <?php echo number_format($earnings_summary['avg_earning_per_job'] ?? 0, 2); ?> per job</p>
                    </div>
                    
                    <div class="summary-card rating">
                        <div class="summary-label">Average Rating</div>
                        <div class="summary-number">
                            <?php echo number_format($overall_rating['overall_avg_rating'], 1); ?>/5
                        </div>
                        <p>Based on <?php echo $overall_rating['total_reviews']; ?> reviews</p>
                    </div>
                    
                    <div class="summary-card duration">
                        <div class="summary-label">Avg. Duration</div>
                        <div class="summary-number">
                            <?php echo round($earnings_summary['avg_duration'] ?? 0); ?> 
                            <span class="summary-unit">mins</span>
                        </div>
                        <p>Per completed job</p>
                    </div>
                </div>

                <!-- Charts -->
                <div class="charts-container">
                    <!-- Earnings Trend Chart -->
                    <div class="chart-card">
                        <h3 class="chart-title"><i class="fas fa-chart-line"></i> Monthly Earnings Trend</h3>
                        <canvas id="earningsChart" height="250"></canvas>
                    </div>
                    
                    <!-- Service Breakdown Chart -->
                    <div class="chart-card">
                        <h3 class="chart-title"><i class="fas fa-chart-pie"></i> Service Type Breakdown</h3>
                        <canvas id="serviceChart" height="250"></canvas>
                    </div>
                    
                    <!-- Ratings Distribution Chart -->
                    <div class="chart-card">
                        <h3 class="chart-title"><i class="fas fa-star"></i> Customer Ratings Distribution</h3>
                        <canvas id="ratingsChart" height="250"></canvas>
                    </div>
                    
                    <!-- Duration Analysis Chart -->
                    <div class="chart-card">
                        <h3 class="chart-title"><i class="fas fa-clock"></i> Job Duration Analysis</h3>
                        <div id="durationStats" style="padding: 20px;">
                            <p><strong>Average Duration:</strong> <?php echo round($earnings_summary['avg_duration'] ?? 0); ?> minutes</p>
                            <p><strong>Range:</strong> <?php echo round($earnings_summary['min_earning'] ?? 0); ?> - <?php echo round($earnings_summary['max_earning'] ?? 0); ?> minutes</p>
                            <p><strong>Total Hours Worked:</strong> <?php echo round((($earnings_summary['total_jobs'] ?? 0) * ($earnings_summary['avg_duration'] ?? 0)) / 60, 1); ?> hours</p>
                        </div>
                    </div>
                </div>

                <!-- Completed Jobs Table -->
                <div class="jobs-table">
                    <div class="table-header">
                        <h3><i class="fas fa-list"></i> Completed Jobs Details</h3>
                        <p>All jobs completed in the selected period</p>
                    </div>
                    
                    <div class="table-container">
                        <?php if($completed_jobs_result && mysqli_num_rows($completed_jobs_result) > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Service</th>
                                        <th>Customer</th>
                                        <th>Vehicle</th>
                                        <th>Duration</th>
                                        <th>Earnings</th>
                                        <th>Rating</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($job = mysqli_fetch_assoc($completed_jobs_result)): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($job['appointment_completed_at'])); ?></td>
                                            <td><?php echo htmlspecialchars($job['service_name']); ?></td>
                                            <td><?php echo htmlspecialchars($job['user_name']); ?></td>
                                            <td><?php echo htmlspecialchars($job['vehicle_model']); ?></td>
                                            <td><?php echo $job['appointment_actual_duration'] ?? 'N/A'; ?> mins</td>
                                            <td style="font-weight: bold; color: #27ae60;">
                                                Kshs <?php echo number_format($job['service_price'], 2); ?>
                                            </td>
                                            <td>
                                                <?php if($job['review_rating']): ?>
                                                    <div class="rating-stars">
                                                        <?php echo str_repeat('★', $job['review_rating']); ?>
                                                        <?php echo str_repeat('☆', 5 - $job['review_rating']); ?>
                                                    </div>
                                                    <small>(<?php echo $job['review_rating']; ?>/5)</small>
                                                <?php else: ?>
                                                    <span style="color: #95a5a6;">No rating</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background: #f8f9fa; font-weight: bold;">
                                        <td colspan="5" style="text-align: right;">Total:</td>
                                        <td style="color: #27ae60;">
                                            Kshs <?php 
                                            $total = 0;
                                            mysqli_data_seek($completed_jobs_result, 0);
                                            while($job = mysqli_fetch_assoc($completed_jobs_result)) {
                                                $total += $job['service_price'];
                                            }
                                            echo number_format($total, 2);
                                            ?>
                                        </td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        <?php else: ?>
                            <div class="no-data">
                                <i class="fas fa-chart-bar"></i>
                                <h3>No Data Available</h3>
                                <p>No completed jobs found for the selected period.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Service Breakdown Details -->
                <div class="jobs-table">
                    <div class="table-header">
                        <h3><i class="fas fa-cogs"></i> Service Performance</h3>
                        <p>Breakdown by service type</p>
                    </div>
                    
                    <div class="table-container">
                        <?php if($service_breakdown_result && mysqli_num_rows($service_breakdown_result) > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Service Type</th>
                                        <th>Jobs Completed</th>
                                        <th>Avg. Duration</th>
                                        <th>Total Earnings</th>
                                        <th>% of Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $total_earnings_all = $earnings_summary['total_earnings'] ?? 1;
                                    while($service = mysqli_fetch_assoc($service_breakdown_result)): 
                                        $percentage = ($service['total_earnings'] / $total_earnings_all) * 100;
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($service['service_name']); ?></td>
                                            <td><?php echo $service['job_count']; ?></td>
                                            <td><?php echo round($service['avg_duration'] ?? 0); ?> mins</td>
                                            <td style="font-weight: bold; color: #27ae60;">
                                                Kshs <?php echo number_format($service['total_earnings'], 2); ?>
                                            </td>
                                            <td>
                                                <div style="background: #3498db; height: 20px; width: <?php echo $percentage; ?>%; min-width: 20px; border-radius: 3px;"></div>
                                                <small><?php echo round($percentage, 1); ?>%</small>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="no-data">
                                <i class="fas fa-cogs"></i>
                                <h3>No Service Data</h3>
                                <p>No service breakdown available for the selected period.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Reset filters
        function resetFilters() {
            document.getElementById('start_date').value = '<?php echo date('Y-m-d', strtotime('-30 days')); ?>';
            document.getElementById('end_date').value = '<?php echo date('Y-m-d'); ?>';
            document.getElementById('report_type').value = 'overview';
            document.querySelector('.filter-form').submit();
        }

        // Chart Data Preparation
        <?php
        // Prepare data for charts
        $monthly_data = [];
        if ($monthly_trend_result) {
            mysqli_data_seek($monthly_trend_result, 0);
            while ($row = mysqli_fetch_assoc($monthly_trend_result)) {
                $monthly_data[] = [
                    'month' => $row['month'],
                    'earnings' => $row['monthly_earnings'],
                    'jobs' => $row['job_count']
                ];
            }
        }
        
        $service_data = [];
        if ($service_breakdown_result) {
            mysqli_data_seek($service_breakdown_result, 0);
            while ($row = mysqli_fetch_assoc($service_breakdown_result)) {
                $service_data[] = [
                    'service' => $row['service_name'],
                    'earnings' => $row['total_earnings'],
                    'jobs' => $row['job_count']
                ];
            }
        }
        
        $ratings_data = [0, 0, 0, 0, 0];
        if ($ratings_result) {
            mysqli_data_seek($ratings_result, 0);
            while ($row = mysqli_fetch_assoc($ratings_result)) {
                $ratings_data[$row['review_rating'] - 1] = $row['rating_count'];
            }
        }
        ?>

        // Initialize Charts when page loads
        document.addEventListener('DOMContentLoaded', function() {
            // Earnings Trend Chart
            const earningsCtx = document.getElementById('earningsChart').getContext('2d');
            const earningsChart = new Chart(earningsCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_column($monthly_data, 'month')); ?>,
                    datasets: [{
                        label: 'Monthly Earnings',
                        data: <?php echo json_encode(array_column($monthly_data, 'earnings')); ?>,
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
                                    return 'Earnings: Kshs ' + context.parsed.y.toFixed(2);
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

            // Service Breakdown Chart
            const serviceCtx = document.getElementById('serviceChart').getContext('2d');
            const serviceChart = new Chart(serviceCtx, {
                type: 'doughnut',
                data: {
                    labels: <?php echo json_encode(array_column($service_data, 'service')); ?>,
                    datasets: [{
                        data: <?php echo json_encode(array_column($service_data, 'earnings')); ?>,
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
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = Math.round((value / total) * 100);
                                    return `${label}: Kshs ${value.toFixed(2)} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });

            // Ratings Distribution Chart
            const ratingsCtx = document.getElementById('ratingsChart').getContext('2d');
            const ratingsChart = new Chart(ratingsCtx, {
                type: 'bar',
                data: {
                    labels: ['1 Star', '2 Stars', '3 Stars', '4 Stars', '5 Stars'],
                    datasets: [{
                        label: 'Number of Ratings',
                        data: <?php echo json_encode($ratings_data); ?>,
                        backgroundColor: [
                            '#e74c3c',
                            '#e67e22',
                            '#f39c12',
                            '#3498db',
                            '#27ae60'
                        ],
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
function exportToCSV($data, $summary, $start_date, $end_date) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=mechanic_report_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Add report header
    fputcsv($output, ['AutoAssist Mechanic Performance Report']);
    fputcsv($output, ['Report Period:', $start_date . ' to ' . $end_date]);
    fputcsv($output, ['Generated On:', date('Y-m-d H:i:s')]);
    fputcsv($output, []); // Empty line
    
    // Add summary section
    fputcsv($output, ['SUMMARY']);
    fputcsv($output, ['Total Jobs', $summary['total_jobs'] ?? 0]);
    fputcsv($output, ['Total Earnings', 'Kshs ' . number_format($summary['total_earnings'] ?? 0, 2)]);
    fputcsv($output, ['Average Earnings per Job', 'Kshs ' . number_format($summary['avg_earning_per_job'] ?? 0, 2)]);
    fputcsv($output, ['Average Duration per Job', round($summary['avg_duration'] ?? 0) . ' minutes']);
    fputcsv($output, []); // Empty line
    
    // Add jobs data header
    fputcsv($output, ['COMPLETED JOBS DETAILS']);
    fputcsv($output, ['ID', 'Date', 'Completed At', 'Service', 'Customer', 'Email', 'Phone', 'Vehicle', 'Duration (min)', 'Earnings', 'Rating', 'Review']);
    
    // Add jobs data
    foreach ($data as $job) {
        fputcsv($output, [
            $job['appointment_id'],
            $job['appointment_date'],
            $job['appointment_completed_at'],
            $job['service_name'],
            $job['user_name'],
            $job['user_email'],
            $job['user_phone'],
            $job['vehicle_model'],
            $job['appointment_actual_duration'],
            $job['service_price'],
            $job['review_rating'] ?? 'N/A',
            $job['review_comment'] ?? ''
        ]);
    }
    
    fclose($output);
    exit();
}

function exportToExcel($data, $summary, $start_date, $end_date) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename=mechanic_report_' . date('Y-m-d') . '.xls');
    
    echo '<html>';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<style>';
    echo 'td, th { border: 1px solid #ddd; padding: 8px; }';
    echo 'th { background-color: #f2f2f2; }';
    echo '.summary { background-color: #e8f4f8; }';
    echo '.header { background-color: #4CAF50; color: white; }';
    echo '</style>';
    echo '</head>';
    echo '<body>';
    
    // Report header
    echo '<table>';
    echo '<tr><th colspan="4" class="header">AutoAssist Mechanic Performance Report</th></tr>';
    echo '<tr><td colspan="2"><strong>Report Period:</strong></td><td colspan="2">' . $start_date . ' to ' . $end_date . '</td></tr>';
    echo '<tr><td colspan="2"><strong>Generated On:</strong></td><td colspan="2">' . date('Y-m-d H:i:s') . '</td></tr>';
    echo '<tr><td colspan="4">&nbsp;</td></tr>';
    
    // Summary section
    echo '<tr><th colspan="4" class="summary">SUMMARY</th></tr>';
    echo '<tr><td><strong>Total Jobs</strong></td><td>' . ($summary['total_jobs'] ?? 0) . '</td>';
    echo '<td><strong>Total Earnings</strong></td><td>Kshs ' . number_format($summary['total_earnings'] ?? 0, 2) . '</td></tr>';
    echo '<tr><td><strong>Average Earnings per Job</strong></td><td>Kshs ' . number_format($summary['avg_earning_per_job'] ?? 0, 2) . '</td>';
    echo '<td><strong>Average Duration per Job</strong></td><td>' . round($summary['avg_duration'] ?? 0) . ' minutes</td></tr>';
    echo '<tr><td colspan="4">&nbsp;</td></tr>';
    
    // Jobs data header
    echo '<tr><th colspan="12">COMPLETED JOBS DETAILS</th></tr>';
    echo '<tr>';
    echo '<th>ID</th>';
    echo '<th>Date</th>';
    echo '<th>Completed At</th>';
    echo '<th>Service</th>';
    echo '<th>Customer</th>';
    echo '<th>Email</th>';
    echo '<th>Phone</th>';
    echo '<th>Vehicle</th>';
    echo '<th>Duration (min)</th>';
    echo '<th>Earnings</th>';
    echo '<th>Rating</th>';
    echo '<th>Review</th>';
    echo '</tr>';
    
    // Jobs data
    $total_earnings = 0;
    foreach ($data as $job) {
        echo '<tr>';
        echo '<td>' . $job['appointment_id'] . '</td>';
        echo '<td>' . $job['appointment_date'] . '</td>';
        echo '<td>' . $job['appointment_completed_at'] . '</td>';
        echo '<td>' . htmlspecialchars($job['service_name']) . '</td>';
        echo '<td>' . htmlspecialchars($job['user_name']) . '</td>';
        echo '<td>' . $job['user_email'] . '</td>';
        echo '<td>' . $job['user_phone'] . '</td>';
        echo '<td>' . htmlspecialchars($job['vehicle_model']) . '</td>';
        echo '<td>' . $job['appointment_actual_duration'] . '</td>';
        echo '<td>Kshs ' . number_format($job['service_price'], 2) . '</td>';
        echo '<td>' . ($job['review_rating'] ?? 'N/A') . '</td>';
        echo '<td>' . htmlspecialchars($job['review_comment'] ?? '') . '</td>';
        echo '</tr>';
        $total_earnings += $job['service_price'];
    }
    
    // Total row
    echo '<tr>';
    echo '<td colspan="9" style="text-align: right; font-weight: bold;">Total:</td>';
    echo '<td style="font-weight: bold;">Kshs ' . number_format($total_earnings, 2) . '</td>';
    echo '<td colspan="2">&nbsp;</td>';
    echo '</tr>';
    
    echo '</table>';
    echo '</body>';
    echo '</html>';
    exit();
}
?>