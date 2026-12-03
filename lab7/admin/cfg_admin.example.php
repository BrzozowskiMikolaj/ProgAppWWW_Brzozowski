<?php
$adminLogin = 'Login';
$adminPassHash= 'HashPassword';
$dbHost = 'localhost';
$dbPort = 3306;
$dbName = 'moja_strona';
$dbUser = 'Login';
$dbPass = 'Password';
$dsn = "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4";

$pdoAdmin = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false
]);