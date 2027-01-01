<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/** Limits attempts in the public client portal. The numbers are in config/packages/rate_limiter.yaml. */
class ClientRequestLimiter
{
    public function __construct(
        private readonly RateLimiterFactory $clientLoginAddressLimiter,
        private readonly RateLimiterFactory $clientLoginTicketLimiter,
        private readonly RateLimiterFactory $clientRequestAddressLimiter,
        private readonly RateLimiterFactory $clientRequestEmailLimiter,
    )
    {
    }

    public function allowLogin(?string $ip, ?string $ticket): bool
    {
        return $this->clientLoginAddressLimiter->create($this->network($ip))->consume()->isAccepted()
            && $this->clientLoginTicketLimiter->create((string)$ticket)->consume()->isAccepted();
    }

    public function loginSucceeded(?string $ticket): void
    {
        $this->clientLoginTicketLimiter->create((string)$ticket)->reset();
    }

    public function allowRequest(?string $ip, ?string $email): bool
    {
        return $this->clientRequestAddressLimiter->create($this->network($ip))->consume()->isAccepted()
            && $this->clientRequestEmailLimiter->create(mb_strtolower(trim((string)$email)))->consume()->isAccepted();
    }

    /** With IPv6 a single connection has very many addresses, so its whole network counts. */
    private function network(?string $ip): string
    {
        return str_contains((string)$ip, ':') ? IpUtils::anonymize($ip) : (string)$ip;
    }
}
