<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Command;

use Solu1\XCommerceSulu\Tool\ToolContextFactory;
use Solu1\XCommerceSulu\Tool\ToolException;
use Solu1\XCommerceSulu\Tool\ToolRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'x-commerce:tool', description: 'List the assistant tools of this site, or call one.')]
final class ToolCommand extends Command
{
    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly ToolContextFactory $contexts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('tool', InputArgument::OPTIONAL, 'Tool name; leave out to list all tools')
            ->addArgument('arguments', InputArgument::OPTIONAL, 'Arguments as JSON, e.g. \'{"query":"backup"}\'', '{}')
            ->addOption('webspace', 'w', InputOption::VALUE_REQUIRED, 'Webspace key')
            ->addOption('locale', 'l', InputOption::VALUE_REQUIRED, 'Locale')
            ->setHelp(<<<'HELP'
                <info>bin/console x-commerce:tool</info>                                       list the tools
                <info>bin/console x-commerce:tool content_search '{"query":"backup"}' -w example</info>
                <info>bin/console x-commerce:tool page_read '{"url":"/kontakt"}' -w example -l de</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = $input->getArgument('tool');

        if (null === $name) {
            $io->table(['Tool', 'Reads only', 'What it does'], array_map(
                static fn (array $tool): array => [
                    $tool['name'],
                    $tool['annotations']['readOnlyHint'] ? 'yes' : 'no',
                    wordwrap($tool['description'], 70),
                ],
                $this->tools->describe(),
            ));

            return Command::SUCCESS;
        }

        $arguments = json_decode((string) $input->getArgument('arguments'), true);
        if (!\is_array($arguments)) {
            $io->error('The arguments must be a JSON object.');

            return Command::INVALID;
        }

        try {
            $context = $this->contexts->create(
                $input->getOption('webspace'),
                $input->getOption('locale'),
                null,
                'console'
            );
            $result = $this->tools->call($name, $arguments, $context);
        } catch (ToolException $e) {
            $io->error(\sprintf('%s: %s', $e->reason, $e->getMessage()));

            return Command::FAILURE;
        }

        $output->writeln((string) json_encode(
            $result,
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES
        ));

        return Command::SUCCESS;
    }
}
