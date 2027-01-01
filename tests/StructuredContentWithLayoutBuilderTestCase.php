<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Tests;

use Capell\Core\Facades\CapellCore;
use Capell\LayoutBuilder\Tests\LayoutBuilderTestCase;
use Capell\StructuredContentLibrary\Providers\StructuredContentLibraryServiceProvider;
use Illuminate\Foundation\Application;
use Override;

/** A site with Layout Builder and the Foundation theme, as most sites have. */
abstract class StructuredContentWithLayoutBuilderTestCase extends LayoutBuilderTestCase
{
    /**
     * @param  Application  $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), StructuredContentLibraryServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        CapellCore::forcePackageInstalled(StructuredContentLibraryServiceProvider::$packageName);
    }
}
