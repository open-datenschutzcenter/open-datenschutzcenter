<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Finish academy bookings whose questionnaire was passed already, and plan their repetition.';
    }

    public function up(Schema $schema): void
    {
        // The day of passing was not stored before. The first opening of the course is the closest known date.
        $bookings = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT b.id, b.user_id, b.kurs_id, b.vorlage, k.questionnaire_id,
                   COALESCE(b.ende, MAX(p.completed_at), b.start, MAX(p.updated_at)) AS finished_at,
                   (k.activ = 1 AND EXISTS (
                       SELECT 1 FROM akademie_kurse_team t WHERE t.akademie_kurse_id = k.id AND t.team_id = u.akademie_user_id
                   )) AS offered
            FROM akademie_buchungen b
            INNER JOIN participation p ON p.akademie_buchungen_id = b.id AND p.passed = 1 AND p.state = 'finished'
            INNER JOIN akademie_kurse k ON k.id = b.kurs_id
            INNER JOIN `user` u ON u.id = b.user_id
            WHERE b.abgeschlossen = 0 OR b.abgeschlossen IS NULL
            GROUP BY b.id
            SQL);

        foreach ($bookings as $booking) {
            $this->addSql(
                'UPDATE akademie_buchungen SET abgeschlossen = 1, ende = ?, finished_id = NULL, buchungs_id = ? WHERE id = ?',
                [$booking['finished_at'], uniqid(), $booking['id']],
            );

            if (!$booking['vorlage'] || !$booking['offered']) {
                continue;
            }
            $next = (new DateTimeImmutable($booking['finished_at']))->modify($booking['vorlage']);
            $this->addSql(
                'INSERT INTO akademie_buchungen (user_id, kurs_id, zugewiesen, abgeschlossen, vorlage, invitation) VALUES (?, ?, ?, 0, ?, 0)',
                [$booking['user_id'], $booking['kurs_id'], $next->format('Y-m-d H:i:s'), $booking['vorlage']],
            );
            if ($booking['questionnaire_id']) {
                $this->addSql(
                    "INSERT INTO participation (akademie_buchungen_id, questionnaire_id, created_at, updated_at, passed, state) VALUES (LAST_INSERT_ID(), ?, NOW(), NOW(), 0, 'assigned')",
                    [$booking['questionnaire_id']],
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('It is not known which bookings were changed. Use the database backup from before the update.');
    }
}
