<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Exceptions;

use LogicException;

/**
 * A download cannot be prepared for a reason staff can act on. The message is written for them
 * and translated, so it is safe to show; any other failure is a fault and is not.
 */
final class PrivacyExportUnavailableException extends LogicException
{
    public static function because(string $reason): self
    {
        return new self((string) __('capell-privacy-center::privacy.admin.messages.export_unavailable.' . $reason));
    }
}
