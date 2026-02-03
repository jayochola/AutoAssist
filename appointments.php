<?php
include('connection.php');
session_start();

if(!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true){
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];
$message = '';

// Cancel appointment
if(isset($_GET['cancel_id'])){
    $cancel_id = mysqli_real_escape_string($conn, $_GET['cancel_id']);
    $check_ownership = "SELECT * FROM appointments WHERE appointment_id = '$cancel_id' AND user_id = '$user_id'";
    $result = mysqli_query($conn, $check_ownership);
    
    if(mysqli_num_rows($result) > 0){
        $update_query = "UPDATE appointments SET status = 'cancelled' WHERE appointment_id = '$cancel_id'";
        if(mysqli_query($conn, $update_query)){
            $message = '<div class="alert alert-success">Appointment cancelled successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Error cancelling appointment.</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">Appointment not found or access denied.</div>';
    }
}

// Get user's appointments
$appointments_query = "
    SELECT a.*, v.vehicle_model, v.license_plate, s.service_name, s.price 
    FROM appointments a 
    LEFT JOIN vehicles v ON a.vehicle_id = v.vehicle_id 
    LEFT JOIN services s ON a.service_id = s.service_id 
    WHERE a.user_id = '$user_id' 
    ORDER BY a.appointment_date DESC
";
$appointments_result = mysqli_query($conn, $appointments_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="styl.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <title>My Appointments - AutoAssist</title>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php">
                <img src="images/logo.png" width="35" height="35" class="d-inline-block align-top me-2">
                AutoAssist
            </a>
            <div class="navbar-nav ms-auto">
                <span class="nav-link text-light">
                    <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($_SESSION['username']); ?>
                </span>
                <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 d-md-block sidebar">
                <div class="list-group list-group-flush">
                    <a href="dashboard.php" class="list-group-item list-group-item-action">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                    <a href="vehicles.php" class="list-group-item list-group-item-action">
                        <i class="fas fa-car me-2"></i>My Vehicles
                    </a>
                    <a href="services.php" class="list-group-item list-group-item-action">
                        <i class="fas fa-tools me-2"></i>Services
                    </a>
                    <a href="appointments.php" class="list-group-item list-group-item-action active">
                        <i class="fas fa-calendar-check me-2"></i>Appointments
                    </a>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="fas fa-calendar-check me-2"></i>My Appointments</h2>
                    <a href="services.php" class="btn btn-primary">
                        <i class="fas fa-plus me-1"></i>Book New Service
                    </a>
                </div>

                <?php echo $message; ?>

                <div class="card">
                    <div class="card-body">
                        <?php if($appointments_result && mysqli_num_rows($appointments_result) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Service</th>
                                            <th>Vehicle</th>
                                            <th>Date & Time</th>
                                            <th>Price</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($appointment = mysqli_fetch_assoc($appointments_result)): 
                                            $status_class = '';
                                            switch($appointment['status']){
                                                case 'pending': $status_class = 'warning'; break;
                                                case 'confirmed': $status_class = 'info'; break;
                                                case 'completed': $status_class = 'success'; break;
                                                case 'cancelled': $status_class = 'danger'; break;
                                                default: $status_class = 'secondary';
                                            }
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($appointment['service_name']); ?></strong>
                                                    <?php if(!empty($appointment['notes'])): ?>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($appointment['notes']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php echo htmlspecialchars($appointment['vehicle_model']); ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($appointment['license_plate']); ?></small>
                                                </td>
                                                <td>
                                                    <?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?>
                                                    <br><small class="text-muted"><?php echo date('g:i A', strtotime($appointment['appointment_date'])); ?></small>
                                                </td>
                                                <td>$<?php echo number_format($appointment['price'], 2); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $status_class; ?>">
                                                        <?php echo ucfirst($appointment['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if($appointment['status'] == 'pending' || $appointment['status'] == 'confirmed'): ?>
                                                        <a href="?cancel_id=<?php echo $appointment['appointment_id']; ?>" 
                                                           class="btn btn-danger btn-sm" 
                                                           onclick="return confirm('Are you sure you want to cancel this appointment?')">
                                                            <i class="fas fa-times me-1"></i>Cancel
                                                        </a>
                                                    <?php elseif($appointment['status'] == 'completed'): ?>
                                                        <button class="btn btn-success btn-sm" disabled>
                                                            <i class="fas fa-check me-1"></i>Completed
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-muted">No actions</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                <h4>No Appointments Found</h4>
                                <p class="text-muted">You haven't booked any services yet.</p>
                                <a href="services.php" class="btn btn-primary">
                                    <i class="fas fa-tools me-1"></i>Book Your First Service
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Appointment Status Legend -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Appointment Status Legend</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <span class="badge bg-warning">Pending</span>
                                <small class="text-muted"> - Waiting for confirmation</small>
                            </div>
                            <div class="col-md-3">
                                <span class="badge bg-info">Confirmed</span>
                                <small class="text-muted"> - Appointment confirmed</small>
                            </div>
                            <div class="col-md-3">
                                <span class="badge bg-success">Completed</span>
                                <small class="text-muted"> - Service completed</small>
                            </div>
                            <div class="col-md-3">
                                <span class="badge bg-danger">Cancelled</span>
                                <small class="text-muted"> - Appointment cancelled</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
mysqli_close($conn);
?>