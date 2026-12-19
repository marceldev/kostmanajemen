<?php
/**
 * Konfigurasi koneksi database (PDO).
 * Sesuaikan DB_USER / DB_PASS jika MySQL XAMPP Anda memakai password.
 */
define('DB_HOST', 'localhost');
define('DB_NAME', 'kostify_db');
define('DB_USER', 'root');
define('DB_PASS', '');

date_default_timezone_set('Asia/Jakarta');

// BASE_URL terdeteksi otomatis (mis. /kostify). Ubah manual bila perlu.
$docRoot = rtrim(str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$appRoot = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
define('APP_ROOT', $appRoot);
define('BASE_URL', ($docRoot && strpos($appRoot, $docRoot) === 0) ? substr($appRoot, strlen($docRoot)) : '/kostify');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Koneksi database gagal. Pastikan MySQL aktif dan database kostify_db sudah diimpor (lihat README.md).');
}
