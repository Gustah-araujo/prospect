<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Single entry point for the structured background-activity log. Every entry
 * is a JSON object on the dedicated `background` channel (see config/logging.php),
 * so a collector can ingest it into OpenObserve or a similar store without
 * parsing free-form text.
 *
 * Sensitive keys are redacted recursively: tool arguments may carry leads'
 * phones/e-mails, and prompts may carry personal data, so only IDs, names and
 * counters ever reach the log.
 *
 * Logging is best-effort: a failure to resolve/write the channel must never
 * interrupt a job, a command or a webhook. Tests that swap the Log facade for
 * a mock rely on that too.
 */
final class BackgroundLogger
{
    public const CHANNEL = 'background';

    /**
     * Keys whose values must never reach the log. Matched case-insensitively at
     * any depth of the context array.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'secret',
        'token',
        'authorization',
        'phone',
        'email',
        'body',
        'content',
        'prompt',
        'payload',
    ];

    /**
     * @param  array<string, mixed>  $context
     */
    public static function event(string $event, array $context = []): void
    {
        self::logger()?->info($event, self::sanitize($context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function failure(string $event, Throwable $exception, array $context = []): void
    {
        self::logger()?->error($event, self::sanitize(array_merge($context, [
            'error' => [
                'class' => $exception::class,
                'message' => $exception->getMessage(),
            ],
        ])));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function error(string $event, array $context = []): void
    {
        self::logger()?->error($event, self::sanitize($context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function shareContext(array $context): void
    {
        try {
            Log::shareContext(self::sanitize($context));
        } catch (Throwable) {
            // Best-effort: never let logging break the worker.
        }
    }

    /**
     * Drop the shared context. Used at the end of a job so context never leaks
     * into the next job handled by the same worker process.
     */
    public static function flushContext(): void
    {
        try {
            Log::flushSharedContext();
        } catch (Throwable) {
            // Best-effort: never let logging break the worker.
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function sharedContext(): array
    {
        try {
            return Log::sharedContext();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Redact sensitive values at any depth.
     *
     * @param  array<mixed, mixed>  $context
     * @return array<mixed, mixed>
     */
    private static function sanitize(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            if (in_array(mb_strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $sanitized[$key] = '[redacted]';

                continue;
            }

            $sanitized[$key] = is_array($value) ? self::sanitize($value) : $value;
        }

        return $sanitized;
    }

    private static function logger(): ?LoggerInterface
    {
        try {
            return Log::channel(self::CHANNEL);
        } catch (Throwable) {
            return null;
        }
    }
}
