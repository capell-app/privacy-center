<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An account model that is soft-deleted rather than removed, as many applications' users are.
 *
 * @property int $id
 * @property string $name
 */
final class PrivacyCenterSoftDeletingTestSubject extends Model
{
    use SoftDeletes;

    protected $table = 'privacy_center_test_subjects';

    /** @var array<string> */
    protected $guarded = [];
}
