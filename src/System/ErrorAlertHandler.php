<?php

declare(strict_types=1);

namespace App\System;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

/** Serious errors in prod: a page with "Something went wrong" or a crashed command (config/packages/monolog.yaml). */
final class ErrorAlertHandler extends AbstractProcessingHandler
{
    public function __construct(private readonly AdminAlert $alert)
    {
        parent::__construct(Level::Critical);
    }

    protected function write(LogRecord $record): void
    {
        $exception = $record->context['exception'] ?? null;
        if ($exception instanceof \Throwable) {
            $this->alert->send($exception::class.' in '.basename($exception->getFile()).', line '.$exception->getLine(), $exception->getMessage());
        } else {
            $this->alert->send($record->message);
        }
    }
}
