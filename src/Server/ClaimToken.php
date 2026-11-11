<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Server;

use \CarlBennett\PlexTvAPI\Auth\Secret;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * A short-lived token that claims a new Plex Media Server for the account, for example through the PLEX_CLAIM
 * setting of the official Docker image.
 *
 * Claim tokens last about four minutes. When Plex.tv does not say when the token expires, it is taken to expire
 * DEFAULT_LIFETIME seconds after it was fetched, and an expiry Plex.tv gives is never trusted beyond MAX_LIFETIME
 * seconds after the fetch. Do not cache or reuse a token after isExpired() returns true.
 */
final readonly class ClaimToken implements \JsonSerializable
{
    /** Seconds a claim token is assumed to last when Plex.tv does not say. */
    public const int DEFAULT_LIFETIME = 240;

    /** The longest lifetime accepted from Plex.tv, in seconds; a later expiry is cut to this. */
    public const int MAX_LIFETIME = 3600;

    private \DateTimeImmutable $expiresAt;
    private Secret $token;

    /**
     * @param Secret $token The claim token.
     * @param \DateTimeImmutable $expiresAt When it expires.
     * @throws \InvalidArgumentException if the token is not a well-formed claim token.
     */
    public function __construct(#[\SensitiveParameter] Secret $token, \DateTimeImmutable $expiresAt)
    {
        if (\preg_match('/^claim-[A-Za-z0-9_-]+\z/', $token->reveal()) !== 1)
            throw new \InvalidArgumentException('a claim token must be "claim-" followed by letters, digits, "_", or "-"');

        $this->token = $token;
        $this->expiresAt = $expiresAt->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * Gets a new claim token for the token's account. This connects to the Plex.tv API.
     *
     * GET /api/claim/token.json
     *
     * @param string $token The user's access token.
     * @param ?\DateTimeImmutable $now The fetch time, for computing the default expiry; null for the current time.
     * @throws \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException if the token is not accepted.
     * @throws UnexpectedResponseException if the reply has no well-formed claim token.
     * @throws PlexTvAPIException if the request fails.
     */
    public static function get(#[\SensitiveParameter] string $token, ?\DateTimeImmutable $now = null): self
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $json = PlexRequest::json('GET', '/api/claim/token.json', $token, [], null, [200]);
        $attributes = new Attributes(Reply::object($json, 'Claim token reply'), 'ClaimToken');

        $claim = $attributes->nullableString('token');
        if ($claim === null)
            throw new UnexpectedResponseException('ClaimToken is missing its token attribute');

        $expiresAt = $attributes->nullableDateTime('expiresAt');
        $expiresIn = $attributes->nullableInt('expiresIn');
        if ($expiresAt === null)
            $expiresAt = $now->modify(\sprintf('+%d seconds', $expiresIn !== null && $expiresIn > 0 ? \min($expiresIn, self::MAX_LIFETIME) : self::DEFAULT_LIFETIME));

        // a far-future expiry would keep a token that Plex.tv has long since dropped; a past one is already expired
        $latest = $now->modify(\sprintf('+%d seconds', self::MAX_LIFETIME));
        if ($expiresAt > $latest) $expiresAt = $latest;

        try
        {
            return new self(new Secret($claim), $expiresAt);
        }
        catch (\InvalidArgumentException)
        {
            throw new UnexpectedResponseException('ClaimToken has a malformed token attribute');
        }
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * @return Secret The claim token, starting "claim-". Give it only to the server being claimed.
     */
    public function getToken(): Secret
    {
        return $this->token;
    }

    /**
     * @param ?\DateTimeImmutable $now The time to check against; null for the current time.
     */
    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        return ($now ?? new \DateTimeImmutable()) >= $this->expiresAt;
    }

    /**
     * @return array{claimToken: string, expiresAt: string}
     */
    public function __debugInfo(): array
    {
        return ['claimToken' => Secret::REDACTED, 'expiresAt' => $this->expiresAt->format(\DATE_ATOM)];
    }

    /**
     * The result never includes the token.
     *
     * @return array{expiresAt: string}
     */
    public function jsonSerialize(): array
    {
        return ['expiresAt' => $this->expiresAt->format(\DATE_ATOM)];
    }
}
