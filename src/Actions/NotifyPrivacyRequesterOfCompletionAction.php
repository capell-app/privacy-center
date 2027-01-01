<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Notifications\PrivacyRequestCompletedNotification;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Emails the confirmed requester of a public request once it is finished, with the same message
 * whether or not an account or personal data was found. Every way of finishing a public request
 * calls this, so the requester cannot tell the outcomes apart. The result is recorded on the
 * request so staff know when they must reply by hand instead.
 *
 * @method static bool run(PrivacyRequest $privacyRequest, ?string $locale = null)
 */
final class NotifyPrivacyRequesterOfCompletionAction
{
    use AsFake;
    use AsObject;

    public const string SENT = 'sent';

    public const string FAILED = 'failed';

    /** Whether the request came from the public form, judged before erasure clears its metadata. */
    public static function isPublicRequest(PrivacyRequest $privacyRequest): bool
    {
        return is_array(data_get($privacyRequest->metadata, 'public_intake'));
    }

    /** The language the requester used on the public form, also read before erasure clears the metadata. */
    public static function requesterLocale(PrivacyRequest $privacyRequest): ?string
    {
        $locale = data_get($privacyRequest->metadata, 'public_intake.locale');

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    /** Whether the erasure kept any records under a legal hold, as recorded by the eraser registry. */
    public static function retainedUnderHold(PrivacyRequest $privacyRequest): bool
    {
        $suffix = '.' . PrivacyErasureReceiptData::RETAINED_LEGAL_HOLD;

        return array_any(array_keys(is_array($privacyRequest->metadata) ? $privacyRequest->metadata : []), fn (int|string $key): bool => str_starts_with((string) $key, PrivacySubjectEraserRegistry::RETAINED_METADATA_PREFIX) && str_ends_with((string) $key, $suffix));
    }

    public static function failed(PrivacyRequest $privacyRequest): bool
    {
        return data_get($privacyRequest->metadata, 'completion_notice.status') === self::FAILED;
    }

    public function handle(PrivacyRequest $privacyRequest, ?string $locale = null): bool
    {
        $email = $privacyRequest->requester_email;

        if ($privacyRequest->status !== PrivacyRequestStatus::Fulfilled || ! is_string($email) || trim($email) === '') {
            return false;
        }

        try {
            $notification = new PrivacyRequestCompletedNotification(
                reference: $privacyRequest->reference,
                type: $privacyRequest->type,
                retainedUnderHold: self::retainedUnderHold($privacyRequest),
            );

            // Staff finish requests in the language of their own admin, which may not be the requester's.
            if ($locale !== null) {
                $notification->locale($locale);
            }

            Notification::route('mail', $email)->notify($notification);
            $sent = true;
        } catch (Throwable $throwable) {
            // The request is already finished; a mail failure must not undo it or hide it.
            report($throwable);
            $sent = false;
        }

        // Only this action's own key is written, onto a fresh locked read, so anything recorded on the request while
        // the email was being delivered (for example held records being erased) is kept.
        DB::transaction(static function () use ($privacyRequest, $sent): void {
            $current = PrivacyRequest::query()->whereKey($privacyRequest->getKey())->lockForUpdate()->firstOrFail();
            $metadata = is_array($current->metadata) ? $current->metadata : [];
            $metadata['completion_notice'] = [
                'status' => $sent ? self::SENT : self::FAILED,
                'at' => now()->toIso8601String(),
            ];
            $current->forceFill(['metadata' => $metadata])->save();
            $privacyRequest->setRawAttributes($current->getAttributes(), true);
        });

        return $sent;
    }
}
