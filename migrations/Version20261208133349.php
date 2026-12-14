<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Ulid;

/**
 * Create assistant_version (plus its audit log) and give every assistant
 * that already has an uploaded config a version 1 holding that config and
 * format, dated and blamed like the assistant itself.
 *
 * The tables are described through Doctrine's Schema tool API. The backfill
 * runs in postUp(): Doctrine executes the schema diff after any addSql()
 * statements, so rows can only be inserted once the migration has run.
 */
final class Version20261208133349 extends AbstractMigration
{
    private const string AUDIT_INDEX_HASH = '6e9b32c21ae672402b274b73ea703908';

    public function getDescription(): string
    {
        return 'Create assistant_version and backfill version 1 for assistants with a config.';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('assistant_version');
        $table->addColumn('id', 'ulid', ['notnull' => true]);
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $table->addColumn('archived_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('anonymized_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('number', Types::INTEGER, ['notnull' => true]);
        $table->addColumn('framework', Types::STRING, ['length' => 255, 'notnull' => true]);
        $table->addColumn('source_config', Types::JSON, ['notnull' => true]);
        $table->addColumn('change_note', Types::TEXT, ['notnull' => false]);
        $table->addColumn('created_by_id', 'ulid', ['notnull' => false]);
        $table->addColumn('modified_by_id', 'ulid', ['notnull' => false]);
        $table->addColumn('assistant_id', 'ulid', ['notnull' => true]);
        $table->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create());
        $table->addUniqueIndex(['assistant_id', 'number'], 'UNIQ_ASSISTANT_VERSION_NUMBER');
        $table->addIndex(['created_by_id'], 'IDX_83970253B03A8386');
        $table->addIndex(['modified_by_id'], 'IDX_8397025399049ECE');
        $table->addIndex(['assistant_id'], 'IDX_83970253E05387EF');
        $table->addForeignKeyConstraint('user', ['created_by_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_83970253B03A8386');
        $table->addForeignKeyConstraint('user', ['modified_by_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_8397025399049ECE');
        $table->addForeignKeyConstraint('assistant', ['assistant_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_83970253E05387EF');
        $table->addOption('charset', 'utf8mb4');

        $audit = $schema->createTable('assistant_version_audit');
        $audit->addColumn('id', Types::INTEGER, ['unsigned' => true, 'autoincrement' => true, 'notnull' => true]);
        $audit->addColumn('type', Types::STRING, ['length' => 10, 'notnull' => true]);
        $audit->addColumn('object_id', Types::STRING, ['length' => 255, 'notnull' => true]);
        $audit->addColumn('discriminator', Types::STRING, ['length' => 255, 'notnull' => false]);
        $audit->addColumn('transaction_hash', Types::STRING, ['length' => 40, 'notnull' => false]);
        $audit->addColumn('diffs', Types::JSON, ['notnull' => false]);
        $audit->addColumn('blame_id', Types::STRING, ['length' => 255, 'notnull' => false]);
        $audit->addColumn('blame_user', Types::STRING, ['length' => 255, 'notnull' => false]);
        $audit->addColumn('blame_user_fqdn', Types::STRING, ['length' => 255, 'notnull' => false]);
        $audit->addColumn('blame_user_firewall', Types::STRING, ['length' => 100, 'notnull' => false]);
        $audit->addColumn('ip', Types::STRING, ['length' => 45, 'notnull' => false]);
        $audit->addColumn('created_at', Types::DATETIME_MUTABLE, ['notnull' => true]);
        $audit->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create());
        foreach (['type', 'object_id', 'discriminator', 'transaction_hash', 'blame_id', 'created_at'] as $column) {
            $audit->addIndex([$column], \sprintf('%s_%s_idx', $column, self::AUDIT_INDEX_HASH));
        }
        $audit->addOption('charset', 'utf8mb4');
    }

    public function postUp(Schema $schema): void
    {
        // postUp() also runs on a dry run, where the table was never created.
        if (!$this->connection->createSchemaManager()->tablesExist(['assistant_version'])) {
            return;
        }

        $assistants = $this->connection->fetchAllAssociative(
            'SELECT id, framework, source_config, created_at, updated_at, created_by_id FROM assistant WHERE source_config IS NOT NULL',
        );
        foreach ($assistants as $assistant) {
            $this->connection->insert('assistant_version', [
                'id' => new Ulid()->toBinary(),
                'created_at' => $assistant['created_at'],
                'updated_at' => $assistant['updated_at'],
                'number' => 1,
                'framework' => $assistant['framework'],
                'source_config' => $assistant['source_config'],
                'created_by_id' => $assistant['created_by_id'],
                'modified_by_id' => $assistant['created_by_id'],
                'assistant_id' => $assistant['id'],
            ]);
        }
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('assistant_version');
        $schema->dropTable('assistant_version_audit');
    }
}
