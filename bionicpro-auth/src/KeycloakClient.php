<?php

namespace BionicPRO;

use GuzzleHttp\ClientInterface;

class KeycloakClient
{
    private array $config;
    private ClientInterface $httpClient;

    public function __construct(array $config, ClientInterface $httpClient)
    {
        $this->config = $config;
        $this->httpClient = $httpClient;
    }

    // URL для внутренних запросов (из Docker)
    private function getInternalOpenIdUrl(string $path): string
    {
        return $this->config['url'] . '/realms/' . $this->config['realm'] . '/protocol/openid-connect/' . $path;
    }

    // URL для редиректов (из браузера)
    private function getPublicOpenIdUrl(string $path): string
    {
        $publicUrl = getenv('KEYCLOAK_PUBLIC_URL') ?: 'http://localhost:8080';
        return $publicUrl . '/realms/' . $this->config['realm'] . '/protocol/openid-connect/' . $path;
    }

    public function getAuthorizationUrl(string $codeChallenge, string $state): string
    {
        $params = http_build_query([
            'client_id' => $this->config['client_id'],
            'response_type' => 'code',
            'scope' => 'openid profile email offline_access',
            'redirect_uri' => 'http://localhost:8000/auth/callback',
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'state' => $state,
        ]);
        return $this->getPublicOpenIdUrl('auth') . '?' . $params;  // ← для браузера
    }

    public function exchangeCodeForTokens(string $code, string $codeVerifier): array
    {
        $response = $this->httpClient->post($this->getInternalOpenIdUrl('token'), [  // ← для сервера
            'form_params' => [
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
                'grant_type' => 'authorization_code',
                'code' => $code,
                'code_verifier' => $codeVerifier,
                'redirect_uri' => 'http://localhost:8000/auth/callback',
            ],
        ]);
        return json_decode($response->getBody(), true);
    }

    public function refreshTokens(string $refreshToken): array
    {
        $response = $this->httpClient->post($this->getInternalOpenIdUrl('token'), [
            'form_params' => [
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ],
        ]);
        return json_decode($response->getBody(), true);
    }

    public function logout(string $refreshToken): void
    {
        $this->httpClient->post($this->getInternalOpenIdUrl('logout'), [
            'form_params' => [
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
                'refresh_token' => $refreshToken,
            ],
        ]);
    }
}
