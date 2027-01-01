<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\ClientPasswordHasher;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Protect the stored passwords of the client portal. The passwords themselves stay the same.';
    }

    public function up(Schema $schema): void
    {
        $hasher = new ClientPasswordHasher();
        foreach ($this->connection->fetchAllKeyValue('SELECT id, password FROM client_request') as $id => $password) {
            if ($hasher->isLegacyHash($password)) {
                $this->addSql('UPDATE client_request SET password = ? WHERE id = ?', [$hasher->wrapLegacyHash($password), $id]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The old hashes cannot be restored. Use the database backup from before the update.');
    }
}
