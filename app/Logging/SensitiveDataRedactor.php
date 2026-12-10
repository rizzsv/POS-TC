<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Redaksi terpusat Monolog untuk seluruh kredensial dan data sensitif (FT-21).
 *
 * Melindungi log aplikasi maupun worker queue agar password, token, cookie,
 * header authorization, secret, dan kredensial DSN tidak pernah tertulis
 * secara mentah ke file log atau stderr.
 */
final class SensitiveDataRedactor implements ProcessorInterface
{
    public const MASK = '[REDACTED]';

    /** @var array<int, string> */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'secret',
        'token',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'dsn',
        'private_key',
        'credential',
        'app_key',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redactArray($record->context),
            extra: $this->redactArray($record->extra),
        );
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function redactArray(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $sanitized[$key] = self::MASK;

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->redactArray($value);
            } elseif (is_string($value)) {
                $sanitized[$key] = $this->redactString($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    public function redactString(string $value): string
    {
        // Redaksi kredensial pada DSN/URL: scheme://user:pass@host -> scheme://[REDACTED]@host
        $value = (string) preg_replace(
            '/\b((?:pgsql|postgres|postgresql|mysql|mariadb|redis|rediss|amqp|amqps|https?):\/\/)([^\/\s@]+)@/i',
            '$1'.self::MASK.'@',
            $value,
        );

        // Redaksi Authorization header (Bearer / Basic).
        $value = (string) preg_replace(
            '/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/]+=*/i',
            '$1 '.self::MASK,
            $value,
        );

        // Redaksi pasangan key=value untuk password/token/secret/cookie pada string log.
        $value = (string) preg_replace(
            '/\b(password|passwd|secret|token|authorization|cookie|laravel_session|xsrf-token)\s*([=:])\s*([^\s;,]+)/i',
            '$1$2'.self::MASK,
            $value,
        );

        return $value;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
