<?php
// service.php - Updated with Enhanced Services Interface
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

session_start();
include('connection.php');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['id'];
$username = $_SESSION['username'];
$message = '';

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

// Get available services
$services_query = "SELECT * FROM services WHERE service_active = 1 ORDER BY service_name";
$services_result = mysqli_query($conn, $services_query);

// Get user's vehicles for booking
$vehicles_query = "SELECT * FROM vehicles WHERE vehicle_user_id = ? ORDER BY vehicle_model";
$stmt = mysqli_prepare($conn, $vehicles_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$vehicles_result = mysqli_stmt_get_result($stmt);
$vehicles_count = mysqli_num_rows($vehicles_result);

// Book service
if (isset($_POST['book_service'])) {
    $service_id = intval($_POST['service_id']);
    $vehicle_id = intval($_POST['vehicle_id']);
    $appointment_date = mysqli_real_escape_string($conn, $_POST['appointment_date']);
    $appointment_notes = mysqli_real_escape_string($conn, $_POST['appointment_notes']);
    
    $appointment_timestamp = strtotime($appointment_date);
    if ($appointment_timestamp < time()) {
        $message = '<div class="alert alert-error">Appointment date must be in the future</div>';
    } else {
        $insert_appointment = "INSERT INTO appointments (appointment_user_id, appointment_vehicle_id, appointment_service_id, appointment_date, appointment_notes) VALUES (?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $insert_appointment);
        mysqli_stmt_bind_param($stmt, "iiiss", $user_id, $vehicle_id, $service_id, $appointment_date, $appointment_notes);
        
        if (mysqli_stmt_execute($stmt)) {
            $message = '<div class="alert alert-success">Service booked successfully! We will confirm your appointment soon.</div>';
        } else {
            $message = '<div class="alert alert-error">Error booking service: ' . mysqli_error($conn) . '</div>';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Services - AutoAssist</title>
    <link rel="stylesheet" href="driver.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
                <a href="nearby_garages.php" class="nav-link">
                    <i class="fas fa-map-marker-alt"></i> Nearby Garages
                </a>
                <a href="vehicles.php" class="nav-link">
                    <i class="fas fa-car"></i> My Vehicles
                </a>
                <a href="services.php" class="nav-link active">
                    <i class="fas fa-tools"></i> Services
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
            <!-- Header -->
            <div class="header">
                <h2>Our Services</h2>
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
            <?php echo $message; ?>

            <!-- Welcome Section -->
            <div class="welcome-section">
                <h1>Our Professional Services 🛠️</h1>
                <p>Choose from our comprehensive range of automotive services. Book online and get professional service at your convenience.</p>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo mysqli_num_rows($services_result); ?></div>
                        <div class="stat-label">Available Services</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">24/7</div>
                        <div class="stat-label">Support Available</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">✓</div>
                        <div class="stat-label">Quality Guaranteed</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">🏆</div>
                        <div class="stat-label">Expert Technicians</div>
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

            <!-- Services Section -->
            <div class="section">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-concierge-bell"></i> Available Services</h3>
                    <div class="service-filters">
                        <button class="btn btn-outline active" data-filter="all">All Services</button>
                        <button class="btn btn-outline" data-filter="maintenance">Maintenance</button>
                        <button class="btn btn-outline" data-filter="repair">Repairs</button>
                        <button class="btn btn-outline" data-filter="emergency">Emergency</button>
                    </div>
                </div>
                
                <div class="cards-grid services-grid">
                    <?php if(mysqli_num_rows($services_result) > 0): ?>
                        <?php mysqli_data_seek($services_result, 0); ?>
                        <?php while($service = mysqli_fetch_assoc($services_result)): 
                            // Determine service category for filtering
                            $service_name = strtolower($service['service_name']);
                            $category = 'maintenance';
                            if (strpos($service_name, 'repair') !== false || strpos($service_name, 'fix') !== false) {
                                $category = 'repair';
                            } elseif (strpos($service_name, 'emergency') !== false || strpos($service_name, 'breakdown') !== false) {
                                $category = 'emergency';
                            }
                        ?>
                            <div class="service-card" data-category="<?php echo $category; ?>">
                                <div class="service-header">
                                    <h4 class="service-name"><?php echo htmlspecialchars($service['service_name']); ?></h4>
                                    <div class="service-price">Ksh <?php echo number_format($service['service_price'], 2); ?></div>
                                </div>
                                <p class="service-description"><?php echo htmlspecialchars($service['service_description']); ?></p>
                                
                                <div class="service-outline">
                                    <strong>Service Details:</strong>
                                    <div>Duration: <?php echo $service['service_duration']; ?> minutes</div>
                                    <div>Price: Ksh <?php echo number_format($service['service_price'], 2); ?></div>
                                    <div>Category: <?php echo ucfirst($category); ?></div>
                                </div>
                                
                                <div class="service-features">
                                    <span class="service-feature"><i class="fas fa-clock"></i> <?php echo $service['service_duration']; ?> mins</span>
                                    <span class="service-feature"><i class="fas fa-shield-alt"></i> Warranty</span>
                                    <span class="service-feature"><i class="fas fa-star"></i> Professional</span>
                                </div>
                                
                                <button class="btn book-service" 
                                        data-service-id="<?php echo $service['service_id']; ?>" 
                                        data-service-name="<?php echo htmlspecialchars($service['service_name']); ?>"
                                        data-service-price="<?php echo $service['service_price']; ?>">
                                    <i class="fas fa-calendar-plus"></i> Book Now
                                </button>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="service-card">
                            <div class="service-header">
                                <h4 class="service-name">No Services Available</h4>
                            </div>
                            <p class="service-description">We're currently updating our service offerings. Please check back later or contact us directly for assistance.</p>
                            <div class="service-features">
                                <span class="service-feature"><i class="fas fa-phone"></i> Contact Support</span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Booking Assistance -->
            <div class="section">
                <div class="section-header">
                    <h3 class="section-title"><i class="fas fa-question-circle"></i> Need Help Choosing?</h3>
                </div>
                <div class="assistance-grid">
                    <div class="assistance-card">
                        <div class="assistance-icon">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <div class="assistance-content">
                            <h4>Call Our Experts</h4>
                            <p>Speak directly with our service advisors for personalized recommendations</p>
                            <a href="tel:+254700000000" class="btn btn-outline">
                                <i class="fas fa-phone"></i> Call Now
                            </a>
                        </div>
                    </div>
                    
                    <div class="assistance-card">
                        <div class="assistance-icon">
                            <i class="fas fa-comments"></i>
                        </div>
                        <div class="assistance-content">
                            <h4>Live Chat Support</h4>
                            <p>Get instant help from our support team via live chat</p>
                            <button class="btn btn-outline" onclick="alert('Live chat feature coming soon!')">
                                <i class="fas fa-comment"></i> Start Chat
                            </button>
                        </div>
                    </div>
                    
                    <div class="assistance-card">
                        <div class="assistance-icon">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div class="assistance-content">
                            <h4>Visit Our Garage</h4>
                            <p>Come to our physical location for a free consultation</p>
                            <a href="nearby_garages.php" class="btn btn-outline">
                                <i class="fas fa-directions"></i> Find Location
                            </a>
                        </div>
                    </div>
                </div>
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
                    <label for="vehicle_id">Select Vehicle *</label>
                    <select class="form-control" name="vehicle_id" id="vehicle_id" required>
                        <option value="">Choose a vehicle...</option>
                        <?php if($vehicles_count > 0): ?>
                            <?php mysqli_data_seek($vehicles_result, 0); ?>
                            <?php while($vehicle = mysqli_fetch_assoc($vehicles_result)): ?>
                                <option value="<?php echo $vehicle['vehicle_id']; ?>">
                                    <?php echo htmlspecialchars($vehicle['vehicle_model']); ?> (<?php echo htmlspecialchars($vehicle['vehicle_license_plate']); ?>)
                                </option>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <option value="" disabled>No vehicles available. Please add a vehicle first.</option>
                        <?php endif; ?>
                    </select>
                    <?php if($vehicles_count == 0): ?>
                        <div style="margin-top: 10px;">
                            <a href="vehicles.php" class="btn btn-sm btn-success">
                                <i class="fas fa-plus"></i> Add Vehicle First
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="appointment_date">Preferred Date *</label>
                        <input type="date" class="form-control" name="appointment_date" id="appointment_date" required>
                    </div>
                    <div class="form-group">
                        <label for="appointment_time">Preferred Time *</label>
                        <input type="time" class="form-control" name="appointment_time" id="appointment_time" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="appointment_notes">Additional Notes (Optional)</label>
                    <textarea class="form-control" name="appointment_notes" id="appointment_notes" rows="3" placeholder="Any specific requirements or issues..."></textarea>
                </div>
                
                <div class="booking-summary" id="bookingSummary">
                    <h4>Booking Summary</h4>
                    <div id="summaryDetails"></div>
                </div>
                
                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" name="book_service" class="btn btn-success" style="flex: 1;" <?php echo $vehicles_count == 0 ? 'disabled' : ''; ?>>
                        <i class="fas fa-check"></i> Confirm Booking
                    </button>
                    <button type="button" class="btn btn-outline close-modal" style="flex: 1;">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Service filtering functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Service filtering
            const filterButtons = document.querySelectorAll('.service-filters .btn');
            const serviceCards = document.querySelectorAll('.service-card');
            
            filterButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const filter = this.getAttribute('data-filter');
                    
                    // Update active button
                    filterButtons.forEach(btn => btn.classList.remove('active'));
                    this.classList.add('active');
                    
                    // Filter services
                    serviceCards.forEach(card => {
                        if (filter === 'all' || card.getAttribute('data-category') === filter) {
                            card.style.display = 'block';
                        } else {
                            card.style.display = 'none';
                        }
                    });
                });
            });
            
            // Booking modal functionality
            const bookingModal = document.getElementById('bookingModal');
            const closeModalButtons = document.querySelectorAll('.close-modal');
            const bookServiceButtons = document.querySelectorAll('.book-service');
            const bookingForm = document.getElementById('bookingForm');
            const summaryDetails = document.getElementById('summaryDetails');
            
            // Set minimum date to today
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('appointment_date').min = today;
            
            // Set default time to next hour
            const nextHour = new Date();
            nextHour.setHours(nextHour.getHours() + 1);
            nextHour.setMinutes(0);
            document.getElementById('appointment_time').value = nextHour.toTimeString().substring(0, 5);
            
            bookServiceButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const serviceId = this.getAttribute('data-service-id');
                    const serviceName = this.getAttribute('data-service-name');
                    const servicePrice = this.getAttribute('data-service-price');
                    
                    openBookingModal(serviceId, serviceName, servicePrice);
                });
            });
            
            closeModalButtons.forEach(button => {
                button.addEventListener('click', closeBookingModal);
            });
            
            bookingModal.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeBookingModal();
                }
            });
            
            // Update booking summary when form changes
            document.getElementById('vehicle_id').addEventListener('change', updateBookingSummary);
            document.getElementById('appointment_date').addEventListener('change', updateBookingSummary);
            document.getElementById('appointment_time').addEventListener('change', updateBookingSummary);
            
            function openBookingModal(serviceId, serviceName, servicePrice) {
                document.getElementById('modal_service_id').value = serviceId;
                document.querySelector('.modal-title').textContent = `Book ${serviceName}`;
                bookingModal.classList.add('active');
                
                updateBookingSummary(serviceName, servicePrice);
            }
            
            function closeBookingModal() {
                bookingModal.classList.remove('active');
            }
            
            function updateBookingSummary(serviceName, servicePrice) {
                const vehicleSelect = document.getElementById('vehicle_id');
                const selectedVehicle = vehicleSelect.options[vehicleSelect.selectedIndex];
                const appointmentDate = document.getElementById('appointment_date').value;
                const appointmentTime = document.getElementById('appointment_time').value;
                
                if (serviceName && servicePrice) {
                    let summaryHTML = `
                        <div class="summary-item">
                            <strong>Service:</strong> ${serviceName}
                        </div>
                        <div class="summary-item">
                            <strong>Price:</strong> Ksh ${parseFloat(servicePrice).toLocaleString('en-KE', {minimumFractionDigits: 2})}
                        </div>
                    `;
                    
                    if (selectedVehicle && selectedVehicle.value) {
                        summaryHTML += `
                            <div class="summary-item">
                                <strong>Vehicle:</strong> ${selectedVehicle.text}
                            </div>
                        `;
                    }
                    
                    if (appointmentDate && appointmentTime) {
                        const formattedDate = new Date(appointmentDate + 'T' + appointmentTime).toLocaleString('en-KE', {
                            weekday: 'long',
                            year: 'numeric',
                            month: 'long',
                            day: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit'
                        });
                        summaryHTML += `
                            <div class="summary-item">
                                <strong>Appointment:</strong> ${formattedDate}
                            </div>
                        `;
                    }
                    
                    summaryDetails.innerHTML = summaryHTML;
                }
            }
            
            // Initialize summary with first service data if available
            const firstServiceButton = document.querySelector('.book-service');
            if (firstServiceButton) {
                const serviceName = firstServiceButton.getAttribute('data-service-name');
                const servicePrice = firstServiceButton.getAttribute('data-service-price');
                updateBookingSummary(serviceName, servicePrice);
            }
            
            // Form submission handler
            bookingForm.addEventListener('submit', function(e) {
                const appointmentDate = document.getElementById('appointment_date').value;
                const appointmentTime = document.getElementById('appointment_time').value;
                const dateTime = `${appointmentDate} ${appointmentTime}:00`;
                
                const dateTimeInput = document.createElement('input');
                dateTimeInput.type = 'hidden';
                dateTimeInput.name = 'appointment_date';
                dateTimeInput.value = dateTime;
                
                this.appendChild(dateTimeInput);
            });
        });
    </script>
</body>
</html>

<?php
mysqli_close($conn);
?>