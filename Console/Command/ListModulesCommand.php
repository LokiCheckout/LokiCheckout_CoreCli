<?php declare(strict_types=1);

namespace LokiCheckout\CoreCli\Console\Command;

use JsonException;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Module\Manager as ModuleManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use LokiCheckout\Core\Config\LokiCheckoutModules;

class ListModulesCommand extends Command
{
    public function __construct(
        private readonly LokiCheckoutModules $lokiCheckoutModules,
        private readonly ComponentRegistrar $componentRegistrar,
        private readonly ModuleManager $moduleManager,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('loki-checkout:modules:list');
        $this->setDescription('Show a listing of all registered Loki Checkout modules.');
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, 'Format (table or json)', 'table');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $format = (string)$input->getOption('format');

        if ($format === 'json') {
            return $this->renderJson($output);
        }

        if ($format === 'table') {
            $this->renderTable($output);
            return Command::SUCCESS;
        }

        $output->writeln(
            '<error>Invalid format "'.OutputFormatter::escape($format).'", use "table" or "json"</error>'
        );

        return Command::INVALID;
    }

    private function renderTable(OutputInterface $output): void
    {
        $table = new Table($output);
        $table->setHeaders(['Module', 'Status', 'Path']);

        foreach ($this->lokiCheckoutModules->getModules() as $module) {
            $table->addRow([
                $module,
                $this->moduleManager->isEnabled($module) ? 'Enabled' : 'Disabled',
                OutputFormatter::escape($this->getPath($module)),
            ]);
        }

        $table->render();
    }

    private function renderJson(OutputInterface $output): int
    {
        $data = [];
        foreach ($this->lokiCheckoutModules->getModules() as $module) {
            $data[] = [
                'name' => $module,
                'enabled' => (int)$this->moduleManager->isEnabled($module),
                'path' => $this->getPath($module),
            ];
        }

        try {
            $json = json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $output->writeln($json, OutputInterface::OUTPUT_RAW);
        } catch (JsonException $exception) {
            $output->writeln(
                '<error>Unable to encode module listing: '.OutputFormatter::escape($exception->getMessage()).'</error>'
            );
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function getPath(string $moduleName): string
    {
        return (string)$this->componentRegistrar->getPath(ComponentRegistrar::MODULE, $moduleName);
    }
}
