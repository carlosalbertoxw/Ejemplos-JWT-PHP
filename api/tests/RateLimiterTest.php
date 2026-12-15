<?php

declare(strict_types=1);

use Api\Core\RateLimiter;
use Api\Data\Database;
use Api\Data\RateLimitRepository;

/**
 * Pruebas del límite de intentos con ventana deslizante.
 */
final class RateLimiterTest extends TestCase
{
    private const MAX_ATTEMPTS = 3;
    private const WINDOW = 60;
    private const KEY = 'login:user:admin';

    private RateLimiter $limiter;
    private RateLimitRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new RateLimitRepository((new Database(':memory:'))->pdo());
        $this->limiter = new RateLimiter($this->repository, self::MAX_ATTEMPTS, self::WINDOW);
    }

    public function testReservaIntentosHastaElLimiteYLuegoBloquea(): void
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $this->assertNotNull($this->limiter->tryAcquire(self::KEY), "El intento $i debe reservarse");
        }

        $this->assertNull($this->limiter->tryAcquire(self::KEY), 'Con el límite agotado no se reserva');

        $retryAfter = $this->limiter->retryAfter(self::KEY);
        $this->assertTrue(
            $retryAfter > 0 && $retryAfter <= self::WINDOW,
            "Retry-After debe estar entre 1 y la ventana; fue $retryAfter",
        );
    }

    public function testUnIntentoDevueltoNoCuentaComoFallo(): void
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $attempt = $this->limiter->tryAcquire(self::KEY);
            $this->assertNotNull($attempt);
            $this->limiter->release((int) $attempt);
        }

        $this->assertNotNull($this->limiter->tryAcquire(self::KEY));
    }

    public function testCadaClaveSeLimitaPorSeparado(): void
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $this->limiter->tryAcquire(self::KEY);
        }

        // Otro usuario (u otra IP) no queda bloqueado por los fallos ajenos.
        $this->assertNotNull($this->limiter->tryAcquire('login:user:user'));
        $this->assertNotNull($this->limiter->tryAcquire('login:ip:5.6.7.8'));
    }

    public function testClearReiniciaElContador(): void
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $this->limiter->tryAcquire(self::KEY);
        }

        $this->limiter->clear(self::KEY);

        $this->assertNotNull($this->limiter->tryAcquire(self::KEY));
    }

    public function testLosIntentosFueraDeLaVentanaNoCuentan(): void
    {
        // Intentos "viejos", insertados directamente fuera de la ventana.
        $old = time() - self::WINDOW - 10;
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $this->repository->add(self::KEY, $old);
        }

        $this->assertNotNull($this->limiter->tryAcquire(self::KEY));
    }
}
