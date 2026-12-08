<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Ulid;

/**
 * Create assistant_version (plus its audit log) and give every assistant
 * that already has an uploaded config a version 1 holding that config and format,
 * dated and blamed like the assistant itself.
 */
final class Version20261208133349 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create assistant_version and backfill version 1 for assistants with a config.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE assistant_version (id BINARY(16) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, archived_at DATETIME DEFAULT NULL, anonymized_at DATETIME DEFAULT NULL, number INT NOT NULL, framework VARCHAR(255) NOT NULL, source_config JSON NOT NULL, change_note LONGTEXT DEFAULT NULL, created_by_id BINARY(16) DEFAULT NULL, modified_by_id BINARY(16) DEFAULT NULL, assistant_id BINARY(16) NOT NULL, UNIQUE INDEX UNIQ_ASSISTANT_VERSION_NUMBER (assistant_id, number), INDEX IDX_83970253B03A8386 (created_by_id), INDEX IDX_8397025399049ECE (modified_by_id), INDEX IDX_83970253E05387EF (assistant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE assistant_version_audit (id INT UNSIGNED AUTO_INCREMENT NOT NULL, type VARCHAR(10) NOT NULL, object_id VARCHAR(255) NOT NULL, discriminator VARCHAR(255) DEFAULT NULL, transaction_hash VARCHAR(40) DEFAULT NULL, diffs JSON DEFAULT NULL, blame_id VARCHAR(255) DEFAULT NULL, blame_user VARCHAR(255) DEFAULT NULL, blame_user_fqdn VARCHAR(255) DEFAULT NULL, blame_user_firewall VARCHAR(100) DEFAULT NULL, ip VARCHAR(45) DEFAULT NULL, created_at DATETIME NOT NULL, INDEX type_6e9b32c21ae672402b274b73ea703908_idx (type), INDEX object_id_6e9b32c21ae672402b274b73ea703908_idx (object_id), INDEX discriminator_6e9b32c21ae672402b274b73ea703908_idx (discriminator), INDEX transaction_hash_6e9b32c21ae672402b274b73ea703908_idx (transaction_hash), INDEX blame_id_6e9b32c21ae672402b274b73ea703908_idx (blame_id), INDEX created_at_6e9b32c21ae672402b274b73ea703908_idx (created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE assistant_version ADD CONSTRAINT FK_83970253B03A8386 FOREIGN KEY (created_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE assistant_version ADD CONSTRAINT FK_8397025399049ECE FOREIGN KEY (modified_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE assistant_version ADD CONSTRAINT FK_83970253E05387EF FOREIGN KEY (assistant_id) REFERENCES assistant (id) ON DELETE CASCADE');

        $assistants = $this->connection->fetchAllAssociative(
            'SELECT id, framework, source_config, created_at, updated_at, created_by_id FROM assistant WHERE source_config IS NOT NULL',
        );
        foreach ($assistants as $assistant) {
            $this->addSql(
                'INSERT INTO assistant_version (id, created_at, updated_at, number, framework, source_config, created_by_id, modified_by_id, assistant_id) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?)',
                [
                    new Ulid()->toBinary(),
                    $assistant['created_at'],
                    $assistant['updated_at'],
                    $assistant['framework'],
                    $assistant['source_config'],
                    $assistant['created_by_id'],
                    $assistant['created_by_id'],
                    $assistant['id'],
                ],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assistant_version DROP FOREIGN KEY FK_83970253B03A8386');
        $this->addSql('ALTER TABLE assistant_version DROP FOREIGN KEY FK_8397025399049ECE');
        $this->addSql('ALTER TABLE assistant_version DROP FOREIGN KEY FK_83970253E05387EF');
        $this->addSql('DROP TABLE assistant_version');
        $this->addSql('DROP TABLE assistant_version_audit');
    }
}
