<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Removes requester email addresses that are no longer needed, whether or not a retention rule
 * exists. A public request whose confirmation link expired unconfirmed is cancelled and loses its
 * address. A fulfilled, rejected or cancelled request keeps its address for
 * `request_contact_retention_days` after it closed, long enough to confirm the outcome to the
 * person, and then loses it.
 *
 * @method static int run(?CarbonInterface $now = null)
 */
final class ClearPrivacyRequestContactsAction
{
    use AsFake;
    use AsObject;

    public static function retentionDays(): int
    {
        $days = config('capell-privacy-center.request_contact_retention_days', 30);

        return is_numeric($days) ? max(0, (int) $days) : 30;
    }

    public function handle(?CarbonInterface $now = null): int
    {
        $now = $now instanceof CarbonInterface ? CarbonImmutable::instance($now) : CarbonImmutable::now();

        return $this->expireUnconfirmed($now) + $this->clearClosed($now);
    }

    private function expireUnconfirmed(CarbonImmutable $now): int
    {
        $cleared = 0;

        PrivacyRequest::query()
            ->where('status', PrivacyRequestStatus::Verifying)
            ->chunkById(200, function ($requests) use ($now, &$cleared): void {
                foreach ($requests as $privacyRequest) {
                    if (! $privacyRequest instanceof PrivacyRequest || ! $this->confirmationExpired($privacyRequest, $now)) {
                        continue;
                    }

                    // A new submission may have renewed the link since this chunk was read, so
                    // re-check under the same row lock the form takes.
                    $expired = DB::transaction(function () use ($privacyRequest, $now): bool {
                        $locked = PrivacyRequest::query()->whereKey($privacyRequest->getKey())
                            ->where('status', PrivacyRequestStatus::Verifying)->lockForUpdate()->first();
                        if (! $locked instanceof PrivacyRequest || ! $this->confirmationExpired($locked, $now)) {
                            return false;
                        }

                        $metadata = is_array($locked->metadata) ? $locked->metadata : [];
                        // The unused token goes with the request; only the time it lapsed is kept.
                        $metadata['public_intake'] = ['confirmation_expired_at' => $now->toIso8601String()];

                        $locked->forceFill([
                            'status' => PrivacyRequestStatus::Cancelled,
                            'requester_email' => null,
                            'metadata' => $metadata,
                        ])->save();

                        return true;
                    });

                    if (! $expired) {
                        continue;
                    }

                    $cleared++;
                }
            });

        return $cleared;
    }

    private function clearClosed(CarbonImmutable $now): int
    {
        $cutoff = $now->subDays(self::retentionDays());
        $cleared = 0;

        PrivacyRequest::query()
            ->whereNotNull('requester_email')
            ->where(static fn (Builder $query): Builder => $query
                ->where(static fn (Builder $closed): Builder => $closed
                    ->where('status', PrivacyRequestStatus::Fulfilled)
                    ->where('fulfilled_at', '<=', $cutoff))
                ->orWhere(static fn (Builder $closed): Builder => $closed
                    ->where('status', PrivacyRequestStatus::Rejected)
                    ->where('rejected_at', '<=', $cutoff))
                ->orWhere('status', PrivacyRequestStatus::Cancelled))
            ->chunkById(200, static function ($requests) use (&$cleared): void {
                foreach ($requests as $privacyRequest) {
                    if ($privacyRequest instanceof PrivacyRequest) {
                        $privacyRequest->forceFill(['requester_email' => null])->save();
                        $cleared++;
                    }
                }
            });

        return $cleared;
    }

    private function confirmationExpired(PrivacyRequest $privacyRequest, CarbonImmutable $now): bool
    {
        $expiresAt = data_get($privacyRequest->metadata, 'public_intake.verification_expires_at');

        if (! is_string($expiresAt)) {
            return false;
        }

        try {
            return CarbonImmutable::parse($expiresAt)->lessThanOrEqualTo($now);
        } catch (Throwable) {
            return false;
        }
    }
}
