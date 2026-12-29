<?php

declare(strict_types=1);

namespace App\Log;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Takes personal data out of everything that is written to the log in prod (config/packages/monolog.yaml): email addresses,
 * dates of birth, tokens, and the values that exceptions quote. Ids, classes, files and lines stay, to find the problem.
 */
final class PersonalDataRemover implements ProcessorInterface
{
    /** Values under these names are never written, whatever they look like. */
    private const SECRET = '/password|secret|token|cookie|authorization|email|mail_|username|identifier|birth|params|bio|display_?name|code$|^text$|^note$/i';

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(message: self::clean($record->message), context: $this->cleanAll($record->context), extra: $this->cleanAll($record->extra));
    }

    public static function clean(string $text): string
    {
        // Values in quotes, such as SQL "Duplicate entry 'ana@example.com'". Names of classes, files, routes and services stay.
        $text = (string) preg_replace_callback(
            ['/(?<!\w)\'([^\'\n]+)\'(?!\w)/u', '/(?<!\w)"([^"\n]+)"(?!\w)/u', '/“([^”\n]+)”/u'],
            static fn (array $match): string => preg_match('/^[\w\\\\:.\/#()$-]*[\\\\:\/_][\w\\\\:.\/#()$-]*$/', $match[1]) ? $match[0] : str_replace($match[1], '…', $match[0]),
            mb_scrub($text),
        );
        $text = (string) preg_replace('/[^\s"\'<>()\[\]{},;:=\/]+@[^\s"\'<>()\[\]{},;:=\/]+/u', '[email]', $text);
        // Links in emails, matches and sessions: long words with a digit.
        $text = (string) preg_replace('/(?<![\w\\\\-])(?=[\w-]*\d)[\w-]{20,}(?![\w-])/', '[token]', $text);
        // The rest of an address after "?" can hold a signature or a search.
        $text = (string) preg_replace('/(\/[\w\/.\[\]-]*)\?[^\s"\']+/', '$1?…', $text);

        return (string) preg_replace('/\b(19\d\d|200\d|201\d)-\d\d-\d\d\b/', '[date]', $text);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private function cleanAll(array $values, int $depth = 0): array
    {
        $clean = [];
        foreach ($values as $name => $value) {
            $clean[$name] = \is_string($name) && preg_match(self::SECRET, $name) && null !== $value ? '…' : $this->cleanValue($value, $depth);
        }

        return $clean;
    }

    private function cleanValue(mixed $value, int $depth): mixed
    {
        return match (true) {
            \is_string($value) => self::clean($value),
            \is_array($value) => $depth < 5 ? $this->cleanAll($value, $depth + 1) : '…',
            $value instanceof \Throwable => $this->cleanException($value),
            $value instanceof \DateTimeInterface, $value instanceof \UnitEnum => $value,
            // An entity or a login token would write itself out.
            \is_object($value) => $value::class,
            default => $value,
        };
    }

    /** @return array<string, mixed> */
    private function cleanException(\Throwable $exception, int $depth = 0): array
    {
        $previous = $exception->getPrevious();

        return [
            'class' => $exception::class,
            'message' => self::clean($exception->getMessage()),
            'code' => $exception->getCode(),
            'file' => $exception->getFile().':'.$exception->getLine(),
            // Without the arguments of the calls.
            'trace' => array_map(static fn (array $call): string => isset($call['file']) ? $call['file'].':'.($call['line'] ?? 0) : ($call['class'] ?? '').($call['type'] ?? '').$call['function'], \array_slice($exception->getTrace(), 0, 30)),
            ...($previous && $depth < 5 ? ['previous' => $this->cleanException($previous, $depth + 1)] : []),
        ];
    }
}
