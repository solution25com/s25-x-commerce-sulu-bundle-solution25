<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Command\RenameMigrationCommand;

final class RenameMigrationCommandTest extends TestCase
{
    private const LOOKALIKES = [
        'Solution25\XCommerceSulu_Migrations\Version20261208000000',
        'Solu1\XCommerceSuluCustom\Migrations\Version20261208000000',
        'Solution25\XCommerceSuluCustom\Migrations\Version20261208000000',
    ];

    /**
     * @return iterable<string, array{list<string>, string, list<string>}>
     */
    public static function states(): iterable
    {
        $old = RenameMigrationCommand::OLD;
        $new = RenameMigrationCommand::NEW;

        yield 'old only' => [[$old], 'renamed', [$new]];
        yield 'both' => [[$old, $new], 'removed', [$new]];
        yield 'new only' => [[$new], 'nothing', [$new]];
        yield 'none' => [[], 'nothing', []];
    }

    /**
     * @param list<string> $rows
     * @param list<string> $expected
     */
    #[DataProvider('states')]
    public function testRename(array $rows, string $result, array $expected): void
    {
        $connection = self::table([...$rows, ...self::LOOKALIKES]);

        self::assertSame($result, RenameMigrationCommand::rename($connection, 'doctrine_migration_versions'));
        $versions = $connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions ORDER BY version');
        $wanted = [...$expected, ...self::LOOKALIKES];
        sort($wanted);
        self::assertSame($wanted, $versions);
    }

    public function testNoTable(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        self::assertSame('no_table', RenameMigrationCommand::rename($connection, 'doctrine_migration_versions'));
    }

    /**
     * @param list<string> $rows
     */
    private static function table(array $rows): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) PRIMARY KEY)');
        foreach ($rows as $row) {
            $connection->insert('doctrine_migration_versions', ['version' => $row]);
        }

        return $connection;
    }
}
