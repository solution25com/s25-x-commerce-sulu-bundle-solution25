<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Command;

use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\Tool\ToolContextFactory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'x-commerce:heartbeat',
    description: 'Check the connection to X-Commerce: shop key and allowed domain.'
)]
final class HeartbeatCommand extends Command
{
    public function __construct(
        private readonly XCommerceClient $client,
        private readonly ToolContextFactory $contexts,
        private readonly ?SettingsStore $settings = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'webspace',
                'w',
                InputOption::VALUE_REQUIRED,
                'Webspace key; leave out for all enabled webspaces'
            )
            ->addOption(
                'url',
                'u',
                InputOption::VALUE_REQUIRED,
                'The site\'s address, e.g. https://www.example.com (default: the webspace URL)'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $webspaces = null !== $input->getOption('webspace')
            ? [$input->getOption('webspace')]
            : array_map(static fn ($webspace): string => $webspace->getKey(), $this->contexts->enabledWebspaces());

        $failed = false;
        foreach ($webspaces as $webspace) {
            $result = $this->client->heartbeat($webspace, $input->getOption('url'));
            $failed = $failed || !$result->isConnected();
            $io->definitionList(
                ['Webspace' => $webspace],
                [
                    'Result' => ($result->isConnected() ? '<info>' : '<error>')
                        . $result->status
                        . ($result->isConnected() ? '</info>' : '</error>')
                        . ' ' . $result->message,
                ],
                ['Called' => $result->url ?? '-'],
                ['Origin' => $result->origin ?? '-'],
            );
            $secret = $this->settings?->pluginSecret($webspace);
            if (null !== $secret && $result->isConnected()) {
                $connect = $this->client->connect($webspace, $secret);
                $failed = $failed || 'connected' !== $connect['status'];
                $io->definitionList(['Tools' => $connect['status'] . ' ' . $connect['message']]);
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
