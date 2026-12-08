<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208092859 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add contact_email to assistant.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assistant ADD contact_email VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assistant DROP contact_email');
    }
}
