<?php
include('connection.php');
session_start();

if(!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true){
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];

// Check if user is a mechanic
$role_check = "SELECT r.role_name 
               FROM role_assignment ra 
               JOIN role r ON ra.role_assignment_role_id = r.role_id 
               WHERE ra.role_assignment_user_id = '$user_id' AND r.role_name = 'Mechanic'";
$role_result = mysqli_query($conn, $role_check);
$is_mechanic = mysqli_num_rows($role_result) > 0;

if(!$is_mechanic){
    header("Location: dashboard.php");
    exit();
}

// Get mechanic profile
$profile_query = "SELECT * FROM mechanic_profiles WHERE profile_user_id = '$user_id'";
$profile_result = mysqli_query($conn, $profile_query);
$profile = mysqli_fetch_assoc($profile_result);

// Get mechanic skills
$skills_query = "SELECT s.service_id, s.service_name, ms.skill_experience_level 
                 FROM mechanic_skills ms 
                 JOIN services s ON ms.skill_service_id = s.service_id 
                 WHERE ms.skill_user_id = '$user_id'";
$skills_result = mysqli_query($conn, $skills_query);

// Get mechanic availability
$availability_query = "SELECT * FROM mechanic_availability 
                       WHERE availability_user_id = '$user_id' 
                       ORDER BY FIELD(availability_day, 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday')";
$availability_result = mysqli_query($conn, $availability_query);

// Get available services for skills
$services_query = "SELECT * FROM services WHERE service_active = 1";
$services_result = mysqli_query($conn, $services_query);

// Update profile if form submitted
if(isset($_POST['update_profile'])){
    $bio = mysqli_real_escape_string($conn, $_POST['profile_bio']);
    $experience = mysqli_real_escape_string($conn, $_POST['profile_experience_years']);
    $specialization = mysqli_real_escape_string($conn, $_POST['profile_specialization']);
    $hourly_rate = mysqli_real_escape_string($conn, $_POST['profile_hourly_rate']);
    $is_available = isset($_POST['profile_is_available']) ? 1 : 0;
    
    if($profile){
        // Update existing profile
        $update_query = "UPDATE mechanic_profiles SET 
                        profile_bio = '$bio',
                        profile_experience_years = '$experience',
                        profile_specialization = '$specialization',
                        profile_hourly_rate = '$hourly_rate',
                        profile_is_available = '$is_available',
                        profile_updated_at = NOW()
                        WHERE profile_user_id = '$user_id'";
    } else {
        // Create new profile
        $update_query = "INSERT INTO mechanic_profiles 
                        (profile_user_id, profile_bio, profile_experience_years, profile_specialization, profile_hourly_rate, profile_is_available)
                        VALUES ('$user_id', '$bio', '$experience', '$specialization', '$hourly_rate', '$is_available')";
    }
    
    if(mysqli_query($conn, $update_query)){
        $success = "Profile updated successfully!";
        // Refresh profile data
        $profile_result = mysqli_query($conn, $profile_query);
        $profile = mysqli_fetch_assoc($profile_result);
    } else {
        $error = "Error updating profile: " . mysqli_error($conn);
    }
}

// Update skills if form submitted
if(isset($_POST['update_skills'])){
    // Remove existing skills
    $delete_skills = "DELETE FROM mechanic_skills WHERE skill_user_id = '$user_id'";
    mysqli_query($conn, $delete_skills);
    
    // Add new skills
    if(isset($_POST['skills']) && is_array($_POST['skills'])){
        foreach($_POST['skills'] as $service_id => $skill_data){
            $experience_level = mysqli_real_escape_string($conn, $skill_data['level']);
            $insert_skill = "INSERT INTO mechanic_skills (skill_user_id, skill_service_id, skill_experience_level)
                            VALUES ('$user_id', '$service_id', '$experience_level')";
            mysqli_query($conn, $insert_skill);
        }
        $skills_success = "Skills updated successfully!";
    }
}

// Update availability if form submitted
if(isset($_POST['update_availability'])){
    // Remove existing availability
    $delete_availability = "DELETE FROM mechanic_availability WHERE availability_user_id = '$user_id'";
    mysqli_query($conn, $delete_availability);
    
    // Add new availability
    $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    foreach($days as $day){
        if(isset($_POST['availability'][$day]['active'])){
            $start_time = mysqli_real_escape_string($conn, $_POST['availability'][$day]['start']);
            $end_time = mysqli_real_escape_string($conn, $_POST['availability'][$day]['end']);
            $insert_availability = "INSERT INTO mechanic_availability 
                                   (availability_user_id, availability_day, availability_start_time, availability_end_time)
                                   VALUES ('$user_id', '$day', '$start_time', '$end_time')";
            mysqli_query($conn, $insert_availability);
        }
    }
    $availability_success = "Availability updated successfully!";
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
    <title>Mechanic Profile - AutoAssist</title>
    <style>
        .sidebar {
            background-color: #f8f9fa;
            min-height: calc(100vh - 76px);
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .skill-level-badge {
            font-size: 0.75em;
        }
        .availability-day {
            border-left: 4px solid #0d6efd;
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
                        <a href="mechanic.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-tools me-2"></i>Mechanic Dashboard
                        </a>
                        <a href="appointments.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-calendar-check me-2"></i>My Appointments
                        </a>
                        <a href="mechanic_profile.php" class="list-group-item list-group-item-action active">
                            <i class="fas fa-user-cog me-2"></i>My Profile
                        </a>
                        <a href="profile.php" class="list-group-item list-group-item-action">
                            <i class="fas fa-user me-2"></i>User Profile
                        </a>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content">
                <!-- Profile Overview -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                                <h4 class="mb-0"><i class="fas fa-id-card me-2"></i>Mechanic Profile Overview</h4>
                                <?php if($profile && $profile['profile_is_available']): ?>
                                    <span class="badge bg-success">Available</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Not Available</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3 text-center">
                                        <div class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 100px; height: 100px;">
                                            <i class="fas fa-tools fa-3x text-primary"></i>
                                        </div>
                                        <h5 class="mt-3"><?php echo htmlspecialchars($_SESSION['username']); ?></h5>
                                        <div class="text-warning mb-2">
                                            <?php for($i = 1; $i <= 5; $i++): ?>
                                                <i class="fas fa-star<?php echo ($i <= ($profile['profile_rating'] ?? 0)) ? '' : '-o'; ?>"></i>
                                            <?php endfor; ?>
                                            <small class="text-muted">(<?php echo number_format($profile['profile_rating'] ?? 0, 1); ?>)</small>
                                        </div>
                                        <p class="text-muted"><?php echo $profile['profile_total_jobs'] ?? 0; ?> jobs completed</p>
                                    </div>
                                    <div class="col-md-9">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <p><strong>Experience:</strong> <?php echo $profile['profile_experience_years'] ?? 0; ?> years</p>
                                                <p><strong>Specialization:</strong> <?php echo htmlspecialchars($profile['profile_specialization'] ?? 'Not specified'); ?></p>
                                            </div>
                                            <div class="col-md-6">
                                                <p><strong>Hourly Rate:</strong> Kshs.  <?php echo number_format($profile['profile_hourly_rate'] ?? 0, 2); ?></p>
                                                <p><strong>Member Since:</strong> <?php echo date('M j, Y', strtotime($profile['profile_created_at'] ?? 'now')); ?></p>
                                            </div>
                                        </div>
                                        <?php if(!empty($profile['profile_bio'])): ?>
                                            <div class="mt-3">
                                                <strong>Bio:</strong>
                                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($profile['profile_bio'])); ?></p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Profile Settings -->
                    <div class="col-lg-6 mb-4">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Profile Settings</h5>
                            </div>
                            <div class="card-body">
                                <?php if(isset($success)): ?>
                                    <div class="alert alert-success"><?php echo $success; ?></div>
                                <?php endif; ?>
                                <?php if(isset($error)): ?>
                                    <div class="alert alert-danger"><?php echo $error; ?></div>
                                <?php endif; ?>

                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label">Bio</label>
                                        <textarea class="form-control" name="profile_bio" rows="3" placeholder="Tell customers about your experience and expertise..."><?php echo htmlspecialchars($profile['profile_bio'] ?? ''); ?></textarea>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Years of Experience</label>
                                            <input type="number" class="form-control" name="profile_experience_years" min="0" max="50" value="<?php echo $profile['profile_experience_years'] ?? 0; ?>">
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Hourly Rate (Kshs.)</label>
                                            <input type="number" class="form-control" name="profile_hourly_rate" min="0" step="0.01" value="<?php echo $profile['profile_hourly_rate'] ?? 0; ?>">
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Specialization</label>
                                        <input type="text" class="form-control" name="profile_specialization" value="<?php echo htmlspecialchars($profile['profile_specialization'] ?? ''); ?>" placeholder="e.g., Engine Specialist, Brake Systems, etc.">
                                    </div>

                                    <div class="mb-3 form-check">
                                        <input type="checkbox" class="form-check-input" name="profile_is_available" id="profile_is_available" <?php echo ($profile['profile_is_available'] ?? 1) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="profile_is_available">Available for new appointments</label>
                                    </div>
                                    
                                    <button type="submit" name="update_profile" class="btn btn-primary">
                                        <i class="fas fa-save me-2"></i>Update Profile
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Skills Management -->
                    <div class="col-lg-6 mb-4">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-cogs me-2"></i>My Skills</h5>
                            </div>
                            <div class="card-body">
                                <?php if(isset($skills_success)): ?>
                                    <div class="alert alert-success"><?php echo $skills_success; ?></div>
                                <?php endif; ?>

                                <form method="POST">
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Service</th>
                                                    <th>Experience Level</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php while($service = mysqli_fetch_assoc($services_result)): ?>
                                                    <?php 
                                                    // Check if mechanic has this skill
                                                    $has_skill = false;
                                                    $skill_level = 'intermediate';
                                                    mysqli_data_seek($skills_result, 0);
                                                    while($skill = mysqli_fetch_assoc($skills_result)){
                                                        if($skill['service_id'] == $service['service_id']){
                                                            $has_skill = true;
                                                            $skill_level = $skill['skill_experience_level'];
                                                            break;
                                                        }
                                                    }
                                                    ?>
                                                    <tr>
                                                        <td>
                                                            <div class="form-check">
                                                                <input class="form-check-input skill-checkbox" type="checkbox" name="skills[<?php echo $service['service_id']; ?>][active]" <?php echo $has_skill ? 'checked' : ''; ?>>
                                                                <label class="form-check-label"><?php echo htmlspecialchars($service['service_name']); ?></label>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <select class="form-select form-select-sm skill-level" name="skills[<?php echo $service['service_id']; ?>][level]" <?php echo $has_skill ? '' : 'disabled'; ?>>
                                                                <option value="beginner" <?php echo $skill_level == 'beginner' ? 'selected' : ''; ?>>Beginner</option>
                                                                <option value="intermediate" <?php echo $skill_level == 'intermediate' ? 'selected' : ''; ?>>Intermediate</option>
                                                                <option value="expert" <?php echo $skill_level == 'expert' ? 'selected' : ''; ?>>Expert</option>
                                                            </select>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <button type="submit" name="update_skills" class="btn btn-success">
                                        <i class="fas fa-save me-2"></i>Update Skills
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Availability Management -->
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Weekly Availability</h5>
                            </div>
                            <div class="card-body">
                                <?php if(isset($availability_success)): ?>
                                    <div class="alert alert-success"><?php echo $availability_success; ?></div>
                                <?php endif; ?>

                                <form method="POST">
                                    <div class="row">
                                        <?php 
                                        $days = [
                                            'monday' => 'Monday',
                                            'tuesday' => 'Tuesday', 
                                            'wednesday' => 'Wednesday',
                                            'thursday' => 'Thursday',
                                            'friday' => 'Friday',
                                            'saturday' => 'Saturday',
                                            'sunday' => 'Sunday'
                                        ];
                                        
                                        // Store availability in array for easy access
                                        $availability_data = [];
                                        while($avail = mysqli_fetch_assoc($availability_result)){
                                            $availability_data[$avail['availability_day']] = $avail;
                                        }
                                        ?>
                                        
                                        <?php foreach($days as $day_key => $day_name): ?>
                                            <?php $day_avail = $availability_data[$day_key] ?? null; ?>
                                            <div class="col-md-6 col-lg-4 mb-3">
                                                <div class="availability-day p-3 bg-light rounded">
                                                    <div class="form-check mb-2">
                                                        <input class="form-check-input day-checkbox" type="checkbox" name="availability[<?php echo $day_key; ?>][active]" <?php echo $day_avail ? 'checked' : ''; ?>>
                                                        <label class="form-check-label fw-bold"><?php echo $day_name; ?></label>
                                                    </div>
                                                    <div class="row">
                                                        <div class="col-6">
                                                            <label class="form-label small">Start Time</label>
                                                            <input type="time" class="form-control form-control-sm time-input" name="availability[<?php echo $day_key; ?>][start]" value="<?php echo $day_avail ? substr($day_avail['availability_start_time'], 0, 5) : '09:00'; ?>" <?php echo $day_avail ? '' : 'disabled'; ?>>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label small">End Time</label>
                                                            <input type="time" class="form-control form-control-sm time-input" name="availability[<?php echo $day_key; ?>][end]" value="<?php echo $day_avail ? substr($day_avail['availability_end_time'], 0, 5) : '17:00'; ?>" <?php echo $day_avail ? '' : 'disabled'; ?>>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="submit" name="update_availability" class="btn btn-warning">
                                        <i class="fas fa-save me-2"></i>Update Availability
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enable/disable skill level based on checkbox
        document.querySelectorAll('.skill-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const skillLevel = this.closest('tr').querySelector('.skill-level');
                skillLevel.disabled = !this.checked;
            });
        });

        // Enable/disable time inputs based on day checkbox
        document.querySelectorAll('.day-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const dayCard = this.closest('.availability-day');
                const timeInputs = dayCard.querySelectorAll('.time-input');
                timeInputs.forEach(input => {
                    input.disabled = !this.checked;
                });
            });
        });
    </script>
</body>
</html>
<?php
mysqli_close($conn);
?>