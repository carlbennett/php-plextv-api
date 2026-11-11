<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Account;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;

/**
 * An account's Plex Pass subscription.
 */
final readonly class Subscription implements \JsonSerializable
{
    private bool $active;
    /** @var list<string> */
    private array $features;
    private ?string $paymentService;
    private ?string $plan;
    private ?string $status;
    private ?\DateTimeImmutable $subscribedAt;

    /**
     * @param array<mixed> $data The "subscription" object of a Plex.tv account.
     * @throws UnexpectedResponseException if a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Subscription');
        $this->active = $attributes->bool('active');
        $this->features = $attributes->stringList('features');
        $this->paymentService = $attributes->nullableString('paymentService');
        $this->plan = $attributes->nullableString('plan');
        $this->status = $attributes->nullableString('status');
        $this->subscribedAt = $attributes->nullableDateTime('subscribedAt');
    }

    /**
     * @return list<string> The features the subscription unlocks, such as "webhooks".
     */
    public function getFeatures(): array
    {
        return $this->features;
    }

    /**
     * @return ?string How the subscription is paid for, such as "braintree".
     */
    public function getPaymentService(): ?string
    {
        return $this->paymentService;
    }

    /**
     * @return ?string The plan, such as "monthly", "yearly", or "lifetime".
     */
    public function getPlan(): ?string
    {
        return $this->plan;
    }

    /**
     * @return ?string The status as Plex.tv describes it, such as "Active" or "Inactive".
     */
    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function getSubscribedAt(): ?\DateTimeImmutable
    {
        return $this->subscribedAt;
    }

    /**
     * @return bool Whether the subscription is currently active.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * @return array{active: bool, features: list<string>, paymentService: ?string, plan: ?string, status: ?string, subscribedAt: ?string}
     */
    public function jsonSerialize(): array
    {
        return [
            'active' => $this->active,
            'features' => $this->features,
            'paymentService' => $this->paymentService,
            'plan' => $this->plan,
            'status' => $this->status,
            'subscribedAt' => $this->subscribedAt?->format(\DATE_ATOM),
        ];
    }
}
