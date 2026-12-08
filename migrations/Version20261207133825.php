<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207133825 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add local_adaptations to assistant.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assistant ADD local_adaptations LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assistant DROP local_adaptations');
    }
}
