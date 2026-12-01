<?php

namespace App\Support;

/**
 * Casillas de la isla 3D. La isla es redonda y esta hecha de bloques: cada casilla es un bloque de pasto con
 * coordenadas enteras (x, y), y (0, 0) es el centro. Crece con cada insignia del pase de batalla.
 *
 * La app del cliente dibuja la isla con el radio que manda la API (GET /api/island/layout), asi que este es el
 * unico lugar donde se decide su tamaño.
 */
final class IslandGrid
{
    /**
     * Desde que nivel aplica cada etapa, su nombre y el radio de la isla en casillas.
     *
     * @var list<array{nivel: int, etapa: string, radio: float}>
     */
    public const STAGES = [
        ['nivel' => 1, 'etapa' => 'INICIAL', 'radio' => 3.2],
        ['nivel' => 10, 'etapa' => 'BRONCE', 'radio' => 3.7],
        ['nivel' => 50, 'etapa' => 'PLATA', 'radio' => 4.3],
        ['nivel' => 100, 'etapa' => 'ORO', 'radio' => 4.8],
        ['nivel' => 150, 'etapa' => 'DIAMANTE', 'radio' => 5.4],
    ];

    /** Rotaciones permitidas: cuartos de vuelta (0, 90, 180 y 270 grados). */
    public const ROTATIONS = [0, 1, 2, 3];

    /**
     * @return array{nivel: int, etapa: string, radio: float}
     */
    public static function stage(int $level): array
    {
        $current = self::STAGES[0];

        foreach (self::STAGES as $stage) {
            if ($level >= $stage['nivel']) {
                $current = $stage;
            }
        }

        return $current;
    }

    public static function radius(int $level): float
    {
        return self::stage($level)['radio'];
    }

    public static function contains(int $x, int $y, int $level): bool
    {
        return sqrt($x * $x + $y * $y) <= self::radius($level);
    }

    /** Cuantas casillas tiene la isla en ese nivel. */
    public static function cellCount(int $level): int
    {
        $radius = self::radius($level);
        $limit = (int) ceil($radius);
        $count = 0;

        for ($x = -$limit; $x <= $limit; $x++) {
            for ($y = -$limit; $y <= $limit; $y++) {
                if (sqrt($x * $x + $y * $y) <= $radius) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
