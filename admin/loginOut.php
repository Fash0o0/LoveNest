<?php
session_start();
unset($_SESSION['loginadmin']);
session_regenerate_id(true);
header("Location:login.php");
