<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Test\Unit\Console\Command;

use LokiCheckout\Core\Config\LokiCheckoutModules;
use LokiCheckout\CoreCli\Console\Command\ListModulesCommand;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Module\Manager as ModuleManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class ListModulesCommandTest extends TestCase
{
    public function testTableListsModules(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => '/var/www/vendor/foo', 'LokiCheckout_Bar' => '/opt/bar']);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        $this->assertMatchesRegularExpression('/LokiCheckout_Foo\s*\|\s*Enabled\s*\|\s*\/var\/www\/vendor\/foo/', $display);
        $this->assertMatchesRegularExpression('/LokiCheckout_Bar\s*\|\s*Disabled\s*\|\s*\/opt\/bar/', $display);
    }

    public function testJsonHasUnescapedSlashes(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $display = $tester->getDisplay();
        $this->assertStringContainsString('"/var/www/vendor/foo"', $display);
        $this->assertSame(
            [['name' => 'LokiCheckout_Foo', 'enabled' => 1, 'path' => '/var/www/vendor/foo']],
            json_decode($display, true)
        );
    }

    public function testUnknownFormatReturnsInvalid(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->assertSame(Command::INVALID, $tester->execute(['--format' => 'xml']));
        $this->assertStringContainsString('Invalid format "xml"', $tester->getDisplay());
    }

    public function testUnknownFormatIsEscapedInOutput(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->assertSame(Command::INVALID, $tester->execute(['--format' => '</error><info>x</info>']));
        $this->assertStringContainsString('Invalid format "</error><info>x</info>"', $tester->getDisplay());
    }

    public function testFormatWithoutValueIsRejected(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->expectException(ExceptionInterface::class);
        $this->expectExceptionMessage('"--format" option requires a value');
        $tester->execute(['--format' => null]);
    }

    public function testInvalidUtf8JsonReturnsFailure(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => "/opt/\xB1foo"]);

        $this->assertSame(Command::FAILURE, $tester->execute(['--format' => 'json']));
        $this->assertStringContainsString('Unable to encode', $tester->getDisplay());
    }

    public function testConfigureDefinesNameDescriptionAndFormatDefault(): void
    {
        $command = $this->createCommand([]);

        $this->assertSame('loki-checkout:modules:list', $command->getName());
        $this->assertNotSame('', $command->getDescription());
        $this->assertSame('table', $command->getDefinition()->getOption('format')->getDefault());
    }

    public function testExplicitTableFormat(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'table']));
        $this->assertMatchesRegularExpression('/Module\s*\|\s*Status\s*\|\s*Path/', $tester->getDisplay());
        $this->assertStringContainsString('LokiCheckout_Foo', $tester->getDisplay());
    }

    public function testJsonReportsDisabledModuleAsZero(): void
    {
        $tester = $this->createTester(['LokiCheckout_Bar' => '/opt/bar']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $this->assertSame(0, json_decode($tester->getDisplay(), true)[0]['enabled']);
    }

    public function testUnregisteredModulePathIsEmptyString(): void
    {
        $tester = $this->createTester(['LokiCheckout_Foo' => null]);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $this->assertSame('', json_decode($tester->getDisplay(), true)[0]['path']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'table']));
        $this->assertMatchesRegularExpression('/LokiCheckout_Foo\s*\|\s*Enabled\s*\|\s*\|/', $tester->getDisplay());
    }

    public function testEmptyModuleListOutputsEmptyJsonArray(): void
    {
        $tester = $this->createTester([]);

        $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $this->assertSame('[]', trim($tester->getDisplay(), " \f\n\r\t\v\x00"));
    }

    private function createTester(array $modulePaths): CommandTester
    {
        return new CommandTester($this->createCommand($modulePaths));
    }

    private function createCommand(array $modulePaths): ListModulesCommand
    {
        $lokiCheckoutModules = $this->createStub(LokiCheckoutModules::class);
        $lokiCheckoutModules->method('getModules')->willReturn(array_keys($modulePaths));

        $componentRegistrar = $this->createStub(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name) => $modulePaths[$name] ?? null
        );

        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturnCallback(
            fn (string $name) => $name !== 'LokiCheckout_Bar'
        );

        return new ListModulesCommand($lokiCheckoutModules, $componentRegistrar, $moduleManager);
    }
}
