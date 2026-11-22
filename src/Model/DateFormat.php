<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;

/**
 * Даты API: ISO 8601 в UTC с «Z».
 *
 * @internal
 */
final class DateFormat
{
    /**
     * @throws Exception
     */
    public static function parse(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== ''
            ? new DateTimeImmutable($value)
            : null;
    }

    public static function format(?DateTimeInterface $value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        $dateTimeZone = new DateTimeZone('UTC');

        return DateTimeImmutable::createFromInterface($value)
            ->setTimezone($dateTimeZone)
            ->format('Y-m-d\TH:i:s\Z');
    }
}
