<?php

namespace App\Tests\Functional;

use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261231130000;
use Psr\Log\NullLogger;
use App\Entity\{AkademieBuchungen, AkademieKurse, Answer, Participation, QuestionnaireQuestion};

class AcademyTest extends FunctionalTestCase
{
    /** @dataProvider courses */
    public function testCourseIsBookedForEverySelectedPerson(bool $withQuestionnaire): void
    {
        $team = $this->fixtures->team('Alpha');
        $admin = $this->fixtures->user('admin@example.org', $team, true);
        $member = $this->fixtures->user('member@example.org', $team);
        $course = $withQuestionnaire
            ? $this->teamContent($team, $admin)['course']
            : $this->fixtures->create(AkademieKurse::class, ['team' => [$team], 'user' => $admin, 'activ' => true, 'questionnaire' => null]);
        $before = $this->em->getRepository(AkademieBuchungen::class)->count([]);
        $this->loginAs($admin);

        self::assertSame(200, $this->get('/kurs/anmelden?id=' . $course->getId()));
        $form = $this->client->getCrawler()->filter('form[name=kurs_anmeldung]')->form();
        $form['kurs_anmeldung[user]']->select([$admin->getId(), $member->getId()]);
        $form['kurs_anmeldung[invite]']->tick();
        $form['kurs_anmeldung[zugewiesen]'] = '2026-01-01';
        $this->em->clear();
        $this->client->submit($form);

        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        $repository = $this->em->getRepository(AkademieBuchungen::class);
        self::assertSame($before + 2, $repository->count([]));

        $booking = $repository->findOneBy(['user' => $member->getId()]);
        self::assertCount($withQuestionnaire ? 1 : 0, $booking->getParticipations());
        $this->loginAs($member);
        self::assertSame(200, $this->get('/akademie'));
        self::assertSame(200, $this->get('/akademie/kurs?kurs=' . $booking->getId()), $this->lastError);
    }

    public static function courses(): array
    {
        return ['with questionnaire' => [true], 'old course without questionnaire' => [false]];
    }

    public function testOnlyAdminsManageCourses(): void
    {
        $team = $this->fixtures->team('Alpha');
        $course = $this->fixtures->create(AkademieKurse::class, ['team' => [$team], 'user' => $this->fixtures->user('admin@example.org', $team, true), 'activ' => true, 'questionnaire' => null]);
        $this->loginAs($this->fixtures->user('member@example.org', $team));

        self::assertSame(302, $this->get('/kurs/anmelden?id=' . $course->getId()));
        self::assertSame(403, $this->post('/kurs/deaktivieren?id=' . $course->getId()));
        self::assertCount(1, $this->reload($course)->getTeam());
    }

    public function testReloadingTheResultKeepsIt(): void
    {
        $team = $this->fixtures->team('Alpha');
        $admin = $this->fixtures->user('admin@example.org', $team, true);
        $participation = $this->teamContent($team, $admin)['participation'];
        $participation->setState('finished')->setPassed(true);
        $this->em->flush();
        $this->loginAs($admin);

        self::assertSame(200, $this->get('/participation/' . $participation->getId() . '/finish'));
        self::assertTrue($this->reload($participation)->isPassed());
    }

    /** Goes through the course like a member: open the video, start the questions, answer them. */
    private function answer(AkademieBuchungen $booking, bool $correct): int
    {
        self::assertSame(200, $this->get('/akademie/kurs?kurs=' . $booking->getId()), $this->lastError);
        $participation = $this->reload($booking)->getParticipations()[0];
        $this->get('/participation/' . $participation->getId() . '/start');
        self::assertSame(200, $this->get('/participation-question/' . $participation->getId()), $this->lastError);
        $question = $this->em->find(Participation::class, $participation->getId())->getQuestionnaire()->getQuestionnaireQuestions()[0]->getQuestion();
        foreach ($question->getAnswers() as $answer) {
            if ($answer->isCorrect() === $correct) {
                $form = $this->client->getCrawler()->filter('form[name=dynamic_question]')->form();
                $form['dynamic_question[' . $question->getId() . ']'] = (string)$answer->getId();
                $this->em->clear();
                $this->client->submit($form);
            }
        }
        self::assertSame(302, $this->client->getResponse()->getStatusCode());

        return $this->get('/participation/' . $participation->getId() . '/finish');
    }

    private function booking(?string $repeat, bool $withQuestionnaire = true): AkademieBuchungen
    {
        $team = $this->fixtures->team('Alpha');
        $user = $this->fixtures->user('admin@example.org', $team, true);
        $content = $this->teamContent($team, $user);
        $this->fixtures->create(Answer::class, ['question' => $content['question'], 'isCorrect' => false]);
        $booking = $content['booking'];
        if (!$withQuestionnaire) {
            $course = $this->fixtures->create(AkademieKurse::class, ['team' => [$team], 'user' => $user, 'activ' => true, 'questionnaire' => null]);
            $booking = $this->fixtures->create(AkademieBuchungen::class, ['kurs' => $course, 'user' => $user, 'zugewiesen' => new \DateTime('-1 day'), 'abgeschlossen' => false]);
        }
        $booking->setVorlage($repeat)->setInvitation(true);
        $this->em->flush();
        $this->loginAs($user);

        return $booking;
    }

    /** @return AkademieBuchungen[] */
    private function openBookings(string $day): array
    {
        $this->em->clear();

        return $this->em->getRepository(AkademieBuchungen::class)->findOffenByDate(new \DateTime($day));
    }

    public function testPassingFinishesTheBookingAndPlansTheRepetition(): void
    {
        $booking = $this->booking('365 days');
        self::assertCount(1, $this->openBookings('now'), 'Before the course there are reminders.');

        self::assertSame(200, $this->answer($booking, true));
        $done = $this->reload($booking);
        self::assertTrue($done->getParticipations()[0]->isPassed());
        self::assertTrue($done->getAbgeschlossen());
        self::assertSame(date('Y-m-d'), $done->getEnde()?->format('Y-m-d'));
        self::assertNotNull($done->getBuchungsID());
        self::assertCount(0, $this->openBookings('now'), 'No more reminders.');

        $next = $this->openBookings('+366 days');
        self::assertCount(1, $next);
        self::assertSame(date('Y-m-d', strtotime('+365 days')), $next[0]->getZugewiesen()->format('Y-m-d'));
        self::assertSame('365 days', $next[0]->getVorlage());
        self::assertFalse($next[0]->getInvitation());
        self::assertNull($next[0]->getStart());
        self::assertSame('assigned', $next[0]->getParticipations()[0]->getState());

        // Neither a reload nor a second start may change the result or plan it twice.
        $id = $done->getParticipations()[0]->getId();
        $this->get("/participation/$id/finish");
        $this->get("/participation/$id/start");
        self::assertTrue($this->reload($booking)->getParticipations()[0]->isPassed());
        self::assertSame('finished', $this->reload($booking)->getParticipations()[0]->getState());
        self::assertCount(1, $this->openBookings('+366 days'));
        self::assertSame(200, $this->get('/akademie'));
    }

    public function testCertificateShowsTheDayOfTheCourse(): void
    {
        $booking = $this->booking(null);
        self::assertSame(200, $this->answer($booking, true));
        $this->reload($booking)->setEnde(new \DateTime('2026-02-03'));
        $this->em->flush();
        $booking = $this->reload($booking);
        $html = static::getContainer()->get('twig')->render('bericht/zertifikatAkademie.html.twig', ['daten' => $booking, 'team' => $booking->getUser()->getAkademieUser(), 'user' => $booking->getUser()]);
        self::assertStringContainsString('03.02.2026', $html);
        self::assertSame(200, $this->get('/akademie/kurs/zertifikat/' . $booking->getId()), $this->lastError);
        self::assertCount(0, $this->openBookings('+10 years'), 'Without repetition nothing is planned.');
    }

    public function testFailingKeepsTheBookingOpen(): void
    {
        $booking = $this->booking('30 days');
        self::assertSame(200, $this->answer($booking, false));
        self::assertFalse($this->reload($booking)->getAbgeschlossen());
        self::assertCount(1, $this->openBookings('+366 days'));

        self::assertSame(200, $this->answer($booking, true), 'The second try works.');
        self::assertTrue($this->reload($booking)->getAbgeschlossen());
    }

    public function testCourseWithoutQuestionnaireIsFinishedToday(): void
    {
        $booking = $this->booking('30 days', false);
        self::assertSame(200, $this->get('/akademie/kurs?kurs=' . $booking->getId()));
        $this->get('/akademie/kurs/finish?id=' . $this->reload($booking)->getFinishedID());

        self::assertTrue($this->reload($booking)->getAbgeschlossen());
        self::assertSame(date('Y-m-d'), $this->reload($booking)->getEnde()->format('Y-m-d'));
        self::assertSame(date('Y-m-d', strtotime('+30 days')), array_values(array_filter($this->openBookings('+31 days'), fn($b) => $b->getKurs()->getQuestionnaire() === null))[0]->getZugewiesen()->format('Y-m-d'));
    }

    public function testUpdateFinishesCoursesThatWerePassedBefore(): void
    {
        $booking = $this->booking('365 days');
        $booking->setStart(new \DateTime('2026-03-01 10:00'));
        $booking->getParticipations()->add($participation = $this->em->getRepository(Participation::class)->findOneBy(['academyBilling' => $booking]));
        $participation->setState('finished')->setPassed(true);
        $failed = $this->fixtures->create(AkademieBuchungen::class, ['kurs' => $booking->getKurs(), 'user' => $booking->getUser(), 'zugewiesen' => new \DateTime('-1 day'), 'abgeschlossen' => false, 'vorlage' => '30 days']);
        $this->fixtures->create(Participation::class, ['questionnaire' => $participation->getQuestionnaire(), 'academyBilling' => $failed, 'state' => 'finished', 'passed' => false]);

        require_once dirname(__DIR__, 2) . '/src/Migrations/Version20261231130000.php';
        $connection = $this->em->getConnection();
        $migration = new Version20261231130000($connection, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters());
        }

        self::assertTrue($this->reload($booking)->getAbgeschlossen());
        self::assertSame('2026-03-01', $this->reload($booking)->getEnde()->format('Y-m-d'));
        self::assertFalse($this->reload($failed)->getAbgeschlossen());
        $next = array_values(array_filter($this->openBookings('+10 years'), fn($b) => $b->getId() !== $failed->getId()));
        self::assertCount(1, $next);
        self::assertSame('2027-03-01', $next[0]->getZugewiesen()->format('Y-m-d'));
        self::assertSame('assigned', $next[0]->getParticipations()[0]->getState());
    }

    public function testQuestionnaireWithoutQuestionsShowsAMessage(): void
    {
        $booking = $this->booking(null);
        $participation = $this->em->getRepository(Participation::class)->findOneBy(['academyBilling' => $booking]);
        foreach ($this->em->getRepository(QuestionnaireQuestion::class)->findBy(['questionnaire' => $participation->getQuestionnaire()]) as $link) {
            $this->em->remove($link);
        }
        $this->em->flush();
        $id = $participation->getId();

        self::assertSame(302, $this->get("/participation/$id/start"), $this->lastError);
        self::assertSame('assigned', $this->reload($participation)->getState());

        // Older versions could leave such a questionnaire in the middle.
        $this->reload($participation)->setState('ongoing');
        $this->em->flush();
        self::assertSame(302, $this->get("/participation-question/$id"), $this->lastError);
        self::assertSame(200, $this->get('/akademie'));
        self::assertStringContainsString('noch keine Fragen', $this->client->getResponse()->getContent());
    }
}
