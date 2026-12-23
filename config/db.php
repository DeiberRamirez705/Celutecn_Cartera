<?php
date_default_timezone_set('America/Bogota');
// Configuración de conexión a MySQL (valores por defecto de XAMPP)
$host = 'localhost';
$db   = 'celutecn_cartera';
$user = 'root';
$pass = ''; // En XAMPP por defecto viene vacío
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Lanza excepciones si hay error SQL
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Devuelve arreglos asociativos limpios
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Seguridad real contra inyección SQL
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => 'Error de conexión a la base de datos.'
    ]);
    exit;
}