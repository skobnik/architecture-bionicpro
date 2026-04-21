<?php
namespace BionicPRO;

use Predis\ClientInterface as RedisClientInterface;
use GuzzleHttp\ClientInterface as HttpClientInterface;

class AuthService
{
    private array $config;
    private KeycloakClient $keycloak;
    private SessionManager $sessionManager;
    
    public function __construct(array $config, RedisClientInterface $redis, HttpClientInterface $httpClient)
    {
        $this->config = $config;
        $this->keycloak = new KeycloakClient($config['keycloak'], $httpClient);
        $this->sessionManager = new SessionManager($redis, $config['redis']['session_ttl']);
    }
    
    private function getCookieSessionId(): ?string
    {
        return $_COOKIE[$this->config['cookie']['name']] ?? null;
    }
    
    private function setSessionCookie(string $sessionId): void
    {
        setcookie(
            $this->config['cookie']['name'],
            $sessionId,
            [
                'expires' => time() + $this->config['cookie']['lifetime'],
                'path' => '/',
                'secure' => $this->config['cookie']['secure'],
                'httponly' => $this->config['cookie']['http_only'],
                'samesite' => 'Lax',
            ]
        );
    }
    
    private function deleteSessionCookie(): void
    {
        setcookie($this->config['cookie']['name'], '', ['expires' => time() - 3600, 'path' => '/']);
    }
    
    public function initiateLogin(): void
    {
        $codeVerifier = bin2hex(random_bytes(32));
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $state = bin2hex(random_bytes(16));
        
        $_SESSION['pkce_verifier'] = $codeVerifier;
        $_SESSION['oauth_state'] = $state;
        
        header('Location: ' . $this->keycloak->getAuthorizationUrl($codeChallenge, $state));
        exit;
    }
    
    public function handleCallback(array $params): void
    {
        if (!isset($params['state']) || $params['state'] !== ($_SESSION['oauth_state'] ?? null)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid state']);
            return;
        }
        
        $codeVerifier = $_SESSION['pkce_verifier'] ?? null;
        if (!$codeVerifier) {
            http_response_code(400);
            echo json_encode(['error' => 'No PKCE verifier']);
            return;
        }
        
        $tokens = $this->keycloak->exchangeCodeForTokens($params['code'], $codeVerifier);
        $tokenParts = explode('.', $tokens['access_token']);
        $userInfo = json_decode(base64_decode($tokenParts[1]), true);
        
        $sessionId = $this->sessionManager->createSession($userInfo['sub'], $tokens, $userInfo);
        $this->setSessionCookie($sessionId);
        
        unset($_SESSION['pkce_verifier'], $_SESSION['oauth_state']);
        
        header('Location: http://localhost:3000/dashboard');
        exit;
    }
    
    public function validateSession(): array
    {
        $sessionId = $this->getCookieSessionId();
        if (!$sessionId) {
            http_response_code(401);
            return ['authenticated' => false, 'error' => 'No session'];
        }
        
        $session = $this->sessionManager->getSession($sessionId);
        if (!$session) {
            http_response_code(401);
            return ['authenticated' => false, 'error' => 'Invalid session'];
        }
        
        if ($session['expires_at'] <= time()) {
            try {
                $newTokens = $this->keycloak->refreshTokens($session['refresh_token']);
                $this->sessionManager->updateTokens($sessionId, $newTokens);
                $session['access_token'] = $newTokens['access_token'];
                $session['expires_at'] = time() + ($newTokens['expires_in'] ?? 120);
            } catch (\Exception $e) {
                $this->sessionManager->deleteSession($sessionId);
                $this->deleteSessionCookie();
                http_response_code(401);
                return ['authenticated' => false, 'error' => 'Token refresh failed'];
            }
        }
        
        $rotationResult = $this->sessionManager->rotateSession($sessionId);
        if ($rotationResult) {
            $this->setSessionCookie($rotationResult['session_id']);
            $session = $rotationResult['session'];
        }
        
        return [
            'authenticated' => true,
            'user_id' => $session['user_id'],
            'user_info' => $session['user_info'],
        ];
    }
    
    public function logout(): array
    {
        $sessionId = $this->getCookieSessionId();
        if ($sessionId) {
            $session = $this->sessionManager->getSession($sessionId);
            if ($session) {
                try { 
                    $this->keycloak->logout($session['refresh_token']); 
                } catch (\Exception $e) {}
            }
            $this->sessionManager->deleteSession($sessionId);
        }
        $this->deleteSessionCookie();
        return ['success' => true];
    }
}