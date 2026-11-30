<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Test\Integration\Console;

use LokiCheckout\CoreCli\Console\Command\DumpModulesCommand;
use LokiCheckout\CoreCli\Console\Command\ListModulesCommand;
use Magento\Framework\Console\CommandListInterface;
use PHPUnit\Framework\TestCase;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\GetObjectManager;

final class CommandListTest extends TestCase
{
    use GetObjectManager;

    public function testIfCommandsAreRegistered(): void
    {
        $commands = $this->om()->get(CommandListInterface::class)->getCommands();

        $this->assertInstanceOf(ListModulesCommand::class, $commands['loki-checkout-core-cli:modules:list']);
        $this->assertSame('loki-checkout:modules:list', $commands['loki-checkout-core-cli:modules:list']->getName());
        $this->assertInstanceOf(DumpModulesCommand::class, $commands['loki-checkout-core-cli:modules:dump']);
        $this->assertSame('loki-checkout:modules:dump', $commands['loki-checkout-core-cli:modules:dump']->getName());
    }
}
