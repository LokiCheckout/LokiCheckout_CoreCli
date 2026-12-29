<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Test\Unit\Console\Command;

use LokiCheckout\Core\Config\LokiCheckoutModules;
use LokiCheckout\CoreCli\Console\Command\DumpModulesCommand;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Phrase;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class DumpModulesCommandTest extends TestCase
{
    private WriteInterface&MockObject $directoryWrite;
    private array $writes = [];
    private array $renames = [];
    private array $realPaths = [];

    protected function setUp(): void
    {
        $this->writes = [];
        $this->renames = [];
        $this->realPaths = [];
        $this->directoryWrite = $this->createMock(WriteInterface::class);
    }

    public function testRelativePathOnlyStripsRootPrefix(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www', [
            'LokiCheckout_Foo' => '/var/www/vendor/loki-checkout/foo',
            'LokiCheckout_Bar' => '/data/var/www/x/LokiCheckout_Bar',
        ]);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $paths = array_column($this->getWrittenData(), 'path', 'name');
        $this->assertSame('vendor/loki-checkout/foo', $paths['LokiCheckout_Foo']);
        $this->assertSame('/data/var/www/x/LokiCheckout_Bar', $paths['LokiCheckout_Bar']);
    }

    public function testRootWithTrailingSlash(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www/', ['LokiCheckout_Foo' => '/var/www/app/code/LokiCheckout/Foo']);

        $tester->execute([]);
        $this->assertSame('app/code/LokiCheckout/Foo', $this->getWrittenData()[0]['path']);
    }

    public function testSymlinkedRootIsResolvedBeforeComparing(): void
    {
        $this->expectSuccessfulWrite();
        $this->realPaths = [
            '/var/www' => '/srv/magento',
            '/srv/magento/vendor/foo' => '/srv/magento/vendor/foo',
            '/var/www/vendor/bar' => '/srv/magento/vendor/bar',
        ];
        $tester = $this->createTester('/var/www', [
            'LokiCheckout_Foo' => '/srv/magento/vendor/foo',
            'LokiCheckout_Bar' => '/var/www/vendor/bar',
        ]);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $paths = array_column($this->getWrittenData(), 'path', 'name');
        $this->assertSame('vendor/foo', $paths['LokiCheckout_Foo']);
        $this->assertSame('vendor/bar', $paths['LokiCheckout_Bar']);
    }

    public function testSymlinkedModuleOutsideRootIsResolvedToAbsolutePath(): void
    {
        $this->expectSuccessfulWrite();
        $this->realPaths = ['/var/www/app/code/LokiCheckout/Foo' => '/data/git/LokiCheckout_Foo'];
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => '/var/www/app/code/LokiCheckout/Foo']);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertSame('/data/git/LokiCheckout_Foo', $this->getWrittenData()[0]['path']);
    }

    public function testSiblingDirectoryWithRootPrefixStaysAbsolute(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => '/var/www2/vendor/foo']);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertSame('/var/www2/vendor/foo', $this->getWrittenData()[0]['path']);
    }

    public function testWriteGoesThroughTempFileAndRename(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertCount(1, $this->writes);
        $tmpFile = array_key_first($this->writes);
        $this->assertMatchesRegularExpression('#^etc/loki-checkout\.json\.[a-f0-9]+\.tmp$#', $tmpFile);
        $this->assertSame([[$tmpFile, 'etc/loki-checkout.json']], $this->renames);
        $this->assertSame(
            [['name' => 'LokiCheckout_Foo', 'enabled' => 1, 'path' => 'vendor/foo']],
            json_decode($this->writes[$tmpFile], true)
        );
        $this->assertStringNotContainsString('\/', $this->writes[$tmpFile]);
    }

    public function testInvalidUtf8PathFailsWithoutWriting(): void
    {
        $this->directoryWrite->expects($this->never())->method('writeFile');
        $this->directoryWrite->expects($this->never())->method('renameFile');
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => "/opt/\xB1foo"]);

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Unable to encode', $tester->getDisplay());
    }

    public function testFilesystemExceptionReturnsFailureAndCleansTempFile(): void
    {
        $this->directoryWrite->method('writeFile')->willReturn(10);
        $this->directoryWrite->method('changePermissions')->willReturn(true);
        $this->directoryWrite->method('renameFile')
            ->willThrowException(new FileSystemException(new Phrase('Rename failed')));
        $this->directoryWrite->expects($this->once())->method('delete')
            ->with($this->matchesRegularExpression('#^etc/loki-checkout\.json\.[a-f0-9]+\.tmp$#'));
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $previousUmask = umask(0077);
        try {
            $this->assertSame(Command::FAILURE, $tester->execute([]));
            $this->assertSame(0077, umask());
            $this->assertStringContainsString('Rename failed', $tester->getDisplay());
        } finally {
            umask($previousUmask);
        }
    }

    public function testExceptionMessageIsEscapedInOutput(): void
    {
        $this->directoryWrite->method('writeFile')
            ->willThrowException(new FileSystemException(new Phrase('<info>Write failed</info>')));
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('<info>Write failed</info>', $tester->getDisplay());
    }

    public function testOutputsSummary(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www', [
            'LokiCheckout_Foo' => '/var/www/vendor/foo',
            'LokiCheckout_Bar' => '/var/www/vendor/bar',
        ]);

        $tester->execute([]);
        $this->assertStringContainsString('Dumped 2 modules to app/etc/loki-checkout.json', $tester->getDisplay());
    }

    public function testConfigureDefinesNameAndDescription(): void
    {
        $command = $this->createCommand('/var/www', []);

        $this->assertSame('loki-checkout:modules:dump', $command->getName());
        $this->assertNotSame('', $command->getDescription());
    }

    public function testOnlyActiveModulesAreDumped(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www', [
            'LokiCheckout_Foo' => '/var/www/vendor/foo',
            'LokiCheckout_Bar' => '/var/www/vendor/bar',
        ]);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertSame(['LokiCheckout_Foo', 'LokiCheckout_Bar'], array_column($this->getWrittenData(), 'name'));
    }

    public function testUnregisteredModuleGetsEmptyPath(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => null]);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertSame('', $this->getWrittenData()[0]['path']);
    }

    public function testEmptyModuleListWritesEmptyArray(): void
    {
        $this->expectSuccessfulWrite();
        $tester = $this->createTester('/var/www', []);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertSame([], $this->getWrittenData());
        $this->assertStringContainsString('Dumped 0 modules', $tester->getDisplay());
    }

    public function testWriteFileExceptionReturnsFailureAndDeletesTempFile(): void
    {
        $this->directoryWrite->method('writeFile')
            ->willThrowException(new FileSystemException(new Phrase('Write failed')));
        $this->directoryWrite->expects($this->never())->method('renameFile');
        $this->directoryWrite->expects($this->once())->method('delete')
            ->with($this->matchesRegularExpression('#^etc/loki-checkout\.json\.[a-f0-9]+\.tmp$#'));
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Write failed', $tester->getDisplay());
    }

    public function testPermissionFailurePreventsReplacingDumpAndCleansTemporaryFile(): void
    {
        $temporaryFile = '';
        $this->directoryWrite->expects($this->once())->method('writeFile')
            ->willReturnCallback(static function (string $path, string $content) use (&$temporaryFile): int {
                $temporaryFile = $path;
                return strlen($content);
            });
        $this->directoryWrite->method('changePermissions')
            ->willReturnCallback(function (string $path) use (&$temporaryFile): never {
                $this->assertNotSame('', $temporaryFile);
                $this->assertSame($temporaryFile, $path);
                throw new FileSystemException(new Phrase('Permission change failed'));
            });
        $this->directoryWrite->expects($this->never())->method('renameFile');
        $this->directoryWrite->expects($this->once())->method('delete')
            ->with($this->matchesRegularExpression('#^etc/loki-checkout\.json\.[a-f0-9]+\.tmp$#'));
        $tester = $this->createTester('/var/www', ['LokiCheckout_Foo' => '/var/www/vendor/foo']);

        $previousUmask = umask(0002);
        try {
            $this->assertSame(Command::FAILURE, $tester->execute([]));
            $this->assertSame(0002, umask());
            $this->assertStringContainsString('Permission change failed', $tester->getDisplay());
            $this->assertStringNotContainsString('Dumped', $tester->getDisplay());
        } finally {
            umask($previousUmask);
        }
    }

    private function expectSuccessfulWrite(): void
    {
        $this->directoryWrite->method('changePermissions')->willReturn(true);
        $this->directoryWrite->expects($this->once())->method('writeFile')->willReturnCallback(function (string $path, string $content) {
            $this->writes[$path] = $content;
            return strlen($content);
        });
        $this->directoryWrite->expects($this->once())->method('renameFile')->willReturnCallback(function (string $path, string $newPath) {
            $this->renames[] = [$path, $newPath];
            return true;
        });
    }

    private function getWrittenData(): array
    {
        $this->assertCount(1, $this->writes);
        return json_decode((string)reset($this->writes), true, 512, JSON_THROW_ON_ERROR);
    }

    private function createTester(string $root, array $modulePaths): CommandTester
    {
        return new CommandTester($this->createCommand($root, $modulePaths));
    }

    private function createCommand(string $root, array $modulePaths): DumpModulesCommand
    {
        $lokiCheckoutModules = $this->createMock(LokiCheckoutModules::class);
        $lokiCheckoutModules->method('getActiveModules')->willReturn(array_keys($modulePaths));
        $lokiCheckoutModules->expects($this->never())->method('getModules');

        $componentRegistrar = $this->createStub(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name) => $modulePaths[$name] ?? null
        );

        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturn(true);

        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($this->directoryWrite);

        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($root);

        $fileDriver = $this->createStub(FileDriver::class);
        $fileDriver->method('getRealPath')->willReturnCallback(
            fn (string $path) => $this->realPaths[$path] ?? false
        );

        return new DumpModulesCommand(
            $lokiCheckoutModules,
            $componentRegistrar,
            $moduleManager,
            $filesystem,
            $directoryList,
            $fileDriver
        );
    }
}
