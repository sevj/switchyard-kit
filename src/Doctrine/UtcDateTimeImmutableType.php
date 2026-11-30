<?php

declare(strict_types=1);

namespace Switchyard\Kit\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Type;

/**
 * The suite's date column (storage-plan-2026-11-30.md, section 2): the same column as
 * `datetime_immutable` (PostgreSQL `timestamp`, MySQL `datetime`), always written and read in UTC,
 * whatever PHP's time zone. Registered as `utc_datetime_immutable` by the kit.
 */
final class UtcDateTimeImmutableType extends DateTimeImmutableType
{
    public const string NAME = 'utc_datetime_immutable';

    private static ?\DateTimeZone $utc = null;

    /**
     * Registers the type where the bundle does not, such as a test that builds its connection itself.
     */
    public static function register(): void
    {
        if (!Type::hasType(self::NAME)) {
            Type::addType(self::NAME, self::class);
        }
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            $value = \DateTimeImmutable::createFromInterface($value)->setTimezone(self::utc());
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)->setTimezone(self::utc());
        }
        if (!\is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', \DateTimeInterface::class]);
        }

        $date = \DateTimeImmutable::createFromFormat($platform->getDateTimeFormatString(), $value, self::utc());
        if (false === $date) {
            // Fractional seconds or another layout the platform's format does not cover.
            try {
                $date = new \DateTimeImmutable($value, self::utc());
            } catch (\Exception $exception) {
                throw InvalidFormat::new($value, self::NAME, $platform->getDateTimeFormatString(), $exception);
            }
        }

        return $date->setTimezone(self::utc());
    }

    private static function utc(): \DateTimeZone
    {
        return self::$utc ??= new \DateTimeZone('UTC');
    }
}
