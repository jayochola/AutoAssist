<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

include('connection.php');

$error = ""; // Initialize error variable

if (isset($_POST["submit-form"])) {
    $name = trim(mysqli_real_escape_string($conn, $_POST["username"]));
    $email = trim(mysqli_real_escape_string($conn, $_POST["user_email"]));
    $password = $_POST["password"];
    $confirm_pass = $_POST["confirm_pass"];
    
    if (empty($name) || empty($email) || empty($password) || empty($confirm_pass)) {
        $error = "All fields are required!";
    } else if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format!";
    } else if (strlen($name) < 2 || strlen($name) > 50) {
        $error = "Username must be between 2 and 50 characters!";
    } else if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
        $error = "Username can only contain letters, numbers, and underscores!";
    } else if ($password !== $confirm_pass) {
        $error = "Passwords do not match!";
    } else if (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long!";
    } else {
        // Check if email already exists
        $checkentry = "SELECT user_id FROM users WHERE user_email = ?";
        $stmt = mysqli_prepare($conn, $checkentry);
        
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            
            if (mysqli_stmt_num_rows($stmt) > 0) {
                $error = "User with this email already exists!";
                mysqli_stmt_close($stmt);
            } else {
                mysqli_stmt_close($stmt);
                
                mysqli_begin_transaction($conn);
                
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    
                    $sql = "INSERT INTO users (user_name, user_email, user_password) VALUES (?, ?, ?)";
                    $stmt = mysqli_prepare($conn, $sql);
                    
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, "sss", $name, $email, $hash);
                        $entry = mysqli_stmt_execute($stmt);
                        
                        if ($entry) {
                            $last_entry = mysqli_insert_id($conn);
                            mysqli_stmt_close($stmt);
                            
                            // Assign default role (1 = Rider)
                            $role = "INSERT INTO role_assignment (role_assignment_user_id, role_assignment_role_id) VALUES (?, 1)";
                            $stmt = mysqli_prepare($conn, $role);
                            
                            if ($stmt) {
                                mysqli_stmt_bind_param($stmt, "i", $last_entry);
                                $role_result = mysqli_stmt_execute($stmt);
                                mysqli_stmt_close($stmt);
                                
                                if ($role_result) {
                                    // Retrieve user info with role
                                    $getuser = "SELECT u.*, r.role_name 
                                               FROM users u 
                                               JOIN role_assignment ra ON u.user_id = ra.role_assignment_user_id 
                                               JOIN role r ON ra.role_assignment_role_id = r.role_id 
                                               WHERE u.user_id = ? LIMIT 1";
                                    $stmt = mysqli_prepare($conn, $getuser);
                                    
                                    if ($stmt) {
                                        mysqli_stmt_bind_param($stmt, "i", $last_entry);
                                        mysqli_stmt_execute($stmt);
                                        $result = mysqli_stmt_get_result($stmt);
                                        
                                        if ($result && mysqli_num_rows($result) > 0) {
                                            $user = mysqli_fetch_assoc($result);
                                            
                                            // Set session variables
                                            $_SESSION['username'] = $user['user_name'];
                                            $_SESSION['email'] = $user['user_email'];
                                            $_SESSION['id'] = $user['user_id'];
                                            $_SESSION['role'] = $user['role_name'];
                                            $_SESSION['loggedin'] = true;
                                            
                                            // Commit transaction
                                            mysqli_commit($conn);
                                            
                                            header("Location: driver.php");
                                            exit();
                                        } else {
                                            throw new Exception("Error retrieving user data after signup");
                                        }
                                        mysqli_stmt_close($stmt);
                                    } else {
                                        throw new Exception("Error preparing user retrieval statement");
                                    }
                                } else {
                                    throw new Exception("Error assigning role: " . mysqli_error($conn));
                                }
                            } else {
                                throw new Exception("Error preparing role assignment statement: " . mysqli_error($conn));
                            }
                        } else {
                            throw new Exception("Error during user insertion: " . mysqli_error($conn));
                        }
                    } else {
                        throw new Exception("Error preparing user insertion statement: " . mysqli_error($conn));
                    }
                } catch (Exception $e) {
                    // Rollback transaction on error
                    mysqli_rollback($conn);
                    $error = "Signup failed: " . $e->getMessage();
                    
                    // Log error
                    error_log("Signup error: " . $e->getMessage());
                    
                    // Debug output
                    echo "<script>console.error('Signup Error: " . addslashes($e->getMessage()) . "');</script>";
                }
            }
        } else {
            $error = "Database error: " . mysqli_error($conn);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <link rel="shortcut icon" href="images/logo.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <title>Sign up</title>
    <style>
        .debug-info {
            background-color: #f0f0f0;
            padding: 10px;
            margin: 10px 0;
            border-radius: 5px;
            font-family: monospace;
            font-size: 12px;
        }
        .error-message {
            color: red;
            padding: 10px;
            text-align: center;
            background-color: #ffe6e6;
            border: 1px solid red;
            border-radius: 5px;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <div class="headerlogo">
        <img src="images/logo.png"><h1>Auto<span>Assist</span></h1>
    </div>
    
    <!-- Debug Info -->
    <?php if(isset($_POST["submit-form"])): ?>
    <div class="debug-info">
        <strong>Debug Info:</strong><br>
        Username: <?php echo htmlspecialchars($_POST["username"] ?? ''); ?><br>
        Email: <?php echo htmlspecialchars($_POST["user_email"] ?? ''); ?><br>
        DB Connected: <?php echo $conn ? 'Yes' : 'No'; ?><br>
        <?php if($error): ?>
        Error: <?php echo htmlspecialchars($error); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    <form action="signup.php" method="post">
        <div class="login-head">Sign Up</div>
        
        <?php if(!empty($error)): ?>
            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <div class="input-form">
            <input type="text" name="username" id="username" placeholder="Enter Your username" 
                   value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" 
                   required><br>
            <input type="email" name="user_email" id="user-email" placeholder="Enter Your Email" 
                   value="<?php echo isset($_POST['user_email']) ? htmlspecialchars($_POST['user_email']) : ''; ?>" 
                   required><br>
            <input type="password" name="password" id="password" placeholder="Enter Your Password" required><br>
            <input type="password" name="confirm_pass" id="confirm_pass" placeholder="Confirm Your password" required><br>
        </div>
        <div class="submit-form">
            <input type="submit" value="Sign Up" name="submit-form">
        </div>
        <p>Already have an account?<a href="login.php">Click here</a></p>
    </form>
    
    <script>
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPass = document.getElementById('confirm_pass').value;
            const email = document.getElementById('user-email').value;
            const username = document.getElementById('username').value;
            
            // Reset previous errors
            document.querySelectorAll('.field-error').forEach(el => el.remove());
            
            let hasError = false;
            
            // Validate username
            if (username.length < 2 || username.length > 50) {
                showError('username', 'Username must be between 2 and 50 characters');
                hasError = true;
            }
            
            // Validate email
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                showError('user-email', 'Please enter a valid email address');
                hasError = true;
            }
            
            // Validate password
            if (password.length < 6) {
                showError('password', 'Password must be at least 6 characters');
                hasError = true;
            }
            
            // Validate password match
            if (password !== confirmPass) {
                showError('confirm_pass', 'Passwords do not match');
                hasError = true;
            }
            
            if (hasError) {
                e.preventDefault();
            }
        });
        
        function showError(fieldId, message) {
            const field = document.getElementById(fieldId);
            const errorDiv = document.createElement('div');
            errorDiv.className = 'field-error';
            errorDiv.style.color = 'red';
            errorDiv.style.fontSize = '12px';
            errorDiv.style.marginTop = '5px';
            errorDiv.textContent = message;
            field.parentNode.insertBefore(errorDiv, field.nextSibling);
        }
    </script>
</body>
</html>