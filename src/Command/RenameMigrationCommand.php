<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'x-commerce:rename-migration',
    description: 'Move the recorded bundle migration from the old Solution25 namespace to Solu1.'
)]
final class RenameMigrationCommand extends Command
{
    public const OLD = 'Solution25\XCommerceSulu\Migrations\Version20261208000000';
    public const NEW = 'Solu1\XCommerceSulu\Migrations\Version20261208000000';

    public function __construct(private readonly ?Connection $connection)
    {
        parent::__construct();
    }

    public static function rename(Connection $connection, string $table): string
    {
        if (!$connection->createSchemaManager()->tablesExist([$table])) {
            return 'no_table';
        }
        $quoted = $connection->quoteIdentifier($table);
        $has = static fn (string $version): bool => false !== $connection->fetchOne(
            "SELECT 1 FROM $quoted WHERE version = ?",
            [$version],
        );

        if (!$has(self::OLD)) {
            return 'nothing';
        }
        if ($has(self::NEW)) {
            $connection->executeStatement("DELETE FROM $quoted WHERE version = ?", [self::OLD]);

            return 'removed';
        }
        $connection->executeStatement("UPDATE $quoted SET version = ? WHERE version = ?", [self::NEW, self::OLD]);

        return 'renamed';
    }

    protected function configure(): void
    {
        $this->addOption(
            'table',
            null,
            InputOption::VALUE_REQUIRED,
            'Doctrine Migrations version table',
            'doctrine_migration_versions'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (null === $this->connection) {
            $output->writeln('<error>No database connection.</error>');

            return Command::FAILURE;
        }

        $result = self::rename($this->connection, (string) $input->getOption('table'));
        $output->writeln(match ($result) {
            'no_table' => 'The migration table does not exist; nothing to do.',
            'nothing' => 'No migration recorded under the old name; nothing to do.',
            'removed' => 'The new name was already recorded; removed the old entry.',
            default => 'Renamed the recorded migration to ' . self::NEW . '.',
        });

        return Command::SUCCESS;
    }
}
