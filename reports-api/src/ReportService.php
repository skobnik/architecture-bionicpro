<?php

namespace BionicPRO;

use GuzzleHttp\Client;
use Aws\S3\S3Client;

class ReportService
{
    private Client $authClient;
    private string $clickhouseHost;
    private S3Client $s3;
    private string $cdnUrl;

    public function __construct()
    {
        $this->authClient = new Client([
            'base_uri' => getenv('AUTH_SERVICE_URL') ?: 'http://bionicpro-auth:80/',
            'timeout' => 10.0
        ]);

        $this->clickhouseHost = getenv('CLICKHOUSE_HOST') ?: 'clickhouse';

        $this->s3 = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'endpoint' => 'http://' . (getenv('MINIO_ENDPOINT') ?: 'minio:9000'),
            'use_path_style_endpoint' => true,
            'credentials' => [
                'key' => getenv('MINIO_ACCESS_KEY') ?: 'minioadmin',
                'secret' => getenv('MINIO_SECRET_KEY') ?: 'minioadmin',
            ],
        ]);

        $this->cdnUrl = 'http://localhost:8083';
    }

    private function validateSession(): array
    {
        $headers = function_exists('apache_request_headers') ? apache_request_headers() : $_SERVER;
        $authHeader = $headers['Authorization'] ?? $headers['HTTP_AUTHORIZATION'] ?? '';

        if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            $token = $matches[1];

            try {
                $response = $this->authClient->post('http://keycloak:8080/realms/reports-realm/protocol/openid-connect/token/introspect', [
                    'form_params' => [
                        'client_id' => 'reports-api',
                        'client_secret' => 'oNwoLQdvJAvRcL89SydqCWCe5ry1jMgq',
                        'token' => $token,
                    ]
                ]);
                $result = json_decode($response->getBody(), true);

                if ($result['active'] === true) {
                    return [
                        'authenticated' => true,
                        'user_id' => $result['sub'],
                        'user_info' => [
                            'sub' => $result['sub'],
                            'preferred_username' => $result['preferred_username'] ?? null,
                            'email' => $result['email'] ?? null,
                        ]
                    ];
                }
            } catch (\Exception $e) {
                error_log("Token introspection failed: " . $e->getMessage());
            }
        }

        $sessionCookie = $_COOKIE['bionicpro_session'] ?? null;
        if (!$sessionCookie) {
            return ['authenticated' => false, 'error' => 'No session cookie or token'];
        }

        try {
            $response = $this->authClient->get('/session/validate', [
                'headers' => ['Cookie' => "bionicpro_session=$sessionCookie"]
            ]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            return ['authenticated' => false, 'error' => $e->getMessage()];
        }
    }

    private function queryClickHouse(string $sql): array
    {
        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, "http://{$this->clickhouseHost}:8123/");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $sql);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: text/plain; charset=utf-8']);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error || $httpCode !== 200) {
                error_log("ClickHouse error: $error (HTTP $httpCode)");
                return [];
            }

            $lines = explode("\n", trim($response));
            $result = [];

            foreach ($lines as $line) {
                if (empty(trim($line))) continue;
                $parts = explode("\t", $line);
                if (count($parts) >= 5) {
                    $result[] = [
                        'user_id' => $parts[0],
                        'date' => $parts[1],
                        'movements_count' => (int)$parts[2],
                        'avg_response_time' => (float)$parts[3],
                        'battery_drain' => (float)$parts[4]
                    ];
                }
            }

            return $result;
        } catch (\Exception $e) {
            error_log("ClickHouse exception: " . $e->getMessage());
            return [];
        }
    }

    private function getReportFromClickHouse(string $userId): array
    {
        $sql = "SELECT 
                    user_id, 
                    toString(date) as date,
                    movements_count, 
                    avg_response_time, 
                    battery_drain 
                FROM reports_mart 
                WHERE user_id = '{$userId}'
                ORDER BY date DESC
                FORMAT TabSeparated";

        return $this->queryClickHouse($sql);
    }

    private function getReportFromS3(string $userId): ?string
    {
        try {
            // Используем .json файл, а не директорию
            $result = $this->s3->getObject([
                'Bucket' => 'reports',
                'Key' => "{$userId}.json"  // 
            ]);
            return $result['Body']->getContents();
        } catch (\Exception $e) {
            return null;
        }
    }

    private function saveReportToS3(string $userId, array $data): void
    {
        try {
            $this->s3->putObject([
                'Bucket' => 'reports',
                'Key' => "{$userId}.json",  
                'Body' => json_encode($data),
                'ContentType' => 'application/json'
            ]);
            error_log("Saved to S3: reports/{$userId}.json");
        } catch (\Exception $e) {
            error_log("S3 save error: " . $e->getMessage());
        }
    }

    public function getReport(): array
    {
        $session = $this->validateSession();
        if (!$session['authenticated']) {
            http_response_code(401);
            return ['error' => 'Unauthorized', 'authenticated' => false];
        }

        $userId = $session['user_id'];
        error_log("Getting report for user: " . $userId);

        $cachedReport = $this->getReportFromS3($userId);
        error_log("Cache check result: " . ($cachedReport ? "HIT" : "MISS"));

        if ($cachedReport) {
            return [
                'source' => 'cache',
                'report' => json_decode($cachedReport, true),
                'cdn_url' => "{$this->cdnUrl}/reports/{$userId}.json"  // ← ИСПРАВЛЕНО
            ];
        }

        error_log("Querying ClickHouse for user: " . $userId);
        $reportData = $this->getReportFromClickHouse($userId);
        error_log("ClickHouse returned " . count($reportData) . " rows");

        $this->saveReportToS3($userId, $reportData);

        return [
            'source' => 'database',
            'report' => $reportData,
            'cdn_url' => "{$this->cdnUrl}/reports/{$userId}.json"  // ← ИСПРАВЛЕНО
        ];
    }
}
