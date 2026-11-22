<?php

declare(strict_types=1);

use Capell\Core\Actions\Security\ResolveCspHashSourcesAction;
use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentRuntimeRenderHook;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;

uses(PrivacyCenterTestCase::class);

it('writes no executable inline script into cached pages, so a strict script-src needs no hash or nonce for it', function (): void {
    $html = (new ConsentRuntimeRenderHook)->render(new RenderHookContext(location: 'headOpen', item: null));

    preg_match_all('#<script(\s[^>]*)?>(.*?)</script>#s', $html, $scripts, PREG_SET_ORDER);
    $executable = array_values(array_filter(
        $scripts,
        static fn (array $script): bool => ! str_contains($script[1] ?? '', 'type="application/json"'),
    ));

    expect($html)->not->toContain('nonce')
        // The JSON config is data, which script-src never evaluates.
        ->and($scripts)->toHaveCount(2)
        // The runtime is one external same-origin script with no inline body, covered by script-src 'self'.
        ->and($executable)->toHaveCount(1)
        ->and($executable[0][2])->toBe('')
        ->and($executable[0][1])->toMatch('#\ssrc="/[^/]#')
        ->and($executable[0][1])->not->toContain('//')
        // So Privacy Center adds nothing to the hash registry.
        ->and(implode(' ', ResolveCspHashSourcesAction::run()->script))->not->toContain('privacy');
});
