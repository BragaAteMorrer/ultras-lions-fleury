<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Normalize nullable fulfillment DATETIME columns for DBAL 4 without deleting audit data';
    }

    public function up(Schema $schema): void
    {
        $manager = $this->connection->createSchemaManager();
        $this->abortIf(!$manager->tablesExist(['refreshment_order']), 'Missing refreshment_order table.');
        $columns = array_change_key_case($manager->listTableColumns('refreshment_order'), CASE_LOWER);
        foreach (['prepared_at', 'collected_at'] as $name) {
            $this->abortIf(!isset($columns[$name]), 'Missing fulfillment column: '.$name);
            $column = $columns[$name];
            $this->abortIf($column->getNotnull() || $column->getDefault() !== null || !($column->getType() instanceof \Doctrine\DBAL\Types\DateTimeType || $column->getType() instanceof \Doctrine\DBAL\Types\DateTimeImmutableType), 'Unexpected fulfillment column definition: '.$name);
        }
        $this->addSql('ALTER TABLE refreshment_order CHANGE prepared_at prepared_at DATETIME DEFAULT NULL, CHANGE collected_at collected_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'Keep normalized fulfillment columns and audit data on code rollback.');
    }
}
