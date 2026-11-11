<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Internal;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;

/**
 * Reads typed values from the attributes of a Plex.tv XML element or the fields of a decoded JSON object.
 *
 * Unknown fields are ignored. Values of the wrong type throw rather than being coerced, and messages name the field,
 * never its value.
 *
 * @internal
 */
final class Attributes
{
    /**
     * @param array<mixed> $data The element's attributes, as returned by XMLReader::getAttribute(), or a decoded JSON object.
     * @param string $element The element name, for error messages.
     */
    public function __construct(#[\SensitiveParameter] private array $data, private string $element) {}

    /**
     * Gets a flag. A missing, null, or empty value means false; otherwise only true, false, 0, 1, "0", and "1" are accepted.
     *
     * @throws UnexpectedResponseException if the value is not a flag.
     */
    public function bool(string $name): bool
    {
        $value = $this->data[$name] ?? null;
        return match ($value)
        {
            null, '', false, 0, '0' => false,
            true, 1, '1' => true,
            default => throw $this->invalid($name, 'a non-boolean'),
        };
    }

    /**
     * @throws UnexpectedResponseException if the value is missing or not a whole number.
     */
    public function int(string $name): int
    {
        $value = $this->nullableInt($name);
        if ($value === null)
            throw $this->missing($name);

        return $value;
    }

    /**
     * Gets a whole number, where a missing, null, or empty value means null. Numeric strings are accepted only when
     * they are exactly a whole number, without spaces, signs other than "-", or fractions; leading zeros are allowed.
     *
     * @throws UnexpectedResponseException if the value is not a whole number, or does not fit in an int.
     */
    public function nullableInt(string $name): ?int
    {
        $value = $this->data[$name] ?? null;
        if ($value === null || $value === '') return null;
        if (\is_int($value)) return $value;

        if (!\is_string($value) || \preg_match('/^(-?)(\d+)\z/', $value, $match) !== 1)
            throw $this->invalid($name, 'a non-numeric');

        // leading zeros, as in "007", are accepted as 0.x did; filter_var() alone would reject them
        $digits = \ltrim($match[2], '0');
        $int = \filter_var($match[1] . ($digits === '' ? '0' : $digits), \FILTER_VALIDATE_INT);
        if ($int === false)
            throw $this->invalid($name, 'an out-of-range');

        return $int;
    }

    /**
     * Gets text, where an empty value is an empty string. Whole numbers are accepted as their decimal text.
     *
     * @throws UnexpectedResponseException if the value is missing or not text.
     */
    public function string(string $name): string
    {
        $value = $this->nullableString($name);
        if ($value !== null) return $value;

        if (($this->data[$name] ?? null) === '') return '';
        throw $this->missing($name);
    }

    /**
     * Gets text that must not be empty.
     *
     * @return non-empty-string
     * @throws UnexpectedResponseException if the value is missing, empty, or not text.
     */
    public function nonEmptyString(string $name): string
    {
        $value = $this->nullableString($name);
        if ($value === null)
            throw $this->missing($name);

        return $value;
    }

    /**
     * Gets text, where a missing, null, or empty value means null. Whole numbers are accepted as their decimal text.
     *
     * @return ?non-empty-string
     * @throws UnexpectedResponseException if the value is not text.
     */
    public function nullableString(string $name): ?string
    {
        $value = $this->data[$name] ?? null;
        if ($value === null || $value === '') return null;
        if (\is_int($value)) return (string) $value;
        if (!\is_string($value))
            throw $this->invalid($name, 'a non-text');

        return $value;
    }

    /**
     * Gets a point in time, sent either as Unix seconds (a number or numeric string) or as ISO-8601 text. A missing,
     * null, empty, or zero value means null.
     *
     * @return ?\DateTimeImmutable The time in UTC.
     * @throws UnexpectedResponseException if the value is neither.
     */
    public function nullableDateTime(string $name): ?\DateTimeImmutable
    {
        $value = $this->data[$name] ?? null;
        if ($value === null || $value === '' || $value === 0 || $value === '0') return null;

        $utc = new \DateTimeZone('UTC');
        if (\is_int($value) || (\is_string($value) && \preg_match('/^-?\d{1,12}\z/', $value) === 1))
            return (new \DateTimeImmutable('@' . $value))->setTimezone($utc);

        $iso8601 = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,9})?)?(Z|[+-]\d{2}(:?\d{2})?)?\z/i';
        if (!\is_string($value) || \preg_match($iso8601, $value) !== 1)
            throw $this->invalid($name, 'an invalid date');

        try
        {
            return (new \DateTimeImmutable($value, $utc))->setTimezone($utc);
        }
        catch (\Exception)
        {
            throw $this->invalid($name, 'an invalid date');
        }
    }

    /**
     * Gets a list of strings, where a missing or null value means an empty list. Items that are not text are skipped.
     *
     * @return list<string>
     * @throws UnexpectedResponseException if the value is not a list.
     */
    public function stringList(string $name): array
    {
        return \array_values(\array_filter($this->list($name), fn (mixed $item): bool => \is_string($item) && $item !== ''));
    }

    /**
     * Gets a list of values, such as nested objects, where a missing or null value means an empty list.
     *
     * @return list<mixed>
     * @throws UnexpectedResponseException if the value is not a list.
     */
    public function list(string $name): array
    {
        $value = $this->data[$name] ?? null;
        if ($value === null) return [];
        if (!\is_array($value) || !\array_is_list($value))
            throw $this->invalid($name, 'a non-list');

        return $value;
    }

    /**
     * Gets a nested object, where a missing or null value means null.
     *
     * @return ?array<mixed>
     * @throws UnexpectedResponseException if the value is not an object.
     */
    public function nullableObject(string $name): ?array
    {
        $value = $this->data[$name] ?? null;
        if ($value === null) return null;
        if (!\is_array($value) || ($value !== [] && \array_is_list($value)))
            throw $this->invalid($name, 'a non-object');

        return $value;
    }

    private function missing(string $name): UnexpectedResponseException
    {
        return new UnexpectedResponseException(\sprintf('%s is missing its %s attribute', $this->element, $name));
    }

    private function invalid(string $name, string $problem): UnexpectedResponseException
    {
        return new UnexpectedResponseException(\sprintf('%s has %s %s attribute', $this->element, $problem, $name));
    }
}
