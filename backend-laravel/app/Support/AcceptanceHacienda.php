<?php

namespace App\Support;

use PDO;
use RuntimeException;

final class AcceptanceHacienda
{
    public const MISSING_ID = '9223372036854775807';

    public const MISSING_DOCUMENT = '/uploads/hacienda/00000000-0000-4000-8000-000000000000.pdf';

    public static function mode(array $options, PDO $pdo): bool
    {
        $empty = array_key_exists('allow-empty-hacienda', $options);
        if ($empty && ($options['allow-empty-hacienda'] !== false || isset($options['hacienda']))) {
            throw new RuntimeException('Elegir Hacienda completa o --allow-empty-hacienda, sin combinarlos.');
        }
        if ($empty) {
            self::assertEmpty($pdo);
        } elseif (! isset($options['hacienda']) || ! preg_match('/\A[1-9][0-9]{0,18}\z/D', $options['hacienda'])) {
            throw new RuntimeException('Hacienda completa requiere un ID aprobado.');
        }

        return $empty;
    }

    public static function assertEmpty(PDO $pdo): void
    {
        // One SELECT gives a consistent view, including drafts, archives and orphan documents.
        $row = $pdo->query('SELECT (SELECT COUNT(*) FROM publicaciones_hacienda) AS publicaciones, (SELECT COUNT(*) FROM archivos_hacienda) AS archivos')->fetch(PDO::FETCH_ASSOC);
        if ((int) $row['publicaciones'] !== 0 || (int) $row['archivos'] !== 0) {
            throw new RuntimeException('Modo vacío rechazado: existen publicaciones o archivos de Hacienda. No se modifican registros.');
        }
    }

    public static function emptyList(string $body): bool
    {
        // Decoding as objects distinguishes [] from {}, {data: []} and other false empties.
        return json_decode($body, false) === [] && json_last_error() === JSON_ERROR_NONE;
    }
}
