<?php

declare(strict_types=1);

use Api\Http\Response;

/**
 * Pruebas de la serialización de las respuestas.
 */
final class ResponseTest extends TestCase
{
    public function testSerializaSinEscaparUnicodeNiBarras(): void
    {
        $this->assertSame('{"m":"Sesión /ok"}', Response::json(['m' => 'Sesión /ok'])->body());
    }

    public function testNingunaRespuestaSeGuardaEnCache(): void
    {
        // Las respuestas de login y refresh llevan tokens (RFC 6749, 5.1).
        $headers = Response::json(['access_token' => 'x'])->headers();

        $this->assertSame('no-store', $headers['Cache-Control']);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
    }

    public function testLosEncabezadosPropiosSeSumanALosDeSeguridad(): void
    {
        $headers = Response::error('Demasiados intentos', 429)->withHeader('Retry-After', '30')->headers();

        $this->assertSame('30', $headers['Retry-After']);
        $this->assertSame('no-store', $headers['Cache-Control']);
    }

    public function testUnValorNoSerializableLanzaEnVezDeResponderVacio(): void
    {
        // Sin JSON_THROW_ON_ERROR, json_encode devolvería false y el cliente
        // recibiría un cuerpo vacío con código 200.
        $this->expectException(\JsonException::class, fn() => Response::json(['price' => INF])->body());
    }
}
