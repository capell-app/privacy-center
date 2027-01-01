<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Deletes the files behind download links that have expired, been used up or been revoked.
 * The delivery log row is kept as the record that the data was sent.
 *
 * @method static int run(?CarbonImmutable $now = null, ?Builder<PrivacyExportDelivery> $scope = null)
 */
final class PurgePrivacyExportDeliveriesAction
{
    use AsFake;
    use AsObject;

    /** @param Builder<PrivacyExportDelivery>|null $scope */
    public function handle(?CarbonImmutable $now = null, ?Builder $scope = null): int
    {
        $now ??= CarbonImmutable::now();
        $purged = 0;

        ($scope ?? PrivacyExportDelivery::query())->awaitingPurge($now)->eachById(static function (PrivacyExportDelivery $delivery) use ($now, &$purged): void {
            // A disk set not to throw only answers false. The file is still there, so the next run must try again.
            if (! Storage::disk($delivery->disk)->delete($delivery->path)) {
                return;
            }

            $delivery->forceFill(['purged_at' => $now])->save();
            $purged++;
        });

        return $purged;
    }
}
