<?php

namespace App\Support\Monitoring;

use UnexpectedValueException;

/**
 * An answer of Prometheus to an instant query: its lines, one per measure.
 */
final class PrometheusAnswer
{
    private const int LABEL_LENGTH = 255;

    /**
     * The lines that name a server and hold a number (« NaN » and « +Inf »
     * are no measure).
     *
     * @return list<array{measure: string, server: string, value: float, labels: array<mixed>}>
     *
     * @throws UnexpectedValueException when it is not an answer of Prometheus
     */
    public static function lines(mixed $answer): array
    {
        $data = is_array($answer) && ($answer['status'] ?? null) === 'success' && is_array($answer['data'] ?? null) ? $answer['data'] : [];

        if (! is_array($data['result'] ?? null)) {
            throw new UnexpectedValueException('Not an answer of Prometheus.');
        }

        $lines = [];

        foreach ($data['result'] as $line) {
            $labels = is_array($line) && is_array($line['metric'] ?? null) ? $line['metric'] : [];
            $sample = is_array($line) && is_array($line['value'] ?? null) ? ($line['value'][1] ?? null) : null;
            $measure = self::label($labels, '__name__');
            $server = self::label($labels, 'server');

            if ($measure !== null && $server !== null && is_numeric($sample)) {
                $lines[] = ['measure' => $measure, 'server' => $server, 'value' => (float) $sample, 'labels' => $labels];
            }
        }

        return $lines;
    }

    /**
     * A label, null when it is missing, empty or too long to be one of ours.
     *
     * @param  array<mixed>  $labels
     */
    public static function label(array $labels, string $name, int $length = self::LABEL_LENGTH): ?string
    {
        $value = $labels[$name] ?? null;

        return is_string($value) && $value !== '' && mb_strlen($value) <= $length ? $value : null;
    }
}
