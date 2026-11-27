<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Records on each privacy request that kept records (for example under legal hold) that those records have since
 * been erased, so the request's audit trail shows its erasure finished. A package announces the erasure with the
 * `capell.privacy.retained-records-erased` event; the request then gains `retained_erased.<package>.<reason>` with
 * the erased ids and `retained_erased_at.<package>.<reason>` once every kept record is gone.
 *
 * @method static int run(string $contributor, string $reason, list<int> $erasedIds)
 */
final class RecordRetainedRecordsErasedAction
{
    use AsFake;
    use AsObject;

    public const string EVENT = 'capell.privacy.retained-records-erased';

    public const string ERASED_PREFIX = 'retained_erased.';

    public const string ERASED_AT_PREFIX = 'retained_erased_at.';

    /**
     * @param  list<int>  $erasedIds
     * @return int how many requests were updated
     */
    public function handle(string $contributor, string $reason, array $erasedIds): int
    {
        $suffix = $contributor . '.' . $reason;
        $retainedKey = PrivacySubjectEraserRegistry::RETAINED_METADATA_PREFIX . $suffix;
        $erasedIds = array_map(intval(...), $erasedIds);
        $updated = 0;

        PrivacyRequest::query()->where('metadata', 'like', '%' . $retainedKey . '%')->select('id')->chunkById(100, function ($requests) use ($retainedKey, $suffix, $erasedIds, &$updated): void {
            foreach ($requests as $request) {
                $updated += DB::transaction(function () use ($request, $retainedKey, $suffix, $erasedIds): int {
                    $locked = PrivacyRequest::query()->whereKey($request->getKey())->lockForUpdate()->first();
                    $metadata = $locked instanceof PrivacyRequest && is_array($locked->metadata) ? $locked->metadata : [];
                    $retained = self::ids($metadata[$retainedKey] ?? null);
                    $newlyErased = array_values(array_intersect($retained, $erasedIds));

                    if (! $locked instanceof PrivacyRequest || $newlyErased === []) {
                        return 0;
                    }

                    $erased = array_values(array_unique([...self::ids($metadata[self::ERASED_PREFIX . $suffix] ?? null), ...$newlyErased]));
                    sort($erased);
                    $metadata[self::ERASED_PREFIX . $suffix] = implode(', ', $erased);

                    if (array_diff($retained, $erased) === []) {
                        $metadata[self::ERASED_AT_PREFIX . $suffix] = now()->toIso8601String();
                    }

                    $locked->forceFill(['metadata' => $metadata])->save();

                    return 1;
                });
            }
        });

        return $updated;
    }

    /** @return list<int> */
    private static function ids(mixed $list): array
    {
        if (! is_string($list) || trim($list) === '') {
            return [];
        }

        return array_values(array_map(intval(...), array_filter(array_map(trim(...), explode(',', $list)), is_numeric(...))));
    }
}
