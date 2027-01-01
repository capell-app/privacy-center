<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Core\Models\Site;
use Capell\PrivacyCenter\Data\OverduePrivacyRequestAlertResultData;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Notifications\PrivacyRequestsOverdueNotification;
use Capell\PrivacyCenter\Support\PrivacyOverdueRecipients;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Emails a digest of privacy requests that have passed their deadline.
 *
 * Who sees what: the addresses in `overdue_alerts.recipients` receive every site's overdue
 * requests, including requests that belong to no site. A site's own contacts (its details
 * tab) receive only that site's requests, never another site's. An address in both lists
 * receives everything.
 *
 * A request is announced once, whichever list reached it, and is stamped when its digest is
 * sent. It is announced again only if its deadline is later moved past that stamp, because
 * the new deadline is a new obligation. A request with no recipient from either list goes to the
 * people who may handle it. When there is nobody, it is not stamped and is logged at warning level.
 *
 * Each address is sent its own digest and a failure is contained to that address: it is logged
 * (the address and error class only, never the message) and the other recipients are unaffected.
 * A request is stamped once at least one of its recipients received the digest, so a permanently
 * rejected address cannot cause the digest to be repeated to everyone every day. A request whose
 * only recipients all failed is not stamped, and is tried again on the next run.
 *
 * @method static OverduePrivacyRequestAlertResultData run(?CarbonImmutable $now = null)
 */
final class NotifyOverduePrivacyRequestsAction
{
    use AsFake;
    use AsObject;

    public function handle(?CarbonImmutable $now = null): OverduePrivacyRequestAlertResultData
    {
        $now ??= CarbonImmutable::now();

        if (config('capell-privacy-center.overdue_alerts.enabled', true) === false) {
            return new OverduePrivacyRequestAlertResultData(0, 0);
        }

        $overdue = PrivacyRequest::query()
            ->overdue($now)
            ->where(static fn ($announced) => $announced
                ->whereNull('overdue_notified_at')
                ->orWhereColumn('overdue_notified_at', '<', 'due_at'))
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        if ($overdue->isEmpty()) {
            return new OverduePrivacyRequestAlertResultData(0, 0);
        }

        $global = PrivacyOverdueRecipients::global();
        $siteContacts = $this->siteContacts($overdue);

        /** @var array<string, list<PrivacyRequest>> $byAddress */
        $byAddress = [];
        $handlers = [];
        $unannounced = [];
        $announced = [];

        foreach ($overdue as $request) {
            $addresses = [...$global, ...($siteContacts[$request->site_id] ?? [])];

            if ($addresses === []) {
                $addresses = $handlers[(string) $request->site_id] ??= PrivacyOverdueRecipients::whoMayHandle($request);
            }

            if ($addresses === []) {
                $unannounced[] = $request;

                continue;
            }

            $announced[] = $request;

            foreach ($addresses as $address) {
                $byAddress[mb_strtolower($address)][] = $request;
            }
        }

        if ($unannounced !== []) {
            Log::warning('Overdue privacy requests have no alert recipient and were not announced.', [
                'count' => count($unannounced),
                'references' => array_map(static fn (PrivacyRequest $request): string => $request->reference, $unannounced),
            ]);
        }

        $delivered = [];
        $failed = [];

        foreach ($byAddress as $address => $requests) {
            $unique = collect($requests)->unique('id')->sortBy([['due_at', 'asc'], ['id', 'asc']])->values();

            try {
                Notification::route('mail', $address)->notify(new PrivacyRequestsOverdueNotification(
                    array_values($unique->map(static fn (PrivacyRequest $request): array => [
                        'reference' => $request->reference,
                        'type' => $request->type->getLabel(),
                        'due_at' => $request->due_at?->toDayDateTimeString() ?? '',
                    ])->all()),
                ));
            } catch (Throwable $exception) {
                $failed[] = $address;
                Log::warning('An overdue privacy request digest could not be delivered.', [
                    'address' => $address,
                    'error' => $exception::class,
                ]);

                continue;
            }

            foreach ($unique as $request) {
                $delivered[$request->id] = true;
            }
        }

        // A bulk update leaves the audit trail and overview cache untouched: only the alert stamp changes.
        if ($delivered !== []) {
            PrivacyRequest::query()->whereKey(array_keys($delivered))->update(['overdue_notified_at' => $now]);
        }

        return new OverduePrivacyRequestAlertResultData(
            requests: count($delivered),
            recipients: count($byAddress) - count($failed),
            unannounced: count($unannounced),
            failedRecipients: count($failed),
            unsent: count($announced) - count($delivered),
        );
    }

    /**
     * @param  Collection<int, PrivacyRequest>  $overdue
     * @return array<int, list<string>> site id => that site's contacts
     */
    private function siteContacts(Collection $overdue): array
    {
        $siteIds = $overdue->pluck('site_id')->filter()->unique()->values()->all();

        if ($siteIds === []) {
            return [];
        }

        $contacts = [];

        foreach (Site::query()->whereKey($siteIds)->get(['id', 'meta']) as $site) {
            $contacts[(int) $site->id] = PrivacyOverdueRecipients::parse(data_get($site->meta, PrivacyOverdueRecipients::SITE_META_KEY));
        }

        return $contacts;
    }
}
