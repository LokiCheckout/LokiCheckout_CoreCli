<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Console\Command;

use Magento\Framework\App\Filesystem\DirectoryList;
use JsonException;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Phrase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use LokiCheckout\Core\Config\LokiCheckoutModules;

class DumpModulesCommand extends Command
{
    private const FILE = 'etc/loki-checkout.json';
    private const FILE_MODE = 0644;

    public function __construct(
        private readonly LokiCheckoutModules $lokiCheckoutModules,
        private readonly ComponentRegistrar $componentRegistrar,
        private readonly ModuleManager $moduleManager,
        private readonly Filesystem $filesystem,
        private readonly DirectoryList $directoryList,
        private readonly FileDriver $fileDriver,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('loki-checkout:modules:dump');
        $this->setDescription('Dump all registered Loki Checkout modules to app/etc/loki-checkout.json.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $data = [];
        foreach ($this->lokiCheckoutModules->getActiveModules() as $module) {
            $data[] = [
                'name' => $module,
                'enabled' => (int)$this->moduleManager->isEnabled($module),
                'path' => $this->getRelativePath($module),
            ];
        }

        try {
            $json = json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $output->writeln(
                '<error>Unable to encode module listing: '.OutputFormatter::escape($exception->getMessage()).'</error>'
            );
            return Command::FAILURE;
        }

        $directoryWrite = $this->filesystem->getDirectoryWrite(DirectoryList::APP);
        $tmpFile = self::FILE.'.'.bin2hex(random_bytes(6)).'.tmp';

        $previousUmask = umask(0777 & ~self::FILE_MODE);
        try {
            $directoryWrite->writeFile($tmpFile, $json);
            if (!$directoryWrite->changePermissions($tmpFile, self::FILE_MODE)) {
                throw new FileSystemException(new Phrase('Unable to set permissions on the temporary dump file.'));
            }

            $directoryWrite->renameFile($tmpFile, self::FILE);
        } catch (FileSystemException $exception) {
            $this->deleteFile($directoryWrite, $tmpFile);
            $message = OutputFormatter::escape($exception->getMessage());
            $output->writeln('<error>Unable to write app/'.self::FILE.': '.$message.'</error>');
            return Command::FAILURE;
        } finally {
            umask($previousUmask);
        }

        $output->writeln(sprintf('Dumped %d modules to app/%s', count($data), self::FILE));

        return Command::SUCCESS;
    }

    private function deleteFile(WriteInterface $directoryWrite, string $file): void
    {
        try {
            $directoryWrite->delete($file);
        } catch (FileSystemException) {
            return;
        }
    }

    private function getRelativePath(string $moduleName): string
    {
        $modulePath = (string)$this->componentRegistrar->getPath(ComponentRegistrar::MODULE, $moduleName);
        if ($modulePath === '') {
            return '';
        }

        $modulePath = $this->normalizePath($modulePath);
        $root = $this->normalizePath($this->directoryList->getRoot()).'/';
        if (str_starts_with($modulePath, $root)) {
            return substr($modulePath, strlen($root));
        }

        return $modulePath;
    }

    private function normalizePath(string $path): string
    {
        $realPath = $this->fileDriver->getRealPath($path);
        if (is_string($realPath) && $realPath !== '') {
            $path = $realPath;
        }

        return rtrim($path, '/');
    }
}
