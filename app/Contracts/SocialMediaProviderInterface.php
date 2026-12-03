<?php

namespace App\Contracts;

use Carbon\CarbonImmutable;

interface SocialMediaProviderInterface
{
    /** Return normalized profile and posts for one account. */
    public function fetch(string $username, CarbonImmutable $since, int $limit): array;
}
