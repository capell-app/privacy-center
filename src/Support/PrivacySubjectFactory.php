<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Data\Privacy\PrivacySubject;
use Illuminate\Database\Eloquent\Model;

/** The Core privacy subject for a request's subject model, carrying its email address when the model has one. */
final class PrivacySubjectFactory
{
    public static function forModel(Model $subject): PrivacySubject
    {
        $email = $subject->getAttribute('email');

        return PrivacySubject::forModel($subject, is_string($email) && $email !== '' ? $email : null);
    }
}
