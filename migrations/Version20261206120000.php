<?php

declare(strict_types=1);

namespace Cms89\Directory\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the directory schema in one step on PostgreSQL and MySQL.
 *
 * SQLite installs reach the same schema through the earlier migrations, which only run
 * on SQLite. Later migrations of this plugin must run on every supported database.
 */
final class Version20261206120000 extends AbstractMigration
{
    private const POSTGRESQL = [
        'CREATE TABLE plugin_directory_categories (id VARCHAR(32) NOT NULL, name VARCHAR(100) NOT NULL, name_key VARCHAR(64) NOT NULL, version INT DEFAULT 1 NOT NULL, PRIMARY KEY (id))',
        'CREATE UNIQUE INDEX directory_category_name ON plugin_directory_categories (name_key)',
        'CREATE TABLE plugin_directory_entries (version INT DEFAULT 1 NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, navigation_id VARCHAR(32) NOT NULL, name VARCHAR(160) NOT NULL, address VARCHAR(255) NOT NULL, description TEXT NOT NULL, links JSON NOT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, owner_id VARCHAR(32) DEFAULT NULL, published BOOLEAN NOT NULL, slug VARCHAR(120) NOT NULL, category_id VARCHAR(32) NOT NULL, PRIMARY KEY (slug))',
        'CREATE INDEX directory_published_name ON plugin_directory_entries (published, name)',
        'CREATE INDEX directory_owner ON plugin_directory_entries (owner_id)',
        'CREATE INDEX directory_category_entries ON plugin_directory_entries (category_id)',
        'CREATE UNIQUE INDEX directory_navigation_id ON plugin_directory_entries (navigation_id)',
        'CREATE TABLE plugin_directory_photos (id VARCHAR(32) NOT NULL, asset_id VARCHAR(69) NOT NULL, alt VARCHAR(255) NOT NULL, position INT NOT NULL, credit VARCHAR(180) NOT NULL, credit_url VARCHAR(2048) DEFAULT NULL, entry_slug VARCHAR(120) NOT NULL, PRIMARY KEY (id))',
        'CREATE INDEX directory_photo_asset ON plugin_directory_photos (asset_id)',
        'CREATE INDEX directory_photo_entry ON plugin_directory_photos (entry_slug)',
        'CREATE TABLE plugin_directory_ownership_invitations (email VARCHAR(254) NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, entry_slug VARCHAR(120) NOT NULL, PRIMARY KEY (entry_slug))',
        'CREATE UNIQUE INDEX directory_invitation_token ON plugin_directory_ownership_invitations (token_hash)',
        'ALTER TABLE plugin_directory_entries ADD CONSTRAINT FK_6417079612469DE2 FOREIGN KEY (category_id) REFERENCES plugin_directory_categories (id) NOT DEFERRABLE',
        'ALTER TABLE plugin_directory_photos ADD CONSTRAINT FK_8E85FE3F3CBFE371 FOREIGN KEY (entry_slug) REFERENCES plugin_directory_entries (slug) ON DELETE CASCADE NOT DEFERRABLE',
        'ALTER TABLE plugin_directory_ownership_invitations ADD CONSTRAINT FK_421BB5C83CBFE371 FOREIGN KEY (entry_slug) REFERENCES plugin_directory_entries (slug) ON DELETE CASCADE NOT DEFERRABLE',
    ];

    private const MYSQL = [
        'CREATE TABLE plugin_directory_categories (id VARCHAR(32) NOT NULL, name VARCHAR(100) NOT NULL, name_key VARCHAR(64) NOT NULL, version INT DEFAULT 1 NOT NULL, UNIQUE INDEX directory_category_name (name_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`',
        'CREATE TABLE plugin_directory_entries (version INT DEFAULT 1 NOT NULL, updated_at DATETIME NOT NULL, navigation_id VARCHAR(32) NOT NULL, name VARCHAR(160) NOT NULL, address VARCHAR(255) NOT NULL, description LONGTEXT NOT NULL, links JSON NOT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, owner_id VARCHAR(32) DEFAULT NULL, published TINYINT NOT NULL, slug VARCHAR(120) NOT NULL, category_id VARCHAR(32) NOT NULL, INDEX directory_published_name (published, name), INDEX directory_owner (owner_id), INDEX directory_category_entries (category_id), UNIQUE INDEX directory_navigation_id (navigation_id), PRIMARY KEY (slug)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`',
        'CREATE TABLE plugin_directory_photos (id VARCHAR(32) NOT NULL, asset_id VARCHAR(69) NOT NULL, alt VARCHAR(255) NOT NULL, position INT NOT NULL, credit VARCHAR(180) NOT NULL, credit_url VARCHAR(2048) DEFAULT NULL, entry_slug VARCHAR(120) NOT NULL, INDEX directory_photo_asset (asset_id), INDEX directory_photo_entry (entry_slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`',
        'CREATE TABLE plugin_directory_ownership_invitations (email VARCHAR(254) NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, entry_slug VARCHAR(120) NOT NULL, UNIQUE INDEX directory_invitation_token (token_hash), PRIMARY KEY (entry_slug)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`',
        'ALTER TABLE plugin_directory_entries ADD CONSTRAINT FK_6417079612469DE2 FOREIGN KEY (category_id) REFERENCES plugin_directory_categories (id)',
        'ALTER TABLE plugin_directory_photos ADD CONSTRAINT FK_8E85FE3F3CBFE371 FOREIGN KEY (entry_slug) REFERENCES plugin_directory_entries (slug) ON DELETE CASCADE',
        'ALTER TABLE plugin_directory_ownership_invitations ADD CONSTRAINT FK_421BB5C83CBFE371 FOREIGN KEY (entry_slug) REFERENCES plugin_directory_entries (slug) ON DELETE CASCADE',
    ];

    /** Dropped in this order, so no table goes before one that references it. */
    private const TABLES = [
        'plugin_directory_ownership_invitations',
        'plugin_directory_photos',
        'plugin_directory_entries',
        'plugin_directory_categories',
    ];

    public function getDescription(): string
    {
        return 'Create the directory schema on PostgreSQL and MySQL';
    }

    public function up(Schema $schema): void
    {
        if ($this->platform instanceof SQLitePlatform) {
            return; // SQLite builds this schema through the earlier migrations.
        }
        $this->abortIf(!$this->platform instanceof PostgreSQLPlatform && !$this->platform instanceof AbstractMySQLPlatform, 'CMS89 supports SQLite, PostgreSQL and MySQL.');

        foreach ($this->platform instanceof PostgreSQLPlatform ? self::POSTGRESQL : self::MYSQL as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        if ($this->platform instanceof SQLitePlatform) {
            return; // SQLite removes this schema through the earlier migrations.
        }

        foreach (self::TABLES as $table) {
            $this->addSql('DROP TABLE '.$table);
        }
    }

    public function isTransactional(): bool
    {
        // MySQL commits after every DDL statement, so a surrounding transaction cannot roll it back.
        return !$this->platform instanceof AbstractMySQLPlatform;
    }
}
