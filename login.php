<?php
include('connection.php');
session_start();

if(isset($_POST['submit-form'])){
    $email = $_POST['email'];
    $password = $_POST['password'];

    $email = mysqli_real_escape_string($conn, $email);
    $password = mysqli_real_escape_string($conn, $password);

    $checkuser = "SELECT * FROM users WHERE user_email= '$email'";
    $entry = mysqli_query($conn, $checkuser);

    if(mysqli_num_rows($entry) > 0){
        $user = mysqli_fetch_assoc($entry);

        if(password_verify($password, $user['user_password'])){
            $_SESSION['username'] = $user['user_name']; // Fixed: was $users
            $_SESSION['email'] = $user['user_email'];   // Fixed: was $users
            $_SESSION['id'] = $user['user_id'];         // Fixed: was $users
            $_SESSION['loggedin'] = true;
            
            header("Location: dashboard.php");
            exit();
        }
        else{
            $error = "Incorrect password or username";
        }
    }
    else{
        $error = "User not found";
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
    <title>Login - AutoAssist</title>
</head>
<body>
    <div class="headerlogo">
        <img src="images/logo.png"><h1>Auto<span>Assist</span></h1>
    </div>
    
    <?php if(isset($error)): ?>
        <div class="error-message">
            <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <form action="login.php" method="post">
        <div class="login-head">Log In</div>
        <div class="input-form">
            <input type="email" name="email" id="user-email" placeholder="Enter Your Email" required><br>
            <input type="password" name="password" id="password" placeholder="Enter Your Password" required><br>
        </div>
        <div class="submit-form">
            <input type="submit" value="Log In" name="submit-form"> <!-- Changed from Sign Up to Log In -->
        </div>
        <p>Don't have an account? <a href="signup.php">Click here</a></p>
    </form>
</body>
</html>