<?php

namespace Api\Http;

/**
 * Respuesta JSON de la API.
 *
 * Los controladores construyen y DEVUELVEN la respuesta; solo el front
 * controller la emite con send(). Así los controladores y el router se
 * pueden probar con tests unitarios sin que el proceso termine.
 */
final class Response
{
    /** @var array<string, string> Encabezados adicionales (p. ej. Retry-After). */
    private array $headers = [];

    private function __construct(
        private readonly int $status,
        private readonly mixed $data,
    ) {}

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, $data);
    }

    public static function error(string $message, int $status): self
    {
        return self::json(['error' => $message], $status);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function data(): mixed
    {
        return $this->data;
    }

    /**
     * Cuerpo JSON de la respuesta. Lanza \JsonException si los datos no se
     * pueden serializar (p. ej. INF o NaN): sin JSON_THROW_ON_ERROR,
     * json_encode devolvería false y el cliente recibiría un cuerpo vacío
     * con un código de éxito.
     */
    public function body(): string
    {
        return json_encode(
            $this->data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Encabezados que se envían con la respuesta: los de seguridad, comunes
     * a toda la API, más los propios de esta respuesta (p. ej. Retry-After).
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [
            'Content-Type' => 'application/json; charset=utf-8',
            // Las respuestas de login y refresh llevan tokens: ni el navegador
            // ni un proxy deben guardarlas (RFC 6749, sección 5.1). Como toda
            // la API es dinámica, se aplica a todas las respuestas.
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
        ] + $this->headers;
    }

    /**
     * Emite la respuesta al cliente y termina el proceso. El cuerpo se
     * serializa ANTES de enviar encabezados: si falla, el front controller
     * todavía puede responder un 500.
     */
    public function send(): never
    {
        $body = $this->body();

        http_response_code($this->status);
        foreach ($this->headers() as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $body;
        exit;
    }
}
