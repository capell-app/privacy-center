<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

final class PrivacyExportDeliveryLinkData extends Data
{
    public function __construct(
        public PrivacyExportDelivery $delivery,
        public string $url,
        public CarbonImmutable $expiresAt,
        public int $maxDownloads,
    ) {}
}
