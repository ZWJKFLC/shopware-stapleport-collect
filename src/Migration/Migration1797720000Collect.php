<?php declare(strict_types=1);

namespace Stapleport\Shopware\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

final class Migration1797720000Collect extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797720000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('CREATE TABLE IF NOT EXISTS stapleport_collect (
            reference CHAR(32) PRIMARY KEY,
            order_id CHAR(32) NOT NULL UNIQUE,
            trade CHAR(32) UNIQUE,
            scope CHAR(64) NOT NULL,
            currency CHAR(3) NOT NULL,
            total VARCHAR(16) NOT NULL,
            money VARCHAR(16) NOT NULL,
            rate VARCHAR(18) NOT NULL,
            rate_date DATE NULL,
            settled TINYINT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
