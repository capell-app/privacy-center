<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Enums;

use Filament\Support\Contracts\HasLabel;

enum PrivacyVerificationMethod: string implements HasLabel
{
    case AccountSession = 'account_session';
    case EmailConfirmation = 'email_confirmation';
    case IdentityDocument = 'identity_document';
    case AuthorisedAgent = 'authorised_agent';
    case Other = 'other';

    public function getLabel(): string
    {
        return __('capell-privacy-center::privacy.verification_methods.' . $this->value);
    }
}
