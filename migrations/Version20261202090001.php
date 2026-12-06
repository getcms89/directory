<?php

declare(strict_types=1);

namespace Cms89\Directory\Migrations;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202090001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the directory entries and media references.';
    }

    public function up(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $entries = $schema->createTable('plugin_directory_entries');
        $entries->addColumn('slug', Types::STRING, ['length' => 120]);
        $entries->addColumn('navigation_id', Types::STRING, ['length' => 32]);
        $entries->addColumn('name', Types::STRING, ['length' => 160]);
        $entries->addColumn('category', Types::STRING, ['length' => 100]);
        $entries->addColumn('address', Types::STRING, ['length' => 255]);
        $entries->addColumn('description', Types::TEXT);
        $entries->addColumn('links', Types::JSON);
        $entries->addColumn('latitude', Types::FLOAT, ['notnull' => false]);
        $entries->addColumn('longitude', Types::FLOAT, ['notnull' => false]);
        $entries->addColumn('owner_id', Types::STRING, ['length' => 32, 'notnull' => false]);
        $entries->addColumn('published', Types::BOOLEAN);
        $entries->addColumn('version', Types::INTEGER, ['default' => 1]);
        $entries->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $entries->setPrimaryKey(['slug']);
        $entries->addIndex(['published', 'name'], 'directory_published_name');
        $entries->addIndex(['owner_id'], 'directory_owner');
        $entries->addUniqueIndex(['navigation_id'], 'directory_navigation_id');

        $photos = $schema->createTable('plugin_directory_photos');
        $photos->addColumn('id', Types::STRING, ['length' => 32]);
        $photos->addColumn('entry_slug', Types::STRING, ['length' => 120]);
        $photos->addColumn('asset_id', Types::STRING, ['length' => 69]);
        $photos->addColumn('alt', Types::STRING, ['length' => 255]);
        $photos->addColumn('position', Types::INTEGER);
        $photos->addColumn('credit', Types::STRING, ['length' => 180]);
        $photos->addColumn('credit_url', Types::STRING, ['length' => 2048, 'notnull' => false]);
        $photos->setPrimaryKey(['id']);
        $photos->addIndex(['asset_id'], 'directory_photo_asset');
        $photos->addIndex(['entry_slug'], 'directory_photo_entry');
        $photos->addForeignKeyConstraint('plugin_directory_entries', ['entry_slug'], ['slug'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $schema->dropTable('plugin_directory_photos');
        $schema->dropTable('plugin_directory_entries');
    }
}
