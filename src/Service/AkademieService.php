<?php
/**
 * Created by PhpStorm.
 * User: Emanuel
 * Date: 03.10.2019
 * Time: 19:01
 */

namespace App\Service;

use App\DataTypes\ParticipationStateTypes;
use App\Entity\AkademieBuchungen;
use App\Entity\AkademieKurse;
use App\Entity\Participation;
use App\Entity\Team;
use App\Entity\User;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Environment;

class AkademieService
{
    private EntityManagerInterface $em;
    private CurrentTeamService $currentTeamService;
    private NotificationService $notificationService;
    private Environment $twig;

    public function __construct(
        Environment            $engine,
        EntityManagerInterface $entityManager,
        NotificationService    $notificationService,
        CurrentTeamService     $currentTeamService)
    {
        $this->em = $entityManager;
        $this->twig = $engine;
        $this->notificationService = $notificationService;
        $this->currentTeamService = $currentTeamService;
    }

    public function addUser(AkademieKurse $kurs, $daten): void
    {
        foreach ($daten['user'] as $user) {
            $buchung = $this->book($kurs, $user, $daten['zugewiesen'], $daten['wiedervorlage']);
            $this->em->flush();
            if ($daten['invite'] === true) {
                $team = $this->currentTeamService->getCurrentTeam($user);
                $content = $this->twig->render('email/neuerKurs.html.twig', ['buchung' => $buchung, 'team' => $team]);
                $buchung->setInvitation(true);
                $this->notificationService->sendNotificationAkademie($buchung, $content);
            }
            $this->em->persist($buchung);
        }
        $this->em->flush();

    }

    /** The course is done: no more reminders, and the repetition is planned if there is one. */
    public function finish(AkademieBuchungen $buchung): void
    {
        if ($buchung->getAbgeschlossen()) {
            return;
        }

        $today = new DateTimeImmutable();
        $buchung->setAbgeschlossen(true);
        $buchung->setEnde(DateTime::createFromImmutable($today));
        $buchung->setFinishedID(null);
        $buchung->setBuchungsID(uniqid());

        // Nobody can repeat a course that the own team does not offer anymore.
        $kurs = $buchung->getKurs();
        $user = $buchung->getUser();
        if ($buchung->getVorlage() && $kurs->getActiv() && $kurs->getTeam()->contains($user->getAkademieUser())) {
            $this->book($kurs, $user, DateTime::createFromImmutable($today->modify($buchung->getVorlage())), $buchung->getVorlage());
        }

        $this->em->flush();
    }

    private function book(AkademieKurse $kurs, User $user, DateTimeInterface $date, ?string $repeat): AkademieBuchungen
    {
        $buchung = (new AkademieBuchungen())
            ->setKurs($kurs)
            ->setUser($user)
            ->setAbgeschlossen(false)
            ->setVorlage($repeat)
            ->setZugewiesen($date)
            ->setInvitation(false);

        // Courses from older versions have no questionnaire.
        if ($kurs->getQuestionnaire()) {
            $participation = (new Participation())
                ->setState(ParticipationStateTypes::$ASSIGNED)
                ->setQuestionnaire($kurs->getQuestionnaire());
            $buchung->addParticipation($participation);
            $this->em->persist($participation);
        }
        $this->em->persist($buchung);

        return $buchung;
    }

    public function removeKurs(Team $team, AkademieKurse $kurs): bool
    {
        $buchungen = $this->em->getRepository(AkademieBuchungen::class)->findBuchungenByTeam($team, $kurs);

        if (in_array($team, $kurs->getTeam()->toarray())) {
            $kurs->removeTeam($team);
            foreach ($buchungen as $buchung) {
                $this->em->remove($buchung);
            }
            $this->em->flush();
        }
        return true;
    }
}
