<?php

declare(strict_types=1);

namespace Cms89\Directory\Migrations;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203123001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store expiring ownership invitations for directory entries.';
    }

    public function up(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $table = $schema->createTable('plugin_directory_ownership_invitations');
        $table->addColumn('entry_slug', Types::STRING, ['length' => 120]);
        $table->addColumn('email', Types::STRING, ['length' => 254]);
        $table->addColumn('token_hash', Types::STRING, ['length' => 64]);
        $table->addColumn('expires_at', Types::DATETIME_IMMUTABLE);
        $table->setPrimaryKey(['entry_slug']);
        $table->addUniqueIndex(['token_hash'], 'directory_invitation_token');
        $table->addForeignKeyConstraint('plugin_directory_entries', ['entry_slug'], ['slug'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $schema->dropTable('plugin_directory_ownership_invitations');
    }
}
