<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Spatie\LaravelData\Data;

final class PublicPrivacyRequestData extends Data
{
    public function __construct(
        public PrivacyRequestType $type,
        public string $email,
        public int $siteId,
    ) {}
}
