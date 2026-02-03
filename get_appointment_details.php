<?php
// appointments.php - Driver's appointments management page
session_start();
include('connection.php');

if(!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true){
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];
$username = $_SESSION['username'];
$message = '';

// Handle cancel appointment
if(isset($_POST['cancel_appointment'])){
    $appointment_id = intval($_POST['appointment_id']);
    
    // Verify ownership
    $check_query = "SELECT * FROM appointments WHERE appointment_id = ? AND appointment_user_id = ?";
    $stmt = mysqli_prepare($conn, $check_query);
    mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if(mysqli_num_rows($result) > 0){
        $cancel_query = "UPDATE appointments SET appointment_status = 'cancelled' WHERE appointment_id = ?";
        $cancel_stmt = mysqli_prepare($conn, $cancel_query);
        mysqli_stmt_bind_param($cancel_stmt, "i", $appointment_id);
        
        if(mysqli_stmt_execute($cancel_stmt)){
            $message = '<div class="alert alert-success">Appointment cancelled successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Error cancelling appointment: ' . mysqli_error($conn) . '</div>';
        }
        mysqli_stmt_close($cancel_stmt);
    } else {
        $message = '<div class="alert alert-danger">Appointment not found or access denied.</div>';
    }
    mysqli_stmt_close($stmt);
}

// Handle reschedule appointment
if(isset($_POST['reschedule_appointment'])){
    $appointment_id = intval($_POST['appointment_id']);
    $new_date = mysqli_real_escape_string($conn, $_POST['new_date']);
    $new_time = mysqli_real_escape_string($conn, $_POST['new_time']);
    
    // Combine date and time
    $new_datetime = $new_date . ' ' . $new_time . ':00';
    
    // Verify ownership and status
    $check_query = "SELECT * FROM appointments WHERE appointment_id = ? AND appointment_user_id = ? AND appointment_status IN ('pending', 'confirmed')";
    $stmt = mysqli_prepare($conn, $check_query);
    mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if(mysqli_num_rows($result) > 0){
        $reschedule_query = "UPDATE appointments SET appointment_date = ? WHERE appointment_id = ?";
        $reschedule_stmt = mysqli_prepare($conn, $reschedule_query);
        mysqli_stmt_bind_param($reschedule_stmt, "si", $new_datetime, $appointment_id);
        
        if(mysqli_stmt_execute($reschedule_stmt)){
            $message = '<div class="alert alert-success">Appointment rescheduled successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Error rescheduling appointment: ' . mysqli_error($conn) . '</div>';
        }
        mysqli_stmt_close($reschedule_stmt);
    } else {
        $message = '<div class="alert alert-danger">Appointment not found or cannot be rescheduled.</div>';
    }
    mysqli_stmt_close($stmt);
}

// Handle add notes
if(isset($_POST['add_notes'])){
    $appointment_id = intval($_POST['appointment_id']);
    $notes = mysqli_real_escape_string($conn, $_POST['notes']);
    
    $notes_query = "UPDATE appointments SET appointment_notes = CONCAT(COALESCE(appointment_notes, ''), ' \\nAdditional: ', ?) WHERE appointment_id = ?";
    $stmt = mysqli_prepare($conn, $notes_query);
    mysqli_stmt_bind_param($stmt, "si", $notes, $appointment_id);
    
    if(mysqli_stmt_execute($stmt)){
        $message = '<div class="alert alert-success">Notes added successfully!</div>';
    } else {
        $message = '<div class="alert alert-danger">Error adding notes: ' . mysqli_error($conn) . '</div>';
    }
    mysqli_stmt_close($stmt);
}

// Get appointment statistics
$stats_query = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN appointment_status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN appointment_status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
    SUM(CASE WHEN appointment_status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
    SUM(CASE WHEN appointment_status = 'completed' THEN 1 ELSE 0 END) as completed,
    SUM(CASE WHEN appointment_status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
    FROM appointments WHERE appointment_user_id = ?";
$stats_stmt = mysqli_prepare($conn, $stats_query);
mysqli_stmt_bind_param($stats_stmt, "i", $user_id);
mysqli_stmt_execute($stats_stmt);
$stats_result = mysqli_stmt_get_result($stats_stmt);
$stats = mysqli_fetch_assoc($stats_result);
mysqli_stmt_close($stats_stmt);

// Get all appointments with details
$appointments_query = "SELECT 
    a.*,
    s.service_name,
    s.service_price,
    s.service_description,
    v.vehicle_model,
    v.vehicle_license_plate,
    v.vehicle_year,
    v.vehicle_color,
    u.user_name as mechanic_name,
    u.user_phone as mechanic_phone
FROM appointments a
JOIN services s ON a.appointment_service_id = s.service_id
JOIN vehicles v ON a.appointment_vehicle_id = v.vehicle_id
LEFT JOIN users u ON a.appointment_mechanic_id = u.user_id
WHERE a.appointment_user_id = ?
ORDER BY 
    CASE a.appointment_status
        WHEN 'pending' THEN 1
        WHEN 'confirmed' THEN 2
        WHEN 'in_progress' THEN 3
        WHEN 'completed' THEN 4
        ELSE 5
    END,
    a.appointment_date DESC";

$appointments_stmt = mysqli_prepare($conn, $appointments_query);
mysqli_stmt_bind_param($appointments_stmt, "i", $user_id);
mysqli_stmt_execute($appointments_stmt);
$appointments_result = mysqli_stmt_get_result($appointments_stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <title>My Appointments - AutoAssist</title>
    <style>
        .sidebar {
            background-color: #f8f9fa;
            min-height: calc(100vh - 56px);
            border-right: 1px solid #dee2e6;
        }
        .stat-card {
            transition: transform 0.3s;
            border-radius: 10px;
            border: none;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 500;
        }
        .status-pending { background-color: #fff3cd; color: #856404; }
        .status-confirmed { background-color: #d1ecf1; color: #0c5460; }
        .status-in_progress { background-color: #cce5ff; color: #004085; }
        .status-completed { background-color: #d4edda; color: #155724; }
        .status-cancelled { background-color: #f8d7da; color: #721c24; }
        .appointment-card {
            border-left: 4px solid #007bff;
            transition: all 0.3s;
        }
        .appointment-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .badge-counter {
            font-size: 0.75em;
            padding: 2px 8px;
            border-radius: 10px;
        }
        .notes-preview {
            cursor: pointer;
            color: #007bff;
            text-decoration: underline;
        }
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn-sm {
            padding: 5px 10px;
            font-size: 0.875rem;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .appointment-details {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-top: 15px;
        }
        .detail-row {
            display: flex;
            margin-bottom: 8px;
        }
        .detail-label {
            font-weight: bold;
            min-width: 150px;
            color: #495057;
        }
        .detail-value {
            color: #6c757d;
        }
        @media (max-width: 768px) {
            .action-buttons {
                flex-direction: column;
            }
            .action-buttons .btn {
                width: 100%;
            }
            .detail-row {
                flex-direction: column;
                margin-bottom: 10px;
            }
            .detail-label {
                min-width: auto;
                margin-bottom: 3px;
            }
        }
    </style>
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
                    <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($username); ?>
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
                    <a href="profile.php" class="list-group-item list-group-item-action">
                        <i class="fas fa-user me-2"></i>Profile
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

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-2 col-sm-6 mb-3">
                        <div class="card stat-card text-center">
                            <div class="card-body">
                                <h3 class="mb-0 text-primary"><?php echo $stats['total'] ?? 0; ?></h3>
                                <p class="text-muted mb-0">Total</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-3">
                        <div class="card stat-card text-center">
                            <div class="card-body">
                                <h3 class="mb-0 text-warning"><?php echo $stats['pending'] ?? 0; ?></h3>
                                <p class="text-muted mb-0">Pending</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-3">
                        <div class="card stat-card text-center">
                            <div class="card-body">
                                <h3 class="mb-0 text-info"><?php echo $stats['confirmed'] ?? 0; ?></h3>
                                <p class="text-muted mb-0">Confirmed</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-3">
                        <div class="card stat-card text-center">
                            <div class="card-body">
                                <h3 class="mb-0 text-primary"><?php echo $stats['in_progress'] ?? 0; ?></h3>
                                <p class="text-muted mb-0">In Progress</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-3">
                        <div class="card stat-card text-center">
                            <div class="card-body">
                                <h3 class="mb-0 text-success"><?php echo $stats['completed'] ?? 0; ?></h3>
                                <p class="text-muted mb-0">Completed</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-3">
                        <div class="card stat-card text-center">
                            <div class="card-body">
                                <h3 class="mb-0 text-danger"><?php echo $stats['cancelled'] ?? 0; ?></h3>
                                <p class="text-muted mb-0">Cancelled</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Appointments Table -->
                <div class="card">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">All Appointments</h5>
                    </div>
                    <div class="card-body">
                        <?php if($appointments_result && mysqli_num_rows($appointments_result) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Service</th>
                                            <th>Vehicle</th>
                                            <th>Date & Time</th>
                                            <th>Status</th>
                                            <th>Mechanic</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($appointment = mysqli_fetch_assoc($appointments_result)): ?>
                                            <tr>
                                                <td>#<?php echo $appointment['appointment_id']; ?></td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($appointment['service_name']); ?></strong><br>
                                                    <small class="text-muted">Ksh <?php echo number_format($appointment['service_price'], 2); ?></small>
                                                </td>
                                                <td>
                                                    <?php echo htmlspecialchars($appointment['vehicle_model']); ?><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($appointment['vehicle_license_plate']); ?></small>
                                                </td>
                                                <td>
                                                    <?php echo date('M d, Y', strtotime($appointment['appointment_date'])); ?><br>
                                                    <small class="text-muted"><?php echo date('g:i A', strtotime($appointment['appointment_date'])); ?></small>
                                                </td>
                                                <td>
                                                    <span class="status-badge status-<?php echo $appointment['appointment_status']; ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $appointment['appointment_status'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if($appointment['mechanic_name']): ?>
                                                        <?php echo htmlspecialchars($appointment['mechanic_name']); ?><br>
                                                        <?php if($appointment['mechanic_phone']): ?>
                                                            <small><i class="fas fa-phone"></i> <?php echo htmlspecialchars($appointment['mechanic_phone']); ?></small>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">Not assigned</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-sm btn-outline-info view-details" 
                                                                data-appointment-id="<?php echo $appointment['appointment_id']; ?>">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        
                                                        <?php if(in_array($appointment['appointment_status'], ['pending', 'confirmed'])): ?>
                                                            <button class="btn btn-sm btn-outline-warning reschedule-btn"
                                                                    data-appointment-id="<?php echo $appointment['appointment_id']; ?>"
                                                                    data-current-date="<?php echo date('Y-m-d', strtotime($appointment['appointment_date'])); ?>"
                                                                    data-current-time="<?php echo date('H:i', strtotime($appointment['appointment_date'])); ?>">
                                                                <i class="fas fa-calendar-alt"></i>
                                                            </button>
                                                            
                                                            <form method="POST" style="display: inline;" 
                                                                  onsubmit="return confirm('Are you sure you want to cancel this appointment?')">
                                                                <input type="hidden" name="appointment_id" value="<?php echo $appointment['appointment_id']; ?>">
                                                                <button type="submit" name="cancel_appointment" class="btn btn-sm btn-outline-danger">
                                                                    <i class="fas fa-times"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                        
                                                        <?php if($appointment['appointment_status'] == 'cancelled'): ?>
                                                            <button class="btn btn-sm btn-outline-primary add-notes-btn"
                                                                    data-appointment-id="<?php echo $appointment['appointment_id']; ?>">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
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
                                <a href="services.php" class="btn btn-primary">Book Your First Service</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- View Details Modal -->
    <div class="modal fade" id="viewDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Appointment Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="appointmentDetails">
                    <!-- Details loaded via AJAX -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Reschedule Modal -->
    <div class="modal fade" id="rescheduleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reschedule Appointment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="rescheduleForm">
                    <input type="hidden" name="appointment_id" id="reschedule_appointment_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">New Date</label>
                            <input type="date" class="form-control" name="new_date" id="new_date" required 
                                   min="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">New Time</label>
                            <input type="time" class="form-control" name="new_time" id="new_time" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="reschedule_appointment" class="btn btn-primary">Reschedule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Notes Modal -->
    <div class="modal fade" id="addNotesModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Notes</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="addNotesForm">
                    <input type="hidden" name="appointment_id" id="notes_appointment_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Additional Notes</label>
                            <textarea class="form-control" name="notes" id="notes" rows="4" 
                                      placeholder="Add any additional notes about this cancelled appointment..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_notes" class="btn btn-primary">Save Notes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-close alerts
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // View appointment details
        document.addEventListener('DOMContentLoaded', function() {
            // View details buttons
            document.querySelectorAll('.view-details').forEach(button => {
                button.addEventListener('click', function() {
                    const appointmentId = this.getAttribute('data-appointment-id');
                    loadAppointmentDetails(appointmentId);
                });
            });

            // Reschedule buttons
            document.querySelectorAll('.reschedule-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const appointmentId = this.getAttribute('data-appointment-id');
                    const currentDate = this.getAttribute('data-current-date');
                    const currentTime = this.getAttribute('data-current-time');
                    
                    document.getElementById('reschedule_appointment_id').value = appointmentId;
                    document.getElementById('new_date').value = currentDate;
                    document.getElementById('new_time').value = currentTime;
                    
                    const rescheduleModal = new bootstrap.Modal(document.getElementById('rescheduleModal'));
                    rescheduleModal.show();
                });
            });

            // Add notes buttons
            document.querySelectorAll('.add-notes-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const appointmentId = this.getAttribute('data-appointment-id');
                    document.getElementById('notes_appointment_id').value = appointmentId;
                    
                    const notesModal = new bootstrap.Modal(document.getElementById('addNotesModal'));
                    notesModal.show();
                });
            });
        });

        function loadAppointmentDetails(appointmentId) {
            fetch('get_appointment_details.php?id=' + appointmentId)
                .then(response => response.json())
                .then(data => {
                    if(data.success) {
                        displayAppointmentDetails(data.appointment);
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Failed to load appointment details');
                });
        }

        function displayAppointmentDetails(appointment) {
            const modalContent = `
                <div class="row">
                    <div class="col-md-6">
                        <h6><i class="fas fa-info-circle me-2"></i>Appointment Info</h6>
                        <div class="appointment-details">
                            <div class="detail-row">
                                <div class="detail-label">Appointment ID:</div>
                                <div class="detail-value">#${appointment.appointment_id}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Status:</div>
                                <div class="detail-value">
                                    <span class="status-badge status-${appointment.appointment_status}">
                                        ${appointment.appointment_status_display}
                                    </span>
                                </div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Date:</div>
                                <div class="detail-value">${appointment.appointment_date_formatted}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Time:</div>
                                <div class="detail-value">${appointment.appointment_time_formatted}</div>
                            </div>
                            ${appointment.appointment_notes ? `
                            <div class="detail-row">
                                <div class="detail-label">Notes:</div>
                                <div class="detail-value">${appointment.appointment_notes}</div>
                            </div>` : ''}
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="fas fa-tools me-2"></i>Service Details</h6>
                        <div class="appointment-details">
                            <div class="detail-row">
                                <div class="detail-label">Service:</div>
                                <div class="detail-value">${appointment.service_name}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Description:</div>
                                <div class="detail-value">${appointment.service_description}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Price:</div>
                                <div class="detail-value">Ksh ${parseFloat(appointment.service_price).toFixed(2)}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Duration:</div>
                                <div class="detail-value">${appointment.service_duration || 'N/A'} minutes</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-md-6">
                        <h6><i class="fas fa-car me-2"></i>Vehicle Details</h6>
                        <div class="appointment-details">
                            <div class="detail-row">
                                <div class="detail-label">Model:</div>
                                <div class="detail-value">${appointment.vehicle_model}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Year:</div>
                                <div class="detail-value">${appointment.vehicle_year}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">License Plate:</div>
                                <div class="detail-value">${appointment.vehicle_license_plate}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Color:</div>
                                <div class="detail-value">${appointment.vehicle_color || 'N/A'}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="fas fa-user me-2"></i>Contact Info</h6>
                        <div class="appointment-details">
                            ${appointment.mechanic_name ? `
                            <div class="detail-row">
                                <div class="detail-label">Mechanic:</div>
                                <div class="detail-value">${appointment.mechanic_name}</div>
                            </div>
                            <div class="detail-row">
                                <div class="detail-label">Mechanic Phone:</div>
                                <div class="detail-value">${appointment.mechanic_phone || 'N/A'}</div>
                            </div>` : `
                            <div class="detail-row">
                                <div class="detail-label">Mechanic:</div>
                                <div class="detail-value"><em>Not assigned yet</em></div>
                            </div>`}
                            <div class="detail-row">
                                <div class="detail-label">Your Phone:</div>
                                <div class="detail-value">${appointment.phone || 'N/A'}</div>
                            </div>
                        </div>
                    </div>
                </div>
                ${appointment.appointment_location_name ? `
                <div class="row mt-3">
                    <div class="col-12">
                        <h6><i class="fas fa-map-marker-alt me-2"></i>Service Location</h6>
                        <div class="appointment-details">
                            <div class="detail-row">
                                <div class="detail-label">Location:</div>
                                <div class="detail-value">${appointment.appointment_location_name}</div>
                            </div>
                        </div>
                    </div>
                </div>` : ''}
            `;
            
            document.getElementById('appointmentDetails').innerHTML = modalContent;
            const modal = new bootstrap.Modal(document.getElementById('viewDetailsModal'));
            modal.show();
        }
    </script>
</body>
</html>
<?php
// Clean up
if(isset($appointments_stmt)) mysqli_stmt_close($appointments_stmt);
if(isset($appointments_result)) mysqli_free_result($appointments_result);
mysqli_close($conn);
?>