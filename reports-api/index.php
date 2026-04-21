<?php
require_once __DIR__ . '/vendor/autoload.php';

use BionicPRO\ReportService;

// CORS заголовки
header('Access-Control-Allow-Origin: http://localhost:3000');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, Cookie');

// Обработка preflight OPTIONS запроса
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$reportService = new ReportService();
header('Content-Type: application/json');

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

if ($path === '/reports' && $method === 'GET') {
    $result = $reportService->getReport();
    echo json_encode($result);
    exit;
}

if ($path === '/health' && $method === 'GET') {
    echo json_encode(['status' => 'ok', 'service' => 'reports-api']);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'Not found']);