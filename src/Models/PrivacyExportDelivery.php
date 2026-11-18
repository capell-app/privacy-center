<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Models;

use Capell\Core\Support\TableName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Override;

/**
 * One download link for a fulfilled access or export request, and its delivery log.
 *
 * @property int $id
 * @property string $token
 * @property int $privacy_request_id
 * @property int|null $site_id
 * @property string|null $created_by_type
 * @property int|string|null $created_by_id
 * @property string $disk
 * @property string $path
 * @property CarbonImmutable $expires_at
 * @property int $max_downloads
 * @property int $download_count
 * @property CarbonImmutable|null $first_downloaded_at
 * @property CarbonImmutable|null $last_downloaded_at
 * @property string|null $last_download_ip_hash
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $purged_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PrivacyRequest $privacyRequest
 */
final class PrivacyExportDelivery extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'token',
        'privacy_request_id',
        'site_id',
        'created_by_type',
        'created_by_id',
        'disk',
        'path',
        'expires_at',
        'max_downloads',
        'download_count',
        'first_downloaded_at',
        'last_downloaded_at',
        'last_download_ip_hash',
        'revoked_at',
        'purged_at',
    ];

    /** @var list<string> */
    protected $hidden = ['disk', 'path', 'token', 'last_download_ip_hash'];

    #[Override]
    public function getTable(): string
    {
        $table = config('capell-privacy-center.tables.export_deliveries');

        return TableName::resolve(is_string($table) && $table !== '' ? $table : 'privacy_export_deliveries');
    }

    /** @return BelongsTo<PrivacyRequest, $this> */
    public function privacyRequest(): BelongsTo
    {
        return $this->belongsTo(PrivacyRequest::class);
    }

    /** @return MorphTo<Model, $this> */
    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function isUsable(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->revoked_at === null
            && $this->purged_at === null
            && $this->expires_at->isAfter($now)
            && $this->download_count < $this->max_downloads;
    }

    /** @param Builder<PrivacyExportDelivery> $query */
    public function scopeAwaitingPurge(Builder $query, CarbonImmutable $now): void
    {
        $query->whereNull('purged_at')->where(static fn (Builder $done): Builder => $done
            ->whereNotNull('revoked_at')
            ->orWhere('expires_at', '<=', $now)
            ->orWhereColumn('download_count', '>=', 'max_downloads'));
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'privacy_request_id' => 'integer',
            'site_id' => 'integer',
            'max_downloads' => 'integer',
            'download_count' => 'integer',
            'expires_at' => 'immutable_datetime',
            'first_downloaded_at' => 'immutable_datetime',
            'last_downloaded_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'purged_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
