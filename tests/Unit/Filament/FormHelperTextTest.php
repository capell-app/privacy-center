<?php

declare(strict_types=1);

use Capell\Admin\Testing\Filament\ReadsRawSchemaComponents;
use Capell\PrivacyCenter\Filament\Resources\ConsentPolicies\ConsentPolicyResource;
use Capell\PrivacyCenter\Filament\Resources\ConsentRecords\ConsentRecordResource;
use Capell\PrivacyCenter\Filament\Resources\PolicyAcceptances\PolicyAcceptanceResource;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\RetentionRuleResource;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Capell\Tests\Support\SchemaStateHarness;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Translation\Translator;
use PHPUnit\Framework\Assert;

uses(PrivacyCenterTestCase::class);

it('exposes translated helpers for the listed form fields', function (Closure $buildSchema, array $expected): void {
    $translator = resolve(Translator::class);
    $lines = [];

    foreach ($expected as $key) {
        $translationKey = 'capell-privacy-center::helpers.' . $key;
        $translation = $translator->get($translationKey, locale: 'en');
        Assert::assertIsString($translation);
        Assert::assertNotSame($translationKey, $translation);
        Assert::assertNotSame('', trim($translation));
        $lines['helpers.' . $key] = 'Translated guidance: ' . $key;
    }

    $translator->addLines($lines, 'helper-test', 'capell-privacy-center');
    $originalLocale = $translator->getLocale();
    $translator->setLocale('helper-test');

    try {
        $schema = $buildSchema(Schema::make(new SchemaStateHarness));
        $fields = flattenPrivacyCenterHelperFields($schema->getComponents(withHidden: true));

        foreach ($expected as $name => $key) {
            $matchingFields = array_filter($fields, static fn (Field $field): bool => $field->getName() === $name);
            Assert::assertNotEmpty($matchingFields, "Missing field [{$name}].");

            foreach ($matchingFields as $field) {
                // Mount nested repeater fields without requiring a saved repeater item.
                Schema::make(new SchemaStateHarness)->components([$field])->getComponents(withHidden: true);
                $helpers = $field->getChildSchema('below_content')?->getComponents(withHidden: true) ?? [];
                Assert::assertCount(1, $helpers, "Missing helper for [{$name}].");
                Assert::assertInstanceOf(Text::class, $helpers[0]);
                Assert::assertSame('Translated guidance: ' . $key, $helpers[0]->getContent());
            }
        }
    } finally {
        $translator->setLocale($originalLocale);
    }
})->with([
    'Rejection reason' => [
        static fn (Schema $schema): Schema => PrivacyRequestResource::rejectAction()->getSchema($schema) ?? throw new RuntimeException('Missing rejection schema.'),
        ['reason' => 'PrivacyRequestResource.reason'],
    ],
    'ConsentPolicyResource' => [
        static fn (Schema $schema): Schema => ConsentPolicyResource::form($schema),
        [
            'site_id' => 'ConsentPolicyResource.site_id',
            'metadata' => 'ConsentPolicyResource.metadata',
            'key' => 'ConsentPolicyResource.key',
            'version' => 'ConsentPolicyResource.version',
            'type' => 'ConsentPolicyResource.type',
            'content_hash' => 'ConsentPolicyResource.content_hash',
            'effective_at' => 'ConsentPolicyResource.effective_at',
            'published_at' => 'ConsentPolicyResource.published_at',
            'retired_at' => 'ConsentPolicyResource.retired_at',
        ],
    ],
    'ConsentRecordResource' => [
        static fn (Schema $schema): Schema => ConsentRecordResource::form($schema),
        [
            'site_id' => 'ConsentRecordResource.site_id',
            'subject_type' => 'ConsentRecordResource.subject_type',
            'subject_id' => 'ConsentRecordResource.subject_id',
            'policy_version' => 'ConsentRecordResource.policy_version',
            'category' => 'ConsentRecordResource.category',
            'decision' => 'ConsentRecordResource.decision',
            'jurisdiction' => 'ConsentRecordResource.jurisdiction',
            'metadata' => 'ConsentRecordResource.metadata',
        ],
    ],
    'PolicyAcceptanceResource' => [
        static fn (Schema $schema): Schema => PolicyAcceptanceResource::form($schema),
        [
            'site_id' => 'PolicyAcceptanceResource.site_id',
            'subject_type' => 'PolicyAcceptanceResource.subject_type',
            'subject_id' => 'PolicyAcceptanceResource.subject_id',
            'policy_type' => 'PolicyAcceptanceResource.policy_type',
            'policy_key' => 'PolicyAcceptanceResource.policy_key',
            'policy_version' => 'PolicyAcceptanceResource.policy_version',
            'context' => 'PolicyAcceptanceResource.context',
            'metadata' => 'PolicyAcceptanceResource.metadata',
        ],
    ],
    'RetentionRuleResource' => [
        static fn (Schema $schema): Schema => RetentionRuleResource::form($schema),
        [
            'site_id' => 'RetentionRuleResource.site_id',
            'metadata' => 'RetentionRuleResource.metadata',
            'data_domain' => 'RetentionRuleResource.data_domain',
            'record_type' => 'RetentionRuleResource.record_type',
            'retention_days' => 'RetentionRuleResource.retention_days',
            'action' => 'RetentionRuleResource.action',
            'legal_basis' => 'RetentionRuleResource.legal_basis',
            'is_active' => 'RetentionRuleResource.is_active',
        ],
    ],
    'PrivacyRequestResource' => [
        static fn (Schema $schema): Schema => PrivacyRequestResource::form($schema),
        [
            'email_hash' => 'PrivacyRequestResource.email_hash',
            'due_at' => 'PrivacyRequestResource.due_at',
            'workflow_payload' => 'PrivacyRequestResource.workflow_payload',
            'metadata' => 'PrivacyRequestResource.metadata',
        ],
    ],
]);

/**
 * @param  array<array-key, mixed>  $components
 * @return list<Field>
 */
function flattenPrivacyCenterHelperFields(array $components): array
{
    $fields = [];

    foreach ($components as $component) {
        if (! $component instanceof Component) {
            continue;
        }

        if ($component instanceof Field) {
            $fields[] = $component;
        }

        array_push($fields, ...flattenPrivacyCenterHelperFields(ReadsRawSchemaComponents::childComponents($component)));
    }

    return $fields;
}
