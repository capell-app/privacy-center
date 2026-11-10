<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\PrivacyExportDeliveryLinkData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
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
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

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
            throw new LogicException('Only access and export requests are delivered as a download.');
        }

        if ($privacyRequest->status !== PrivacyRequestStatus::Fulfilled) {
            throw new LogicException('Fulfil the privacy request before sending its download.');
        }

        $subject = $privacyRequest->subject;
        if (! $subject instanceof Model) {
            throw new LogicException('The privacy request has no person to export.');
        }

        $export = BuildPrivacyExportAction::run($subject, $privacyRequest->type->value, $privacyRequest->id);
        if (! $export->isComplete()) {
            throw new LogicException('The export is incomplete; resolve the review items before sending it.');
        }

        $disk = $this->disk();
        $token = Str::lower((string) Str::ulid());
        $path = 'privacy-exports/' . $token . '.json.enc';
        $now = CarbonImmutable::now();
        $expiresAt = $now->addHours($this->positiveConfig('expires_after_hours', 168));
        $maxDownloads = $this->positiveConfig('max_downloads', 3);

        // The file holds personal data, so it is stored encrypted and never on a public disk.
        Storage::disk($disk)->put($path, Crypt::encryptString(json_encode([
            'reference' => $privacyRequest->reference,
            'type' => $privacyRequest->type->value,
            'generated_at' => $now->toIso8601String(),
            'data' => $export->toArray(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)));

        $delivery = DB::transaction(function () use ($privacyRequest, $createdBy, $token, $disk, $path, $expiresAt, $maxDownloads, $now): PrivacyExportDelivery {
            PrivacyExportDelivery::query()
                ->where('privacy_request_id', $privacyRequest->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now]);

            return PrivacyExportDelivery::query()->create([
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
        });

        PurgePrivacyExportDeliveriesAction::run();

        return new PrivacyExportDeliveryLinkData(
            delivery: $delivery,
            url: URL::temporarySignedRoute('capell-privacy-center.exports.download', $expiresAt, ['token' => $token]),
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
