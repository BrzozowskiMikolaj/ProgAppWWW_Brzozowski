<?php
$authDbHost = '127.0.0.1';
$authDbPort = 3306;
$authDbName = 'moja_strona_lab8';
$authDbUser = 'jaki_uzytkownik';
$authDbPass = 'jakies_haslo';

$pdoAuth = new PDO(
    "mysql:host={$authDbHost};port={$authDbPort};dbname={$authDbName};charset=utf8mb4",
    $authDbUser,
    $authDbPass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]
);
