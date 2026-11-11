<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Auth;

/**
 * Holds a token, such as a server's access token or a Plex Home user's token, so that it cannot leak by accident.
 *
 * The value is kept outside the object, so print_r(), var_dump(), var_export(), (array) casts, string casts, and
 * json_encode() all show nothing secret. It cannot be serialized or cloned. Call reveal() only where the token is
 * actually sent.
 */
final class Secret implements \JsonSerializable, \Stringable
{
    /** What a Secret shows instead of its value. */
    public const string REDACTED = '[redacted]';

    /** @var ?\WeakMap<self, string> */
    private static ?\WeakMap $values = null;

    /**
     * @throws \InvalidArgumentException if the value is empty.
     */
    public function __construct(#[\SensitiveParameter] string $value)
    {
        if ($value === '')
            throw new \InvalidArgumentException('a secret must not be empty');

        self::$values ??= new \WeakMap();
        self::$values[$this] = $value;
    }

    /**
     * @return non-empty-string The secret value. Send it only in a request header; never log or display it.
     */
    public function reveal(): string
    {
        $value = self::$values[$this] ?? '';
        if ($value === '')
            throw new \LogicException('the secret has no value');

        return $value;
    }

    /**
     * Compares with another value in constant time.
     */
    public function equals(#[\SensitiveParameter] self|string $other): bool
    {
        return \hash_equals($this->reveal(), $other instanceof self ? $other->reveal() : $other);
    }

    public function __toString(): string
    {
        return self::REDACTED;
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => self::REDACTED];
    }

    public function jsonSerialize(): string
    {
        return self::REDACTED;
    }

    /**
     * @return never
     * @throws \LogicException always: secrets are not serialized.
     */
    public function __serialize(): array
    {
        throw new \LogicException('a secret cannot be serialized');
    }

    /**
     * @param array<mixed> $data
     * @throws \LogicException always: secrets are not serialized.
     */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('a secret cannot be unserialized');
    }

    private function __clone() {}
}
