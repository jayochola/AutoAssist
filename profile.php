<?php
include('connection.php');
session_start();

if(!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true){
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];
$error = '';
$success = '';

// Get user data
$user_query = "SELECT * FROM users WHERE user_id = '$user_id'";
$user_result = mysqli_query($conn, $user_query);
$user = mysqli_fetch_assoc($user_result);

// Update profile
if(isset($_POST['update_profile'])){
    $name = mysqli_real_escape_string($conn, $_POST['user_name']);
    $email = mysqli_real_escape_string($conn, $_POST['user_email']);
    $phone = mysqli_real_escape_string($conn, $_POST['user_phone']);
    $dob = mysqli_real_escape_string($conn, $_POST['user_dob']);
    
    $update_query = "UPDATE users SET user_name='$name', user_email='$email', user_phone='$phone', user_dob='$dob' WHERE user_id='$user_id'";
    
    if(mysqli_query($conn, $update_query)){
        $_SESSION['username'] = $name;
        $success = "Profile updated successfully!";
        $user_result = mysqli_query($conn, $user_query);
        $user = mysqli_fetch_assoc($user_result);
    } else {
        $error = "Error: " . mysqli_error($conn);
    }
}

// Delete account
if(isset($_POST['delete_account'])){
    $confirm_text = mysqli_real_escape_string($conn, $_POST['confirm_text']);
    
    if(strtolower(trim($confirm_text)) === 'delete my account'){
        // Delete user
        $delete_query = "DELETE FROM users WHERE user_id='$user_id'";
        
        if(mysqli_query($conn, $delete_query)){
            session_destroy();
            header("Location: index.php?account_deleted=1");
            exit();
        } else {
            $error = "Failed to delete account: " . mysqli_error($conn);
        }
    } else {
        $error = "Please type 'delete my account' exactly as shown to confirm.";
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
    <title>My Profile - AutoAssist</title>
    <style>
        .sidebar {
            background-color: #f8f9fa;
            min-height: calc(100vh - 76px);
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .danger-zone {
            border: 2px solid #dc3545;
            border-radius: 8px;
            padding: 20px;
            margin-top: 30px;
            background-color: #fff5f5;
        }
        .delete-btn {
            transition: all 0.3s ease;
        }
        .delete-btn:hover {
            transform: scale(1.02);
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
                <div class="position-sticky pt-3">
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
                        <a href="appointments.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-calendar-check me-2"></i>Appointments
                        </a>
                        <a href="profile.php" class="list-group-item list-group-item-action active">
                            <i class="fas fa-user-cog me-2"></i>Profile Settings
                        </a>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="fas fa-user-cog me-2"></i>My Profile</h4>
                    </div>
                    <div class="card-body">
                        <?php if($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <!-- Profile Update Form -->
                        <form method="POST" class="mb-4">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" name="user_name" value="<?php echo htmlspecialchars($user['user_name']); ?>" required>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email *</label>
                                    <input type="email" class="form-control" name="user_email" value="<?php echo htmlspecialchars($user['user_email']); ?>" required>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Phone</label>
                                    <input type="text" class="form-control" name="user_phone" value="<?php echo htmlspecialchars($user['user_phone'] ?? ''); ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" name="user_dob" value="<?php echo htmlspecialchars($user['user_dob'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Member Since</label>
                                    <input type="text" class="form-control" value="<?php echo date('F j, Y', strtotime($user['user_date_joined'])); ?>" readonly disabled>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">User ID</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['user_id']); ?>" readonly disabled>
                                </div>
                            </div>
                            
                            <div class="d-flex gap-2">
                                <button type="submit" name="update_profile" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Update Profile
                                </button>
                                <a href="dashboard.php" class="btn btn-outline-secondary">Cancel</a>
                            </div>
                        </form>

                        <!-- Danger Zone - Delete Account -->
                        <div class="danger-zone">
                            <h5 class="text-danger mb-3">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                            <p class="text-muted mb-3">
                                <strong>Warning:</strong> Deleting your account is permanent. All your data including vehicles, appointments, and personal information will be removed immediately.
                            </p>
                            
                            <!-- Delete Account Form -->
                            <form method="POST" id="deleteForm" onsubmit="return confirmDelete()">
                                <div class="mb-3">
                                    <label class="form-label">
                                        To confirm deletion, type: <code>delete my account</code>
                                    </label>
                                    <input type="text" class="form-control" name="confirm_text" 
                                           placeholder="Type: delete my account" 
                                           required>
                                </div>
                                <button type="submit" name="delete_account" class="btn btn-danger delete-btn">
                                    <i class="fas fa-trash-alt me-2"></i>Delete My Account
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmDelete() {
            return confirm("Are you absolutely sure? This will permanently delete your account and all associated data. This action cannot be undone!");
        }
    </script>
</body>
</html>
<?php
mysqli_close($conn);
?>