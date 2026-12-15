<?php

namespace Api\Core;

use Api\Data\RateLimitRepository;

/**
 * Límite de intentos con ventana deslizante (protección anti fuerza bruta).
 *
 * Solo cuentan los intentos FALLIDOS: tras maxAttempts fallos dentro de la
 * ventana, la clave queda bloqueada hasta que el más antiguo salga de ella.
 *
 * Cada intento se reserva ANTES de verificar la contraseña (tryAcquire) y se
 * devuelve si sale bien (release). Así, peticiones simultáneas no pueden
 * saltarse el límite: cada una ocupa su lugar en el contador mientras se
 * verifica, en vez de mirar un contador que todavía no se actualizó.
 *
 * La clave agrupa los intentos (p. ej. "login:<ip>:<usuario>" para el login
 * o "refresh:<ip>" para la renovación de tokens).
 */
final class RateLimiter
{
    public function __construct(
        private readonly RateLimitRepository $attempts,
        private readonly int $maxAttempts,
        private readonly int $windowSeconds,
    ) {}

    /**
     * Reserva un intento: devuelve su identificador, o null si la clave ya
     * agotó sus intentos dentro de la ventana (hay que responder 429).
     */
    public function tryAcquire(string $key): ?int
    {
        $now = time();
        // Mantenimiento oportunista: descartar intentos fuera de la ventana.
        $this->attempts->purgeBefore($now - $this->windowSeconds);
        return $this->attempts->reserve($key, $now - $this->windowSeconds, $this->maxAttempts, $now);
    }

    /** Devuelve un intento reservado que terminó bien: no cuenta como fallo. */
    public function release(int $attempt): void
    {
        $this->attempts->delete($attempt);
    }

    /** Segundos que faltan para poder reintentar (para el header Retry-After). */
    public function retryAfter(string $key): int
    {
        $oldest = $this->attempts->oldestSince($key, time() - $this->windowSeconds);
        if ($oldest === null) {
            return 0;
        }
        return max(0, $oldest + $this->windowSeconds - time());
    }

    public function clear(string $key): void
    {
        $this->attempts->deleteKey($key);
    }
}
