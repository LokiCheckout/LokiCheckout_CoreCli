<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Test\Integration;

use PHPUnit\Framework\TestCase;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsEnabled;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegistered;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegisteredForReal;

final class ModuleTest extends TestCase
{
    use AssertModuleIsRegistered;
    use AssertModuleIsRegisteredForReal;
    use AssertModuleIsEnabled;

    public function testIfModuleIsEnabled(): void
    {
        foreach (['LokiCheckout_Core', 'LokiCheckout_CoreCli'] as $moduleName) {
            $this->assertModuleIsRegistered($moduleName);
            $this->assertModuleIsRegisteredForReal($moduleName);
            $this->assertModuleIsEnabled($moduleName);
        }
    }
}
