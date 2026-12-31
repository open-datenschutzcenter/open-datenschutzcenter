<?php

namespace App\Tests\Functional;

use App\Entity\{AkademieBuchungen, AkademieKurse};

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
}
