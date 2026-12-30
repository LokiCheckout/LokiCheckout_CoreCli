<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Test\Eris\Console\Command;

use Eris\Generator;
use Eris\Generators;
use Eris\TestTrait;
use LokiCheckout\Core\Config\LokiCheckoutModules;
use LokiCheckout\CoreCli\Console\Command\ListModulesCommand;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Module\Manager as ModuleManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class ListModulesCommandTest extends TestCase
{
    use TestTrait;

    private const FRAGMENTS = ['a', 'Z', '0', '-', '.', ' ', '"', "'", '\\', '<info>', '</>', '<', '>', 'é', '€', '{}'];

    public function testJsonOutputPreservesModulesPathsAndStatus(): void
    {
        $this->forAll(Generators::choose(0, 4), Generators::vector(4, $this->segment()), Generators::bool())
            ->then(function (int $count, array $segments, bool $enabled): void {
                $modules = [];
                $expected = [];
                foreach (array_slice($segments, 0, $count) as $index => $segment) {
                    $name = 'LokiCheckout_'.$index;
                    $modules[$name] = '/opt/'.$segment;
                    $expected[] = ['name' => $name, 'enabled' => (int)$enabled, 'path' => '/opt/'.$segment];
                }

                $tester = $this->createTester($modules, $enabled);

                $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
                $this->assertSame($expected, json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR));
            });
    }

    public function testTableShowsPathsLiterally(): void
    {
        $this->forAll($this->segment())
            ->then(function (string $segment): void {
                $path = '/opt/'.$segment;
                $tester = $this->createTester(['LokiCheckout_Foo' => $path], true);

                $this->assertSame(Command::SUCCESS, $tester->execute(['--format' => 'table']));
                $this->assertStringContainsString('| '.$path, $tester->getDisplay());
            });
    }

    public function testUnknownFormatIsRejectedAndRepeatedLiterally(): void
    {
        $this->forAll($this->segment())
            ->then(function (string $format): void {
                $tester = $this->createTester([], true);

                $this->assertSame(Command::INVALID, $tester->execute(['--format' => $format]));
                $this->assertStringContainsString('"'.$format.'"', $tester->getDisplay());
            });
    }

    private function segment(): Generator
    {
        return Generators::map(
            static fn (array $fragments): string => 'm'.implode('', $fragments),
            Generators::vector(4, Generators::elements(self::FRAGMENTS))
        );
    }

    private function createTester(array $modulePaths, bool $enabled): CommandTester
    {
        $lokiCheckoutModules = $this->createStub(LokiCheckoutModules::class);
        $lokiCheckoutModules->method('getModules')->willReturn(array_keys($modulePaths));

        $componentRegistrar = $this->createStub(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturnCallback(
            static fn (string $type, string $name) => $modulePaths[$name] ?? null
        );

        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturn($enabled);

        return new CommandTester(
            new ListModulesCommand($lokiCheckoutModules, $componentRegistrar, $moduleManager)
        );
    }
}
