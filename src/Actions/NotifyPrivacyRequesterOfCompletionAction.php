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
 * @method static bool run(PrivacyRequest $privacyRequest)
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

    /** Whether the erasure kept any records under a legal hold, as recorded by the eraser registry. */
    public static function retainedUnderHold(PrivacyRequest $privacyRequest): bool
    {
        $suffix = '.' . PrivacyErasureReceiptData::RETAINED_LEGAL_HOLD;

        foreach (array_keys(is_array($privacyRequest->metadata) ? $privacyRequest->metadata : []) as $key) {
            if (str_starts_with((string) $key, PrivacySubjectEraserRegistry::RETAINED_METADATA_PREFIX) && str_ends_with((string) $key, $suffix)) {
                return true;
            }
        }

        return false;
    }

    public static function failed(PrivacyRequest $privacyRequest): bool
    {
        return data_get($privacyRequest->metadata, 'completion_notice.status') === self::FAILED;
    }

    public function handle(PrivacyRequest $privacyRequest): bool
    {
        $email = $privacyRequest->requester_email;

        if ($privacyRequest->status !== PrivacyRequestStatus::Fulfilled || ! is_string($email) || trim($email) === '') {
            return false;
        }

        try {
            Notification::route('mail', $email)->notify(new PrivacyRequestCompletedNotification(
                reference: $privacyRequest->reference,
                type: $privacyRequest->type,
                retainedUnderHold: self::retainedUnderHold($privacyRequest),
            ));
            $sent = true;
        } catch (Throwable $exception) {
            // The request is already finished; a mail failure must not undo it or hide it.
            report($exception);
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
