<?php

namespace App\Services;

class StadiumSeatingMap
{
    /** Generate illustrative separated horseshoe sections, not real seat coordinates. */
    public static function ring(float $outerX, float $outerY, float $innerX, float $innerY, int $count): array
    {
        $sections = [];
        $step = 270 / $count;
        for ($index = 0; $index < $count; $index++) {
            $start = 45 + $index * $step + 0.65;
            $end = 45 + ($index + 1) * $step - 0.65;
            [$ox1, $oy1] = self::point($outerX, $outerY, $start);
            [$ox2, $oy2] = self::point($outerX, $outerY, $end);
            [$ix2, $iy2] = self::point($innerX, $innerY, $end);
            [$ix1, $iy1] = self::point($innerX, $innerY, $start);
            $sections[] = sprintf(
                'M %.2f %.2f A %.2f %.2f 0 0 1 %.2f %.2f L %.2f %.2f A %.2f %.2f 0 0 0 %.2f %.2f Z',
                $ox1, $oy1, $outerX, $outerY, $ox2, $oy2,
                $ix2, $iy2, $innerX, $innerY, $ix1, $iy1,
            );
        }
        return $sections;
    }

    /**
     * Return a labelled illustrative ring for the public event-selection map.
     * These labels are deliberately presentation-only until an organiser
     * supplies verified event-specific section and seat data.
     */
    public static function illustrativeRing(
        float $outerX,
        float $outerY,
        float $innerX,
        float $innerY,
        int $count,
        string $prefix,
    ): array {
        $sections = [];
        $step = 270 / $count;
        $labelRadiusX = ($outerX + $innerX) / 2;
        $labelRadiusY = ($outerY + $innerY) / 2;

        for ($index = 0; $index < $count; $index++) {
            $start = 45 + $index * $step + 0.65;
            $end = 45 + ($index + 1) * $step - 0.65;
            [$ox1, $oy1] = self::point($outerX, $outerY, $start);
            [$ox2, $oy2] = self::point($outerX, $outerY, $end);
            [$ix2, $iy2] = self::point($innerX, $innerY, $end);
            [$ix1, $iy1] = self::point($innerX, $innerY, $start);
            [$labelX, $labelY] = self::point($labelRadiusX, $labelRadiusY, ($start + $end) / 2);

            $sections[] = [
                'label' => strtoupper($prefix).str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'path' => sprintf(
                    'M %.2f %.2f A %.2f %.2f 0 0 1 %.2f %.2f L %.2f %.2f A %.2f %.2f 0 0 0 %.2f %.2f Z',
                    $ox1, $oy1, $outerX, $outerY, $ox2, $oy2,
                    $ix2, $iy2, $innerX, $innerY, $ix1, $iy1,
                ),
                'label_x' => round($labelX, 2),
                'label_y' => round($labelY, 2),
            ];
        }

        return $sections;
    }

    private static function point(float $radiusX, float $radiusY, float $degrees): array
    {
        $angle = deg2rad($degrees);
        return [320 + $radiusX * sin($angle), 300 - $radiusY * cos($angle)];
    }
}
