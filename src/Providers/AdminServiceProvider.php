<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Providers;

use Capell\Admin\Contracts\Extenders\SiteSchemaExtender;
use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\CapellAdminManager;
use Capell\Core\Support\Packages\RegistersInstalledRuntime;
use Capell\PrivacyCenter\Enums\ResourceEnum;
use Capell\PrivacyCenter\Filament\Clusters\PrivacyCenterCluster;
use Capell\PrivacyCenter\Filament\Extenders\PrivacyCenterSiteSchemaExtender;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Policies\ConsentPolicyPolicy;
use Capell\PrivacyCenter\Policies\ConsentRecordPolicy;
use Capell\PrivacyCenter\Policies\PolicyAcceptancePolicy;
use Capell\PrivacyCenter\Policies\PrivacyRequestPolicy;
use Capell\PrivacyCenter\Policies\RetentionRulePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Override;

final class AdminServiceProvider extends ServiceProvider
{
    use RegistersInstalledRuntime;

    #[Override]
    public function register(): void
    {
        $this->registerInstalledRuntime(PrivacyCenterServiceProvider::$packageName, 'admin');
    }

    protected function bootInstalledRuntime(): void
    {
        if (! $this->app->bound(CapellAdminManager::class)) {
            return;
        }

        Gate::policy(ConsentPolicy::class, ConsentPolicyPolicy::class);
        Gate::policy(ConsentRecord::class, ConsentRecordPolicy::class);
        Gate::policy(PolicyAcceptance::class, PolicyAcceptancePolicy::class);
        Gate::policy(PrivacyRequest::class, PrivacyRequestPolicy::class);
        Gate::policy(RetentionRule::class, RetentionRulePolicy::class);

        $this->app->tag([PrivacyCenterSiteSchemaExtender::class], SiteSchemaExtender::TAG);

        foreach (ResourceEnum::cases() as $resource) {
            CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::page(PrivacyCenterCluster::class));
            CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::resource(
                class: $resource->value,
                group: $resource->name,
            ));
        }
    }
}
