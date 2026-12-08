<?php

declare(strict_types=1);

namespace River\Core\Queue;

use RuntimeException;
use Throwable;

final class JobPayload
{
    public static function make(Job $job): string
    {
        try {
            $command = serialize($job);
        } catch (Throwable $e) {
            throw new RuntimeException('Unable to serialize job [' . $job::class . ']: ' . $e->getMessage(), 0, $e);
        }

        return json_encode([
            'job'     => $job::class,
            'tries'   => $job->tries,
            'command' => base64_encode($command),
        ], JSON_THROW_ON_ERROR);
    }

    public static function name(string $payload): string
    {
        $data = json_decode($payload, true);

        return is_array($data) ? (string) ($data['job'] ?? 'unknown') : 'unknown';
    }

    public static function job(string $payload): Job
    {
        $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        $command = base64_decode((string) ($data['command'] ?? ''), true);

        $job = $command === false ? false : unserialize($command);

        if (!$job instanceof Job) {
            throw new RuntimeException('Invalid job payload [' . self::name($payload) . '].');
        }

        return $job;
    }
}
