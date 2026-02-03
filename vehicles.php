<?php
include('connection.php');
session_start();

if(!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true){
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];
$message = '';

// Add new vehicle
if(isset($_POST['add_vehicle'])){
    $model = mysqli_real_escape_string($conn, $_POST['model']);
    $year = mysqli_real_escape_string($conn, $_POST['year']);
    $license_plate = mysqli_real_escape_string($conn, $_POST['license_plate']);
    $color = mysqli_real_escape_string($conn, $_POST['color']);
    $vin = mysqli_real_escape_string($conn, $_POST['vin']);

    // Check if license plate already exists
    $check_plate = "SELECT * FROM vehicles WHERE vehicle_license_plate = '$license_plate'";
    $plate_result = mysqli_query($conn, $check_plate);
    
    if(mysqli_num_rows($plate_result) > 0){
        $message = '<div class="alert alert-danger">License plate already exists!</div>';
    } else {
        $query = "INSERT INTO vehicles (vehicle_user_id, vehicle_model, vehicle_year, vehicle_license_plate, vehicle_color, vehicle_vin) 
                  VALUES ('$user_id', '$model', '$year', '$license_plate', '$color', '$vin')";
        
        if(mysqli_query($conn, $query)){
            $message = '<div class="alert alert-success">Vehicle added successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Error adding vehicle: ' . mysqli_error($conn) . '</div>';
        }
    }
}

// Update vehicle
if(isset($_POST['update_vehicle'])){
    $vehicle_id = mysqli_real_escape_string($conn, $_POST['vehicle_id']);
    $model = mysqli_real_escape_string($conn, $_POST['model']);
    $year = mysqli_real_escape_string($conn, $_POST['year']);
    $license_plate = mysqli_real_escape_string($conn, $_POST['license_plate']);
    $color = mysqli_real_escape_string($conn, $_POST['color']);
    $vin = mysqli_real_escape_string($conn, $_POST['vin']);

    // Check ownership
    $check_ownership = "SELECT * FROM vehicles WHERE vehicle_id = '$vehicle_id' AND vehicle_user_id = '$user_id'";
    $ownership_result = mysqli_query($conn, $check_ownership);
    
    if(mysqli_num_rows($ownership_result) > 0){
        // Check if license plate already exists for another vehicle
        $check_plate = "SELECT * FROM vehicles WHERE vehicle_license_plate = '$license_plate' AND vehicle_id != '$vehicle_id'";
        $plate_result = mysqli_query($conn, $check_plate);
        
        if(mysqli_num_rows($plate_result) > 0){
            $message = '<div class="alert alert-danger">License plate already exists for another vehicle!</div>';
        } else {
            $update_query = "UPDATE vehicles SET 
                            vehicle_model = '$model',
                            vehicle_year = '$year',
                            vehicle_license_plate = '$license_plate',
                            vehicle_color = '$color',
                            vehicle_vin = '$vin'
                            WHERE vehicle_id = '$vehicle_id' AND vehicle_user_id = '$user_id'";
            
            if(mysqli_query($conn, $update_query)){
                $message = '<div class="alert alert-success">Vehicle updated successfully!</div>';
                // Redirect to clear the edit_id from URL
                header("Location: vehicles.php");
                exit();
            } else {
                $message = '<div class="alert alert-danger">Error updating vehicle: ' . mysqli_error($conn) . '</div>';
            }
        }
    } else {
        $message = '<div class="alert alert-danger">Vehicle not found or access denied.</div>';
    }
}

// Delete vehicle
if(isset($_GET['delete_id'])){
    $delete_id = mysqli_real_escape_string($conn, $_GET['delete_id']);
    $check_ownership = "SELECT * FROM vehicles WHERE vehicle_id = '$delete_id' AND vehicle_user_id = '$user_id'";
    $result = mysqli_query($conn, $check_ownership);
    
    if(mysqli_num_rows($result) > 0){
        $delete_query = "DELETE FROM vehicles WHERE vehicle_id = '$delete_id'";
        if(mysqli_query($conn, $delete_query)){
            $message = '<div class="alert alert-success">Vehicle deleted successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Error deleting vehicle: ' . mysqli_error($conn) . '</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">Vehicle not found or access denied.</div>';
    }
}

// Get user's vehicles
$vehicles_query = "SELECT * FROM vehicles WHERE vehicle_user_id = '$user_id' ORDER BY vehicle_id DESC";
$vehicles_result = mysqli_query($conn, $vehicles_query);

// Get vehicle data for editing (if edit_id is set)
$edit_vehicle = null;
$show_edit_modal = false;
if(isset($_GET['edit_id'])){
    $edit_id = mysqli_real_escape_string($conn, $_GET['edit_id']);
    $edit_query = "SELECT * FROM vehicles WHERE vehicle_id = '$edit_id' AND vehicle_user_id = '$user_id'";
    $edit_result = mysqli_query($conn, $edit_query);
    if(mysqli_num_rows($edit_result) > 0){
        $edit_vehicle = mysqli_fetch_assoc($edit_result);
        $show_edit_modal = true;
    } else {
        $message = '<div class="alert alert-danger">Vehicle not found or access denied.</div>';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <title>My Vehicles - AutoAssist</title>
    <style>
        .sidebar {
            background-color: #f8f9fa;
            min-height: calc(100vh - 56px);
            border-right: 1px solid #dee2e6;
        }
        .vehicle-card {
            transition: transform 0.3s;
        }
        .vehicle-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .vehicle-info p {
            margin-bottom: 0.5rem;
        }
        .card-footer .btn {
            border-radius: 0;
        }
        .card-footer .btn:first-child {
            border-bottom-left-radius: 0.375rem;
        }
        .card-footer .btn:last-child {
            border-bottom-right-radius: 0.375rem;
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
                    <a href="vehicles.php" class="list-group-item list-group-item-action active">
                        <i class="fas fa-car me-2"></i>My Vehicles
                    </a>
                    <a href="services.php" class="list-group-item list-group-item-action">
                        <i class="fas fa-tools me-2"></i>Services
                    </a>
                    <a href="appointments.php" class="list-group-item list-group-item-action">
                        <i class="fas fa-calendar-check me-2"></i>Appointments
                    </a>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="fas fa-car me-2"></i>My Vehicles</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addVehicleModal">
                        <i class="fas fa-plus me-1"></i>Add Vehicle
                    </button>
                </div>

                <?php echo $message; ?>

                <div class="row">
                    <?php if($vehicles_result && mysqli_num_rows($vehicles_result) > 0): ?>
                        <?php while($vehicle = mysqli_fetch_assoc($vehicles_result)): ?>
                            <div class="col-md-6 col-lg-4 mb-4">
                                <div class="card vehicle-card h-100">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="card-title mb-0">
                                            <i class="fas fa-car me-2"></i><?php echo htmlspecialchars($vehicle['vehicle_model']); ?>
                                            <span class="badge bg-light text-dark float-end"><?php echo htmlspecialchars($vehicle['vehicle_year']); ?></span>
                                        </h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="vehicle-info">
                                            <p><strong><i class="fas fa-id-card me-1"></i>License Plate:</strong><br>
                                            <span class="badge bg-secondary"><?php echo htmlspecialchars($vehicle['vehicle_license_plate']); ?></span></p>
                                            <p><strong><i class="fas fa-palette me-1"></i>Color:</strong> <?php echo htmlspecialchars($vehicle['vehicle_color']); ?></p>
                                            <p><strong><i class="fas fa-barcode me-1"></i>VIN:</strong> 
                                            <?php echo $vehicle['vehicle_vin'] ? htmlspecialchars($vehicle['vehicle_vin']) : '<em class="text-muted">Not provided</em>'; ?></p>
                                            <p><strong><i class="fas fa-calendar me-1"></i>Added:</strong> 
                                            <?php echo date('M d, Y', strtotime($vehicle['vehicle_created_at'])); ?></p>
                                        </div>
                                    </div>
                                    <div class="card-footer">
                                        <div class="btn-group w-100">
                                            <a href="services.php?vehicle_id=<?php echo $vehicle['vehicle_id']; ?>" class="btn btn-success btn-sm">
                                                <i class="fas fa-tools me-1"></i>Service
                                            </a>
                                            <a href="vehicles.php?edit_id=<?php echo $vehicle['vehicle_id']; ?>" class="btn btn-warning btn-sm">
                                                <i class="fas fa-edit me-1"></i>Edit
                                            </a>
                                            <a href="vehicles.php?delete_id=<?php echo $vehicle['vehicle_id']; ?>" class="btn btn-danger btn-sm" 
                                               onclick="return confirm('Are you sure you want to delete this vehicle? This action cannot be undone.')">
                                                <i class="fas fa-trash me-1"></i>Delete
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-12">
                            <div class="alert alert-info text-center py-5">
                                <i class="fas fa-car fa-4x mb-3 text-muted"></i>
                                <h4>No Vehicles Added Yet</h4>
                                <p class="mb-4">Add your first vehicle to get started with AutoAssist services.</p>
                                <button class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#addVehicleModal">
                                    <i class="fas fa-plus me-1"></i>Add Your First Vehicle
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Vehicle Modal -->
    <div class="modal fade" id="addVehicleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Vehicle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Vehicle Model *</label>
                            <input type="text" class="form-control" name="model" required 
                                   placeholder="e.g., Toyota Corolla">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Year *</label>
                            <input type="number" class="form-control" name="year" 
                                   min="1990" max="<?php echo date('Y') + 1; ?>" required
                                   placeholder="<?php echo date('Y'); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">License Plate *</label>
                            <input type="text" class="form-control" name="license_plate" required 
                                   placeholder="e.g., ABC-1234">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Color</label>
                            <input type="text" class="form-control" name="color" 
                                   placeholder="e.g., Red">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">VIN (Vehicle Identification Number)</label>
                            <input type="text" class="form-control" name="vin" 
                                   placeholder="17-character VIN (optional)">
                            <small class="text-muted">Optional 17-character vehicle identification number</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_vehicle" class="btn btn-primary">Add Vehicle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Vehicle Modal -->
    <?php if($edit_vehicle): ?>
    <div class="modal fade" id="editVehicleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Vehicle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="window.location.href='vehicles.php'"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="vehicle_id" value="<?php echo $edit_vehicle['vehicle_id']; ?>">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Vehicle Model *</label>
                            <input type="text" class="form-control" name="model" required 
                                   value="<?php echo htmlspecialchars($edit_vehicle['vehicle_model']); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Year *</label>
                            <input type="number" class="form-control" name="year" 
                                   min="1990" max="<?php echo date('Y') + 1; ?>" required
                                   value="<?php echo htmlspecialchars($edit_vehicle['vehicle_year']); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">License Plate *</label>
                            <input type="text" class="form-control" name="license_plate" required 
                                   value="<?php echo htmlspecialchars($edit_vehicle['vehicle_license_plate']); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Color</label>
                            <input type="text" class="form-control" name="color" 
                                   value="<?php echo htmlspecialchars($edit_vehicle['vehicle_color']); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">VIN (Vehicle Identification Number)</label>
                            <input type="text" class="form-control" name="vin" 
                                   value="<?php echo htmlspecialchars($edit_vehicle['vehicle_vin']); ?>">
                            <small class="text-muted">Optional 17-character vehicle identification number</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="window.location.href='vehicles.php'">Cancel</button>
                        <button type="submit" name="update_vehicle" class="btn btn-primary">Update Vehicle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Automatically show edit modal if edit_id is in URL
        document.addEventListener('DOMContentLoaded', function() {
            <?php if($show_edit_modal): ?>
                const editModal = new bootstrap.Modal(document.getElementById('editVehicleModal'));
                editModal.show();
                
                // Close modal and redirect when hidden
                document.getElementById('editVehicleModal').addEventListener('hidden.bs.modal', function () {
                    // Remove edit_id from URL without refreshing
                    window.history.replaceState({}, document.title, 'vehicles.php');
                });
            <?php endif; ?>
            
            // Automatically close alerts after 5 seconds
            setTimeout(function() {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(function(alert) {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });
            }, 5000);
        });
    </script>
</body>
</html>
<?php
mysqli_close($conn);
?>