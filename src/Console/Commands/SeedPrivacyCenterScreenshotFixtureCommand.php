<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Console\Commands;

use Capell\PrivacyCenter\Actions\SeedPrivacyCenterScreenshotFixtureAction;
use Illuminate\Console\Command;
use Throwable;

final class SeedPrivacyCenterScreenshotFixtureCommand extends Command
{
    protected $signature = 'capell:privacy-center-screenshot-fixture {--force : Confirm an intentional disposable screenshot seed}';

    protected $description = 'Seed Privacy Centre record state for an explicit disposable screenshot run';

    public function handle(): int
    {
        if (! $this->option('force')) {
            $this->error('Refusing to seed screenshot fixtures without --force.');

            return self::FAILURE;
        }

        try {
            SeedPrivacyCenterScreenshotFixtureAction::run();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Privacy Centre screenshot fixture initialised.');

        return self::SUCCESS;
    }
}
