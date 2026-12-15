<?php

namespace WebApp\Api;

use WebApp\Auth\TokenStore;

/**
 * Canal HTTP compartido hacia la API (cURL).
 *
 * Para las peticiones autenticadas implementa el flujo
 * 401 -> refresh -> reintento: si el access token expiró, intenta
 * renovarlo una sola vez con el refresh token y repite la petición.
 *
 * Solo un 400 o un 401 del refresh significan que la sesión murió (el
 * refresh token es inválido, expiró o fue revocado). Si la API no responde,
 * limita los intentos (429) o falla (5xx), la sesión se conserva para
 * reintentar más tarde.
 */
final class ApiHttpClient
{
    private readonly HttpTransport $transport;

    public function __construct(
        private readonly string $baseUrl,
        private readonly TokenStore $tokens,
        ?HttpTransport $transport = null,
    ) {
        $this->transport = $transport ?? new CurlTransport();
    }

    /**
     * Petición pública (sin token).
     *
     * @param array<string, mixed>|null $body
     */
    public function request(string $method, string $path, ?array $body = null): ApiResponse
    {
        return $this->send($method, $path, $body, null);
    }

    /**
     * Petición autenticada con manejo automático de expiración.
     *
     * @param array<string, mixed>|null $body
     */
    public function authenticatedRequest(string $method, string $path, ?array $body = null): ApiResponse
    {
        $response = $this->send($method, $path, $body, $this->tokens->accessToken());
        if ($response->status !== 401) {
            return $response;
        }

        $refresh = $this->refresh();
        if ($refresh === null) {
            // El access token expiró pero se pudo renovar: reintentar una vez.
            return $this->send($method, $path, $body, $this->tokens->accessToken());
        }
        // Sesión muerta: se devuelve el 401 original (la página lleva al
        // login). Fallo pasajero: se devuelve el error del refresh y la
        // sesión sigue intacta.
        return $refresh->status === 401 ? $response : $refresh;
    }

    /**
     * Renueva el par de tokens. Devuelve null si lo logró, o la respuesta que
     * explica por qué no: un 401 si la sesión murió (y ya se borró), u otro
     * error pasajero que no toca la sesión.
     */
    private function refresh(): ?ApiResponse
    {
        $refreshToken = $this->tokens->refreshToken();
        if ($refreshToken === null) {
            return new ApiResponse(401, ['error' => 'No hay sesión']);
        }

        $response = $this->send('POST', '/api/auth/refresh', [
            'refresh_token' => $refreshToken,
        ], null);

        if ($response->ok()) {
            $this->tokens->save($response->data);
            return null;
        }
        if ($response->status === 400 || $response->status === 401) {
            // Refresh inválido, expirado o revocado: la sesión ya no sirve.
            $this->tokens->clear();
            return new ApiResponse(401, $response->data);
        }
        if ($response->status === 0) {
            return new ApiResponse(503, ['error' => 'No se pudo renovar la sesión: ' . $response->error()]);
        }
        return $response;
    }

    /** @param array<string, mixed>|null $body */
    private function send(string $method, string $path, ?array $body, ?string $bearerToken): ApiResponse
    {
        $headers = ['Accept: application/json'];
        if ($bearerToken !== null) {
            $headers[] = 'Authorization: Bearer ' . $bearerToken;
        }

        $json = null;
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $json = json_encode($body, JSON_THROW_ON_ERROR);
        }

        return $this->transport->send($method, rtrim($this->baseUrl, '/') . $path, $headers, $json);
    }
}
