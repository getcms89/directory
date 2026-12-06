<?php

declare(strict_types=1);

namespace Cms89\Directory\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203090001 extends AbstractMigration
{
    private const string ENTRIES = 'plugin_directory_entries';
    private const string CATEGORIES = 'plugin_directory_categories';
    private const string PHOTOS = 'plugin_directory_photos';
    private const string KEPT_PHOTOS = 'plugin_directory_migration_photos';

    public function getDescription(): string
    {
        return 'Make directory categories reusable while preserving existing names and photos.';
    }

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $expanded = clone $schema;
        $categories = $expanded->createTable(self::CATEGORIES);
        $categories->addColumn('id', Types::STRING, ['length' => 32]);
        $categories->addColumn('name', Types::STRING, ['length' => 100]);
        $categories->addColumn('name_key', Types::STRING, ['length' => 64]);
        $categories->addColumn('version', Types::INTEGER, ['default' => 1]);
        $categories->setPrimaryKey(['id']);
        $categories->addUniqueIndex(['name_key'], 'directory_category_name');
        $expanded->getTable(self::ENTRIES)->addColumn('category_id', Types::STRING, ['length' => 32, 'notnull' => false]);

        $this->preservePhotos($schema);
        $this->changeSchema($schema, $expanded);

        $existing = [];
        foreach ($this->existingEntries('SELECT slug, category FROM '.self::ENTRIES) as $entry) {
            $name = $entry['category'];
            $key = hash('sha256', $name);
            if (!isset($existing[$key])) {
                $existing[$key] = substr($key, 0, 32);
                $this->addSql('INSERT INTO '.self::CATEGORIES.' (id, name, name_key, version) VALUES (?, ?, ?, 1)', [$existing[$key], $name, $key]);
            }
            $this->addSql('UPDATE '.self::ENTRIES.' SET category_id = ? WHERE slug = ?', [$existing[$key], $entry['slug']]);
        }

        $final = clone $expanded;
        $entries = $final->getTable(self::ENTRIES);
        $entries->dropColumn('category');
        $entries->modifyColumn('category_id', ['notnull' => true]);
        $entries->addIndex(['category_id'], 'directory_category_entries');
        $entries->addForeignKeyConstraint(self::CATEGORIES, ['category_id'], ['id']);
        $this->changeSchema($expanded, $final);
        $this->restorePhotos($schema);
    }

    public function down(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $expanded = clone $schema;
        $expanded->getTable(self::ENTRIES)->addColumn('category', Types::STRING, ['length' => 100, 'notnull' => false]);

        $this->preservePhotos($schema);
        $this->changeSchema($schema, $expanded);

        foreach ($this->existingEntries('SELECT entry.slug, category.name FROM '.self::ENTRIES.' entry JOIN '.self::CATEGORIES.' category ON entry.category_id = category.id') as $entry) {
            $this->addSql('UPDATE '.self::ENTRIES.' SET category = ? WHERE slug = ?', [$entry['name'], $entry['slug']]);
        }

        $final = clone $expanded;
        $entries = $final->getTable(self::ENTRIES);
        foreach ($entries->getForeignKeys() as $key) {
            if (['category_id'] === $key->getLocalColumns()) {
                $entries->removeForeignKey($key->getName());
            }
        }
        $entries->dropIndex('directory_category_entries');
        $entries->dropColumn('category_id');
        $entries->modifyColumn('category', ['notnull' => true]);
        $this->changeSchema($expanded, $final);
        $this->addSql($this->platform->getDropTableSQL(self::CATEGORIES));
        $this->restorePhotos($schema);
    }

    private function changeSchema(Schema $from, Schema $to): void
    {
        $comparator = $this->connection->createSchemaManager()->createComparator();
        foreach ($this->platform->getAlterSchemaSQL($comparator->compareSchemas($from, $to)) as $statement) {
            $this->addSql($statement);
        }
    }

    /** @return iterable<array<string, string>> */
    private function existingEntries(string $sql): iterable
    {
        if ($this->connection->createSchemaManager()->tablesExist([self::ENTRIES])) {
            yield from $this->connection->iterateAssociative($sql);
        }
    }

    private function preservePhotos(Schema $schema): void
    {
        // SQLite rebuilds the entry table. Removing the photo FK first prevents its delete cascade.
        if (!$this->platform instanceof SQLitePlatform) {
            return;
        }

        $backup = new Table(self::KEPT_PHOTOS);
        $photos = $schema->getTable(self::PHOTOS);
        foreach ($photos->getColumns() as $column) {
            $backup->addColumn($column->getName(), Type::lookupName($column->getType()), [
                'length' => $column->getLength(), 'notnull' => $column->getNotnull(),
            ]);
        }
        foreach ($this->platform->getCreateTableSQL($backup) as $statement) {
            $this->addSql($statement);
        }
        $this->copyPhotos($photos, self::PHOTOS, self::KEPT_PHOTOS);
        $this->addSql($this->platform->getDropTableSQL(self::PHOTOS));
    }

    private function restorePhotos(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return;
        }

        $photos = $schema->getTable(self::PHOTOS);
        foreach ($this->platform->getCreateTableSQL($photos) as $statement) {
            $this->addSql($statement);
        }
        $this->copyPhotos($photos, self::KEPT_PHOTOS, self::PHOTOS);
        $this->addSql($this->platform->getDropTableSQL(self::KEPT_PHOTOS));
    }

    private function copyPhotos(Table $photos, string $from, string $to): void
    {
        $columns = implode(', ', array_map(static fn (Column $column): string => $column->getName(), $photos->getColumns()));
        $this->addSql(sprintf('INSERT INTO %s (%s) SELECT %s FROM %s', $to, $columns, $columns, $from));
    }
}
