<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Test\Integration\Console\Command;

use LokiCheckout\CoreCli\Console\Command\ListModulesCommand;
use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\GetObjectManager;

final class ListModulesCommandTest extends TestCase
{
    use GetObjectManager;

    public function testJsonFormatListsModules(): void
    {
        $tester = new CommandTester($this->om()->create(ListModulesCommand::class));

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $modules = array_column(json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR), null, 'name');
        $this->assertArrayHasKey('LokiCheckout_CoreCli', $modules);
        $this->assertSame(1, $modules['LokiCheckout_CoreCli']['enabled']);
    }

    public function testTableFormatRendersRealModules(): void
    {
        $tester = new CommandTester($this->om()->create(ListModulesCommand::class));
        $path = $this->om()->get(ComponentRegistrar::class)->getPath(ComponentRegistrar::MODULE, 'LokiCheckout_CoreCli');

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertMatchesRegularExpression('/LokiCheckout_CoreCli\s*\|\s*Enabled\s*\|/', $tester->getDisplay());
        $this->assertStringContainsString((string)$path, $tester->getDisplay());
    }

    public function testJsonPathsMatchComponentRegistrar(): void
    {
        $tester = new CommandTester($this->om()->create(ListModulesCommand::class));
        $componentRegistrar = $this->om()->get(ComponentRegistrar::class);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        foreach (json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR) as $module) {
            $this->assertSame(
                (string)$componentRegistrar->getPath(ComponentRegistrar::MODULE, $module['name']),
                $module['path']
            );
            $this->assertStringStartsWith('/', $module['path']);
        }
    }

    public function testUnknownFormatIsRejected(): void
    {
        $tester = new CommandTester($this->om()->create(ListModulesCommand::class));

        $this->assertSame(Command::INVALID, $tester->execute(['--format' => 'xml']));
    }
}
