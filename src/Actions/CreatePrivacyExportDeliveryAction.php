<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Admin\Support\Auth\AccountLinkAddress;
use Capell\PrivacyCenter\Data\PrivacyExportDeliveryLinkData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Exceptions\PrivacyExportUnavailableException;
use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Prepares the person's data for a fulfilled access or export request as an encrypted file and
 * returns a signed link to send them. The link expires, allows a few downloads, and replaces any
 * earlier link for the same request.
 *
 * @method static PrivacyExportDeliveryLinkData run(PrivacyRequest $privacyRequest, ?Model $createdBy = null)
 */
final class CreatePrivacyExportDeliveryAction
{
    use AsFake;
    use AsObject;

    public function handle(PrivacyRequest $privacyRequest, ?Model $createdBy = null): PrivacyExportDeliveryLinkData
    {
        $privacyRequest = PrivacyRequest::query()->findOrFail($privacyRequest->id);

        if (! in_array($privacyRequest->type, [PrivacyRequestType::Access, PrivacyRequestType::Export], true)) {
            throw PrivacyExportUnavailableException::because('wrong_type');
        }

        if ($privacyRequest->status !== PrivacyRequestStatus::Fulfilled) {
            throw PrivacyExportUnavailableException::because('not_fulfilled');
        }

        $subject = $privacyRequest->subject;
        if (! $subject instanceof Model) {
            throw PrivacyExportUnavailableException::because('no_subject');
        }

        $export = BuildPrivacyExportAction::run($subject, $privacyRequest->type->value, $privacyRequest->id);
        if (! $export->isComplete()) {
            throw PrivacyExportUnavailableException::because('incomplete');
        }

        $disk = $this->disk();
        $token = Str::lower((string) Str::ulid());
        $path = 'privacy-exports/' . $token . '.json.enc';
        $now = CarbonImmutable::now();
        $expiresAt = $now->addHours($this->positiveConfig('expires_after_hours', 168));
        $maxDownloads = $this->positiveConfig('max_downloads', 3);

        // The request row is locked for the whole step, so two staff creating a link at once cannot both
        // leave a live link. The file is written inside the transaction and removed again if anything
        // after it fails, so a failure never leaves an encrypted export with no delivery pointing at it.
        try {
            $delivery = DB::transaction(function () use ($privacyRequest, $export, $createdBy, $token, $disk, $path, $expiresAt, $maxDownloads, $now): PrivacyExportDelivery {
                $locked = PrivacyRequest::query()->whereKey($privacyRequest->id)->lockForUpdate()->firstOrFail();
                throw_if($locked->status !== PrivacyRequestStatus::Fulfilled, PrivacyExportUnavailableException::because('not_fulfilled'));
                // The person may have been erased while the export was being built, so it must not be stored.
                throw_if($locked->subject_type === null, PrivacyExportUnavailableException::because('no_subject'));

                PrivacyExportDelivery::query()
                    ->where('privacy_request_id', $privacyRequest->id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => $now]);

                $delivery = PrivacyExportDelivery::query()->create([
                    'token' => $token,
                    'privacy_request_id' => $privacyRequest->id,
                    'site_id' => $privacyRequest->site_id,
                    'created_by_type' => PrivacyIdentifier::morphType($createdBy),
                    'created_by_id' => $createdBy?->getKey(),
                    'disk' => $disk,
                    'path' => $path,
                    'expires_at' => $expiresAt,
                    'max_downloads' => $maxDownloads,
                ]);

                // The file holds personal data, so it is stored encrypted and never on a public disk.
                $stored = Storage::disk($disk)->put($path, Crypt::encryptString(json_encode([
                    'reference' => $privacyRequest->reference,
                    'type' => $privacyRequest->type->value,
                    'generated_at' => $now->toIso8601String(),
                    'data' => $export->toArray(),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)));
                // A disk set not to throw only answers false; the person would be sent a link to nothing.
                throw_if($stored === false, PrivacyExportUnavailableException::because('not_stored'));

                return $delivery;
            });
        } catch (Throwable $throwable) {
            Storage::disk($disk)->delete($path);

            throw $throwable;
        }

        PurgePrivacyExportDeliveriesAction::run();

        return new PrivacyExportDeliveryLinkData(
            delivery: $delivery,
            url: resolve(AccountLinkAddress::class)->trusted(URL::temporarySignedRoute('capell-privacy-center.exports.download', $expiresAt, ['token' => $token])),
            expiresAt: $expiresAt,
            maxDownloads: $maxDownloads,
        );
    }

    private function disk(): string
    {
        $disk = config('capell-privacy-center.exports.disk');

        return is_string($disk) && $disk !== '' ? $disk : 'local';
    }

    private function positiveConfig(string $key, int $fallback): int
    {
        $value = config('capell-privacy-center.exports.' . $key);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : $fallback;
    }
}
