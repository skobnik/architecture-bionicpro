<?php
namespace BionicPRO;

use Predis\ClientInterface as RedisClientInterface;

class SessionManager
{
    private RedisClientInterface $redis;
    private int $ttl;
    
    public function __construct(RedisClientInterface $redis, int $ttl)
    {
        $this->redis = $redis;
        $this->ttl = $ttl;
    }
    
    public function createSession(string $userId, array $tokens, array $userInfo): string
    {
        $sessionId = bin2hex(random_bytes(32));
        $this->redis->setex("session:$sessionId", $this->ttl, json_encode([
            'user_id' => $userId,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_at' => time() + ($tokens['expires_in'] ?? 120),
            'user_info' => $userInfo,
        ]));
        return $sessionId;
    }
    
    public function getSession(string $sessionId): ?array
    {
        $data = $this->redis->get("session:$sessionId");
        return $data ? json_decode($data, true) : null;
    }
    
    public function updateTokens(string $sessionId, array $tokens): void
    {
        $session = $this->getSession($sessionId);
        if ($session) {
            $session['access_token'] = $tokens['access_token'];
            $session['refresh_token'] = $tokens['refresh_token'];
            $session['expires_at'] = time() + ($tokens['expires_in'] ?? 120);
            $this->redis->setex("session:$sessionId", $this->ttl, json_encode($session));
        }
    }
    
    public function rotateSession(string $oldSessionId): ?array
    {
        $session = $this->getSession($oldSessionId);
        if (!$session) return null;
        
        $newSessionId = bin2hex(random_bytes(32));
        $this->redis->setex("session:$newSessionId", $this->ttl, json_encode($session));
        $this->redis->del("session:$oldSessionId");
        
        return ['session_id' => $newSessionId, 'session' => $session];
    }
    
    public function deleteSession(string $sessionId): void
    {
        $this->redis->del("session:$sessionId");
    }
}