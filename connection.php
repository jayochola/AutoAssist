<?php
    $db_server="localhost";
    $db_user="root";
    $db_pass="";
    $db_name="auto_assist";
    $conn =mysqli_connect( $db_server, $db_user, $db_pass, $db_name);

    if(!$conn){
        echo"You have to try again, huh!";
    }
    

?>