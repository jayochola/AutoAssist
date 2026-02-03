<?php
session_start();
include('connection.php');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];
$username = $_SESSION['username'];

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

// Get available services
$services_query = "SELECT * FROM services WHERE service_active = TRUE";
$services_result = mysqli_query($conn, $services_query);

// Handle booking submission
if (isset($_POST['book_mechanic'])) {
    $vehicle_id = intval($_POST['vehicle_id']);
    $service_id = intval($_POST['service_id']);
    $appointment_date_str = mysqli_real_escape_string($conn, $_POST['appointment_date']);
    $appointment_time_str = mysqli_real_escape_string($conn, $_POST['appointment_time']);
    $special_instructions = mysqli_real_escape_string($conn, $_POST['special_instructions']);
    
    // Combine date and time
    $appointment_datetime = $appointment_date_str . ' ' . $appointment_time_str . ':00';
    $appointment_timestamp = strtotime($appointment_datetime);
    
    if ($appointment_timestamp < time()) {
        $_SESSION['error'] = "Appointment date must be in the future";
        header("Location: book_mechanic.php");
        exit();
    }
    
    // Get location data for the appointment
    $location_name = $current_location ? $current_location['location_name'] : "User Location";
    $latitude = $current_location ? $current_location['location_latitude'] : null;
    $longitude = $current_location ? $current_location['location_longitude'] : null;
    
    // Insert appointment
    $insert_appointment = "INSERT INTO appointments 
                          (appointment_user_id, appointment_vehicle_id, appointment_service_id, 
                           appointment_date, appointment_status, appointment_notes,
                           appointment_location_name, appointment_latitude, appointment_longitude) 
                          VALUES (?, ?, ?, ?, 'pending', ?, ?, ?, ?)";
    
    $stmt = mysqli_prepare($conn, $insert_appointment);
    mysqli_stmt_bind_param($stmt, "iiisssss", 
        $user_id, 
        $vehicle_id, 
        $service_id, 
        $appointment_datetime,
        $special_instructions,
        $location_name,
        $latitude,
        $longitude
    );
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['success'] = "Mechanic booked successfully! We'll send you a confirmation shortly.";
        header("Location: driver.php");
        exit();
    } else {
        $error = "Error booking mechanic: " . mysqli_error($conn);
    }
}

// Get vehicles count
$vehicles_count = mysqli_num_rows($vehicles_result);
mysqli_data_seek($vehicles_result, 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Mechanic - AutoAssist</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <style>
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box; 
        }
        
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }
        
        .header { 
            background: rgba(255, 255, 255, 0.95); 
            backdrop-filter: blur(10px);
            padding: 1rem 2rem; 
            display: flex; 
            justify-content: space-between; 
            align-items: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        
        .logo { 
            display: flex; 
            align-items: center; 
            gap: 15px; 
        }
        
        .logo img { 
            width: 45px; 
            height: 45px; 
            border-radius: 50%;
        }
        
        .logo h1 { 
            font-size: 1.8rem; 
            font-weight: 700;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .nav { 
            display: flex; 
            gap: 25px; 
        }
        
        .nav a { 
            color: #2c3e50; 
            text-decoration: none; 
            font-weight: 600;
            padding: 8px 16px;
            border-radius: 25px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .nav a:hover { 
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            transform: translateY(-2px);
        }
        
        .container { 
            max-width: 1200px; 
            margin: 30px auto; 
            padding: 0 20px; 
        }
        
        .booking-section { 
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 2.5rem; 
            border-radius: 20px; 
            margin-bottom: 30px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            border: 1px solid rgba(255,255,255,0.2);
        }
        
        .booking-section h1 { 
            font-size: 2.5rem; 
            margin-bottom: 10px;
            background: linear-gradient(135deg, #2c3e50, #3498db);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .booking-section p { 
            font-size: 1.2rem; 
            color: #7f8c8d; 
            margin-bottom: 25px;
        }
        
        .booking-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-top: 30px;
        }
        
        .form-section, .services-section {
            background: rgba(248, 249, 250, 0.8);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 1rem;
            background: white;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }
        
        .btn { 
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white; 
            padding: 12px 25px; 
            border: none; 
            border-radius: 50px; 
            cursor: pointer; 
            text-decoration: none; 
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.3);
        }
        
        .btn:hover { 
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4);
        }
        
        .btn-success { 
            background: linear-gradient(135deg, #27ae60, #219a52);
            box-shadow: 0 4px 15px rgba(39, 174, 96, 0.3);
        }
        
        .btn-block {
            width: 100%;
            justify-content: center;
            padding: 15px;
            font-size: 1.1rem;
        }
        
        .location-info {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .location-info h3 {
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .services-list {
            max-height: 500px;
            overflow-y: auto;
        }
        
        .service-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 15px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            border-left: 4px solid #3498db;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .service-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(0,0,0,0.1);
        }
        
        .service-card.selected {
            border-left-color: #27ae60;
            background: rgba(39, 174, 96, 0.05);
        }
        
        .service-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }
        
        .service-name {
            font-size: 1.3rem;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .service-price {
            font-size: 1.2rem;
            font-weight: 700;
            color: #27ae60;
        }
        
        .service-description {
            color: #7f8c8d;
            margin-bottom: 10px;
            line-height: 1.5;
        }
        
        .service-features {
            display: flex;
            gap: 10px;
            margin-top: 10px;
            flex-wrap: wrap;
        }
        
        .service-feature {
            background: rgba(52, 152, 219, 0.1);
            color: #3498db;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .error-message {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            color: white;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
            font-weight: 600;
        }
        
        .success-message {
            background: linear-gradient(135deg, #27ae60, #219a52);
            color: white;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
            font-weight: 600;
        }
        
        .datetime-group {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .no-vehicles {
            text-align: center;
            padding: 30px;
            color: #7f8c8d;
            background: #f8f9fa;
            border-radius: 10px;
            margin: 20px 0;
        }
        
        .no-vehicles i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #bdc3c7;
        }
        
        @media (max-width: 768px) {
            .booking-grid {
                grid-template-columns: 1fr;
            }
            
            .nav {
                flex-direction: column;
                gap: 10px;
            }
            
            .header {
                flex-direction: column;
                gap: 15px;
            }
            
            .datetime-group {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">
            <img src="images/logo.png" alt="AutoAssist">
            <h1>Auto<span>Assist</span></h1>
        </div>
        <div class="nav">
            <a href="driver.php"><i class="fas fa-home"></i> Dashboard</a>
            <a href="book_mechanic.php" style="background: linear-gradient(135deg, #667eea, #764ba2); color: white;">
                <i class="fas fa-tools"></i> Book Mechanic
            </a>
            <a href="my_requests.php"><i class="fas fa-list"></i> My Requests</a>
            <a href="vehicles.php"><i class="fas fa-car"></i> My Vehicles</a>
            <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>

    <div class="container">
        <!-- Success Message -->
        <?php if(isset($_SESSION['success'])): ?>
            <div class="success-message">
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <!-- Error Message -->
        <?php if(isset($error)): ?>
            <div class="error-message">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <!-- Booking Section -->
        <div class="booking-section">
            <h1>Book a Mechanic <i class="fas fa-tools"></i></h1>
            <p>Schedule a mechanic visit for your vehicle at your preferred location</p>
            
            <!-- Location Info -->
            <?php if($current_location): ?>
            <div class="location-info">
                <h3><i class="fas fa-map-marker-alt"></i> Service Location</h3>
                <p><strong><?php echo htmlspecialchars($current_location['location_name']); ?></strong></p>
                <p>Coordinates: <?php echo htmlspecialchars($current_location['location_latitude']); ?>, <?php echo htmlspecialchars($current_location['location_longitude']); ?></p>
                <a href="driver.php" class="btn" style="margin-top: 10px;">
                    <i class="fas fa-edit"></i> Change Location
                </a>
            </div>
            <?php else: ?>
            <div class="error-message">
                <p>You need to set your location first before booking a mechanic.</p>
                <a href="driver.php" class="btn" style="margin-top: 10px;">
                    <i class="fas fa-map-marker-alt"></i> Set Location
                </a>
            </div>
            <?php endif; ?>
            
            <?php if($current_location): ?>
            <div class="booking-grid">
                <!-- Booking Form -->
                <div class="form-section">
                    <h2><i class="fas fa-clipboard-list"></i> Booking Details</h2>
                    
                    <?php if($vehicles_count == 0): ?>
                    <div class="no-vehicles">
                        <i class="fas fa-car"></i>
                        <h3>No Vehicles Registered</h3>
                        <p>You need to register at least one vehicle before booking services.</p>
                        <a href="vehicles.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Add Vehicle
                        </a>
                    </div>
                    <?php else: ?>
                    <form method="POST" action="book_mechanic.php">
                        <!-- Vehicle Selection -->
                        <div class="form-group">
                            <label for="vehicle_id"><i class="fas fa-car"></i> Select Vehicle</label>
                            <select class="form-control" id="vehicle_id" name="vehicle_id" required>
                                <option value="">Choose your vehicle</option>
                                <?php while($vehicle = mysqli_fetch_assoc($vehicles_result)): ?>
                                    <option value="<?php echo $vehicle['vehicle_id']; ?>">
                                        <?php echo htmlspecialchars($vehicle['vehicle_model']); ?> - <?php echo htmlspecialchars($vehicle['vehicle_license_plate']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <!-- Service Selection -->
                        <div class="form-group">
                            <label for="service_id"><i class="fas fa-concierge-bell"></i> Select Service</label>
                            <select class="form-control" id="service_id" name="service_id" required>
                                <option value="">Choose a service</option>
                                <?php if(mysqli_num_rows($services_result) > 0): ?>
                                    <?php while($service = mysqli_fetch_assoc($services_result)): ?>
                                        <option value="<?php echo $service['service_id']; ?>" data-price="<?php echo $service['service_price']; ?>">
                                            <?php echo htmlspecialchars($service['service_name']); ?> - Ksh <?php echo number_format($service['service_price'], 2); ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        
                        <!-- Date and Time -->
                        <div class="form-group">
                            <label for="appointment_date"><i class="fas fa-calendar"></i> Preferred Date & Time</label>
                            <div class="datetime-group">
                                <input type="date" class="form-control" id="appointment_date" name="appointment_date" 
                                       min="<?php echo date('Y-m-d'); ?>" required>
                                <input type="time" class="form-control" id="appointment_time" name="appointment_time" required>
                            </div>
                        </div>
                        
                        <!-- Special Instructions -->
                        <div class="form-group">
                            <label for="special_instructions"><i class="fas fa-sticky-note"></i> Special Instructions (Optional)</label>
                            <textarea class="form-control" id="special_instructions" name="special_instructions" 
                                      placeholder="Any specific issues or instructions for the mechanic..."></textarea>
                        </div>
                        
                        <!-- Submit Button -->
                        <button type="submit" name="book_mechanic" class="btn btn-success btn-block">
                            <i class="fas fa-calendar-check"></i> Book Mechanic Service
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
                
                <!-- Available Services -->
                <div class="services-section">
                    <h2><i class="fas fa-concierge-bell"></i> Available Services</h2>
                    <p>We offer a wide range of automotive services</p>
                    
                    <div class="services-list">
                        <?php if(mysqli_num_rows($services_result) > 0): ?>
                            <?php 
                            mysqli_data_seek($services_result, 0);
                            while($service = mysqli_fetch_assoc($services_result)): 
                            ?>
                                <div class="service-card" data-service-id="<?php echo $service['service_id']; ?>">
                                    <div class="service-header">
                                        <div class="service-name"><?php echo htmlspecialchars($service['service_name']); ?></div>
                                        <div class="service-price">Ksh <?php echo number_format($service['service_price'], 2); ?></div>
                                    </div>
                                    <div class="service-description">
                                        <?php echo htmlspecialchars($service['service_description']); ?>
                                    </div>
                                    <div class="service-features">
                                        <span class="service-feature"><i class="fas fa-clock"></i> <?php echo $service['service_duration']; ?> mins</span>
                                        <span class="service-feature"><i class="fas fa-shield-alt"></i> Warranty Included</span>
                                        <span class="service-feature"><i class="fas fa-tools"></i> Professional Service</span>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="no-vehicles">
                                <i class="fas fa-concierge-bell"></i>
                                <h3>No Services Available</h3>
                                <p>Please check back later for available services.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const serviceCards = document.querySelectorAll('.service-card');
            const serviceSelect = document.getElementById('service_id');
            
            // Handle service selection from cards
            serviceCards.forEach(card => {
                card.addEventListener('click', function() {
                    // Remove selected class from all cards
                    serviceCards.forEach(c => c.classList.remove('selected'));
                    
                    // Add selected class to clicked card
                    this.classList.add('selected');
                    
                    // Set service ID in select
                    const serviceId = this.getAttribute('data-service-id');
                    serviceSelect.value = serviceId;
                });
            });
            
            // Handle service selection from dropdown
            serviceSelect.addEventListener('change', function() {
                const selectedId = this.value;
                
                // Remove selected class from all cards
                serviceCards.forEach(c => c.classList.remove('selected'));
                
                // Add selected class to corresponding card
                if (selectedId) {
                    const selectedCard = document.querySelector(`.service-card[data-service-id="${selectedId}"]`);
                    if (selectedCard) {
                        selectedCard.classList.add('selected');
                    }
                }
            });
            
            // Set minimum time to current time for today's date
            const dateInput = document.getElementById('appointment_date');
            const timeInput = document.getElementById('appointment_time');
            
            dateInput.addEventListener('change', function() {
                const today = new Date().toISOString().split('T')[0];
                const selectedDate = this.value;
                
                if (selectedDate === today) {
                    // If today is selected, set min time to current time + 1 hour
                    const now = new Date();
                    now.setHours(now.getHours() + 1);
                    const hours = now.getHours().toString().padStart(2, '0');
                    const minutes = now.getMinutes().toString().padStart(2, '0');
                    timeInput.min = `${hours}:${minutes}`;
                    
                    // If current time is beyond selected min time, set to min time
                    const currentTime = new Date().toTimeString().substring(0, 5);
                    if (currentTime > timeInput.min) {
                        timeInput.value = timeInput.min;
                    }
                } else {
                    // For future dates, allow any time
                    timeInput.removeAttribute('min');
                }
            });
            
            // Initialize time input for today if today is selected by default
            const today = new Date().toISOString().split('T')[0];
            if (dateInput.value === today) {
                const now = new Date();
                now.setHours(now.getHours() + 1);
                const hours = now.getHours().toString().padStart(2, '0');
                const minutes = now.getMinutes().toString().padStart(2, '0');
                timeInput.min = `${hours}:${minutes}`;
            }
            
            // Form validation
            const form = document.querySelector('form');
            form.addEventListener('submit', function(e) {
                const vehicleId = document.getElementById('vehicle_id').value;
                const serviceId = document.getElementById('service_id').value;
                const appointmentDate = document.getElementById('appointment_date').value;
                const appointmentTime = document.getElementById('appointment_time').value;
                
                if (!vehicleId || !serviceId || !appointmentDate || !appointmentTime) {
                    e.preventDefault();
                    alert('Please fill in all required fields.');
                    return false;
                }
                
                return true;
            });
        });
    </script>
</body>
</html>