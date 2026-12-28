<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Frontend\Actions\Performance\RecordExtensionRenderContributionAction;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Keeps the page being rendered out of every shared copy, and names Privacy Center as the reason. The banner and the
 * runtime are the same for every visitor, so a page that only carries those may be stored. A page may not be when:
 *
 * - code asked for this visitor's consent while the page rendered, so what it printed may follow their choice; or
 * - the cookie policy changes at a set time, because nothing is saved at that moment to clear a stored page, which
 *   would then keep taking consent under the old version.
 *
 * @method static void run(Request $request)
 */
final class KeepVisitorConsentOutOfStoredPagesAction
{
    use AsFake;
    use AsObject;

    private const string ATTRIBUTE = 'capell_privacy_center.kept_out_of_stored_pages';

    public function handle(Request $request): void
    {
        if ($request->attributes->get(self::ATTRIBUTE) === true || ! class_exists(RecordExtensionRenderContributionAction::class)) {
            return;
        }

        $request->attributes->set(self::ATTRIBUTE, true);

        RecordExtensionRenderContributionAction::run(
            packageName: PrivacyCenterServiceProvider::$packageName,
            surface: 'frontend',
            contributionType: 'visitor-consent',
            contributionClass: self::class,
            elapsedMilliseconds: 0,
            frontendRenderBudgetMs: 0,
            cacheTags: [],
            cacheable: false,
            sensitiveOutput: true,
            variesBy: ['subject'],
        );
    }
}
