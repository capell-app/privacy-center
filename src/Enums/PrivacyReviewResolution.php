<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Enums;

enum PrivacyReviewResolution: string
{
    case Linked = 'linked';
    case Unrelated = 'unrelated';
    // Read historical rows only; new deliveries belong to a named request.
    case Delivered = 'delivered';
    case Erased = 'erased';
    case Retain = 'retain';
}
