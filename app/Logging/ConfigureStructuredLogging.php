<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Logger as MonologLogger;

/**
 * Tap logging terpusat (FT-21): memasang redaksi data sensitif pada semua
 * channel yang dikonfigurasi dan JSON formatter pada channel terstruktur.
 */
final class ConfigureStructuredLogging
{
    public function __invoke(Logger $logger, bool $asJson = false): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof MonologLogger) {
            return;
        }

        $monolog->pushProcessor(new SensitiveDataRedactor);

        if ($asJson) {
            foreach ($monolog->getHandlers() as $handler) {
                if ($handler instanceof FormattableHandlerInterface) {
                    $handler->setFormatter(new JsonFormatter);
                }
            }
        }
    }
}
