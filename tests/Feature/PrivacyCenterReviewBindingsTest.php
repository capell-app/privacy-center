<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Capell\PrivacyCenter\Tests\Support\PrivacyCenterReviewBindings;
use Illuminate\Container\Container;

require_once __DIR__ . '/../autoload.php';

uses(PrivacyCenterTestCase::class);

it('binds every review contract an installed Privacy Center binds into a hand-built application', function (): void {
    $container = new Container;

    PrivacyCenterReviewBindings::bind($container);

    foreach (PrivacyCenterServiceProvider::REVIEW_CONTRACTS as $contract => $implementation) {
        expect($container->bound($contract))->toBeTrue()
            ->and($container->make($contract)::class)->toBe($implementation);
    }
});

it('lists every Core review contract Privacy Center implements', function (): void {
    $implemented = [];

    foreach (glob(dirname(__DIR__, 2) . '/src/Support/*.php') ?: [] as $path) {
        $class = 'Capell\\PrivacyCenter\\Support\\' . basename($path, '.php');

        foreach (class_exists($class) ? class_implements($class) : [] as $interface) {
            if (str_starts_with($interface, 'Capell\\Core\\Contracts\\Privacy\\PrivacyReview')) {
                $implemented[$interface] = $class;
            }
        }
    }

    ksort($implemented);
    $listed = PrivacyCenterServiceProvider::REVIEW_CONTRACTS;
    ksort($listed);

    expect($implemented)->not->toBeEmpty()->toBe($listed);
});
