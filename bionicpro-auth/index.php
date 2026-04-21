<?php
require_once __DIR__ . '/vendor/autoload.php';

use BionicPRO\AuthService;
use Predis\Client as RedisClient;
use GuzzleHttp\Client as GuzzleClient;

session_start();

$config = [
    'keycloak' => [
        'url' => getenv('KEYCLOAK_URL') ?: 'http://keycloak:8080',
        'realm' => getenv('KEYCLOAK_REALM') ?: 'bionicpro',
        'client_id' => getenv('KEYCLOAK_CLIENT_ID') ?: 'bionicpro-auth',
        'client_secret' => getenv('KEYCLOAK_CLIENT_SECRET') ?: '',
    ],
    'redis' => [
        'host' => getenv('REDIS_HOST') ?: 'redis',
        'password' => getenv('REDIS_PASSWORD') ?: '',
        'session_ttl' => 3600,
    ],
    'cookie' => [
        'name' => 'bionicpro_session',
        'secure' => false,
        'http_only' => true,
        'lifetime' => 3600,
    ],
];

$redis = new RedisClient(['host' => $config['redis']['host'], 'password' => $config['redis']['password']]);
$httpClient = new GuzzleClient(['verify' => false]);
$authService = new AuthService($config, $redis, $httpClient);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

switch ($path) {
    case '/health':
        echo json_encode(['status' => 'ok', 'service' => 'bionicpro-auth']);
        break;
    case '/auth/login':
        $authService->initiateLogin();
        break;
    case '/auth/callback':
        $authService->handleCallback($_GET);
        break;
    case '/auth/logout':
        echo json_encode($authService->logout());
        break;
    case '/session/validate':
        echo json_encode($authService->validateSession());
        break;
    case '/health':
        echo json_encode(['status' => 'ok']);
        break;
    default:
        http_response_code(404);
        echo json_encode(['error' => 'Not found']);
}
