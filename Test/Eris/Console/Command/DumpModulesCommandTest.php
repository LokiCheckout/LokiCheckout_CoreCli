<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Test\Eris\Console\Command;

use Eris\Generator;
use Eris\Generators;
use Eris\TestTrait;
use LokiCheckout\Core\Config\LokiCheckoutModules;
use LokiCheckout\CoreCli\Console\Command\DumpModulesCommand;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Manager as ModuleManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class DumpModulesCommandTest extends TestCase
{
    use TestTrait;

    private const FRAGMENTS = ['a', 'Z', '0', '-', '.', ' ', '"', "'", '\\', '<info>', '</>', '<', '>', 'é', '€', '{}'];

    public function testPathsInsideRootAreStoredRelative(): void
    {
        $this->forAll($this->segment(), $this->segment(), Generators::bool())
            ->then(function (string $root, string $module, bool $trailingSlash): void {
                $root = '/srv/'.$root;
                $path = $this->dumpPath($root.($trailingSlash ? '/' : ''), $root.'/vendor/'.$module);

                $this->assertSame('vendor/'.$module, $path);
            });
    }

    public function testPathsOutsideRootStayAbsolute(): void
    {
        $this->forAll($this->segment(), $this->segment(), $this->segment())
            ->then(function (string $root, string $suffix, string $module): void {
                $root = '/srv/'.$root;
                $modulePath = $root.$suffix.'/vendor/'.$module;

                $this->assertSame($modulePath, $this->dumpPath($root, $modulePath));
            });
    }

    public function testSymlinksAreResolvedBeforeMakingPathsRelative(): void
    {
        $this->forAll($this->segment(), $this->segment(), Generators::bool())
            ->then(function (string $root, string $module, bool $linkedRoot): void {
                $link = '/link/'.$root;
                $target = '/target/'.$root;
                $realPaths = [$link => $target, $link.'/'.$module => $target.'/'.$module];
                $modulePath = ($linkedRoot ? $target : $link).'/'.$module;

                $this->assertSame($module, $this->dumpPath($link, $modulePath, $realPaths));
            });
    }

    public function testDumpedJsonPreservesModuleOrderNamesAndPaths(): void
    {
        $this->forAll(Generators::choose(0, 4), Generators::vector(4, $this->segment()))
            ->then(function (int $count, array $segments): void {
                $modules = [];
                foreach (array_slice($segments, 0, $count) as $index => $segment) {
                    $modules['LokiCheckout_'.$index.$segment] = '/opt/'.$segment;
                }

                $expected = [];
                foreach ($modules as $name => $path) {
                    $expected[] = ['name' => $name, 'enabled' => 1, 'path' => $path];
                }

                $this->assertSame($expected, $this->dump('/var/www', $modules));
            });
    }

    public function testUmaskIsRestored(): void
    {
        $this->forAll(Generators::choose(0, 0777))
            ->then(function (int $umask): void {
                $original = umask($umask);
                try {
                    $this->dump('/var/www', []);
                    $this->assertSame($umask, umask());
                } finally {
                    umask($original);
                }
            });
    }

    private function segment(): Generator
    {
        return Generators::map(
            static fn (array $fragments): string => 'm'.implode('', $fragments),
            Generators::vector(4, Generators::elements(self::FRAGMENTS))
        );
    }

    private function dumpPath(string $root, string $modulePath, array $realPaths = []): string
    {
        return $this->dump($root, ['LokiCheckout_Foo' => $modulePath], $realPaths)[0]['path'];
    }

    private function dump(string $root, array $modulePaths, array $realPaths = []): array
    {
        $json = '';
        $directoryWrite = $this->createStub(WriteInterface::class);
        $directoryWrite->method('writeFile')->willReturnCallback(
            static function (string $path, string $content) use (&$json): int {
                $json = $content;
                return strlen($content);
            }
        );
        $directoryWrite->method('changePermissions')->willReturn(true);
        $directoryWrite->method('renameFile')->willReturn(true);

        $lokiCheckoutModules = $this->createStub(LokiCheckoutModules::class);
        $lokiCheckoutModules->method('getActiveModules')->willReturn(array_keys($modulePaths));

        $componentRegistrar = $this->createStub(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturnCallback(
            static fn (string $type, string $name) => $modulePaths[$name] ?? null
        );

        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturn(true);

        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directoryWrite);

        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($root);

        $fileDriver = $this->createStub(FileDriver::class);
        $fileDriver->method('getRealPath')->willReturnCallback(
            static fn (string $path) => $realPaths[$path] ?? false
        );

        $tester = new CommandTester(new DumpModulesCommand(
            $lokiCheckoutModules,
            $componentRegistrar,
            $moduleManager,
            $filesystem,
            $directoryList,
            $fileDriver
        ));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
