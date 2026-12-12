<?php
/**
 * Limitador de peticiones por ventana deslizante con almacenamiento en archivos.
 * Protege endpoints costosos (asistente IA) sin depender de la base de datos.
 */
class RateLimiter {
    /**
     * Registra un intento y devuelve si está permitido.
     *
     * @return array{allowed: bool, retry_after: int, remaining: int}
     */
    public static function attempt(string $bucket, string $key, int $max, int $windowSeconds): array {
        $max = max(1, $max);
        $windowSeconds = max(1, $windowSeconds);
        $now = time();

        $dir = dirname(__DIR__, 2) . '/storage/ratelimit';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            // Si el almacenamiento no está disponible no se bloquea la aplicación.
            return ['allowed' => true, 'retry_after' => 0, 'remaining' => $max];
        }

        $file = $dir . '/' . hash('sha256', $bucket . '|' . $key) . '.json';
        $handle = @fopen($file, 'c+');
        if (!$handle) {
            return ['allowed' => true, 'retry_after' => 0, 'remaining' => $max];
        }

        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            return ['allowed' => true, 'retry_after' => 0, 'remaining' => $max];
        }

        $contents = stream_get_contents($handle);
        $times = json_decode((string) $contents, true);
        if (!is_array($times)) {
            $times = [];
        }

        $times = array_values(array_filter(
            $times,
            static fn($timestamp) => is_int($timestamp) && $timestamp > $now - $windowSeconds
        ));

        if (count($times) >= $max) {
            $retryAfter = max(1, ((int) $times[0] + $windowSeconds) - $now);
            flock($handle, LOCK_UN);
            fclose($handle);
            return ['allowed' => false, 'retry_after' => $retryAfter, 'remaining' => 0];
        }

        $times[] = $now;
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, json_encode($times));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return [
            'allowed'     => true,
            'retry_after' => 0,
            'remaining'   => max(0, $max - count($times)),
        ];
    }
}
