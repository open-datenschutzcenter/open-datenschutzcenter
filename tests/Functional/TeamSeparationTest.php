<?php

namespace App\Tests\Functional;

use App\Entity\{AuditTomAbteilung, Report, Team, User, VVTPersonen, VVTStatus};

/** Admins of one team must not be able to change anything in another team. */
class TeamSeparationTest extends FunctionalTestCase
{
    private Team $alpha;
    private Team $beta;
    private User $owner;
    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->fixtures->team('Alpha');
        $this->beta = $this->fixtures->team('Beta');
        $this->owner = $this->fixtures->user('owner@example.org', $this->alpha, true);
        $this->stranger = $this->fixtures->user('stranger@example.org', $this->beta, true);
    }

    public function testForeignContentCannotBeDeleted(): void
    {
        $content = $this->teamContent($this->alpha, $this->owner);
        $this->loginAs($this->stranger);
        $token = $this->actionToken();

        foreach ([
            '/kontakt/disable?id=%d' => 'kontakt', '/vvt/disable?id=%d' => 'process', '/tom/disable?id=%d' => 'tom',
            '/policy/disable?id=%d' => 'policy', '/forms/disable?id=%d' => 'form', '/datenweitergabe/disable?id=%d' => 'transfer',
            '/task/disable?id=%d' => 'task', '/report/delete?id=%d' => 'report',
        ] as $action => $name) {
            $before = $content[$name]->getActiv();
            $this->post(sprintf($action, $content[$name]->getId()), ['_token' => $token]);
            self::assertEquals($before, $this->reload($content[$name])->getActiv(), $action);
        }
        foreach ([
            '/software/config/delete?config=%d' => 'config', '/questionnaire/delete/%d' => 'questionnaire',
            '/questionnaire/question/delete/%d' => 'question',
        ] as $action => $name) {
            $this->post(sprintf($action, $content[$name]->getId()), ['_token' => $token]);
            self::assertNotNull($this->reload($content[$name]), $action);
        }
    }

    public function testForeignTeamSettingsCannotBeChanged(): void
    {
        $department = $this->fixtures->create(AuditTomAbteilung::class, ['team' => $this->alpha, 'activ' => true]);
        $people = $this->fixtures->create(VVTPersonen::class, ['team' => $this->alpha, 'activ' => true]);
        $default = $this->fixtures->create(VVTPersonen::class, ['team' => null, 'activ' => true]);
        $status = $this->fixtures->create(VVTStatus::class, ['team' => $this->alpha, 'activ' => true, 'network' => false]);
        $this->loginAs($this->stranger);
        $token = ['_token' => $this->actionToken()];

        $this->post('/team_abteilungen/deaktivieren?id=' . $department->getId(), $token);
        self::assertTrue((bool)$this->reload($department)->getActiv());
        foreach ([$people, $default] as $preset) {
            $this->post('/team_custom/deaktivieren?type=1&id=' . $preset->getId(), $token);
            self::assertTrue((bool)$this->reload($preset)->getActiv());
            self::assertSame(302, $this->get('/team_custom/create?type=1&id=' . $preset->getId()));
        }
        $this->get('/team_custom/vvtStatus/network?id=' . $status->getId());
        self::assertFalse((bool)$this->reload($status)->getNetwork());
        self::assertSame(302, $this->get('/team_abteilungen?id=' . $department->getId()));
    }

    public function testMembersOfOtherTeamsKeepTheirAcademy(): void
    {
        $this->loginAs($this->stranger);
        $this->post(
            sprintf('/team_mitglieder/remove?memberId=%d&teamId=%d&type=academy', $this->owner->getId(), $this->beta->getId()),
            ['_token' => $this->actionToken()],
        );
        self::assertSame($this->alpha->getId(), $this->reload($this->owner)->getAkademieUser()?->getId());
    }

    public function testInheritanceOfOtherTeamsCannotBeChanged(): void
    {
        $process = $this->teamContent($this->alpha, $this->owner)['process'];
        $this->loginAs($this->stranger);
        $this->get(sprintf('/vvt/ignore?team=%d&vvt=%d', $this->alpha->getId(), $process->getId()));
        self::assertCount(0, $this->reload($this->alpha)->getIgnoredInheritances());
    }

    public function testPlainMembersCannotOpenQuestionnaires(): void
    {
        $content = $this->teamContent($this->alpha, $this->owner);
        $this->loginAs($this->fixtures->user('member@example.org', $this->alpha));
        self::assertSame(302, $this->get('/questionnaire/question/details/' . $content['question']->getId()));
        self::assertSame(302, $this->get('/questionnaire/details/' . $content['questionnaire']->getId()));
    }

    public function testParticipationsOfOthersAreProtected(): void
    {
        $participation = $this->teamContent($this->alpha, $this->owner)['participation'];
        $id = $participation->getId();
        $this->loginAs($this->stranger);
        foreach (["/participation/$id/start", "/participation/$id/finish", "/participation/reset/$id", "/participation/$id/continue"] as $uri) {
            self::assertSame(302, $this->get($uri), $uri);
            self::assertSame('assigned', $this->reload($participation)?->getState(), $uri);
        }
    }

    public function testWorkReportContainsOnlyTheOwnTeam(): void
    {
        foreach ([[$this->alpha, $this->owner, 'Geheim Alpha'], [$this->beta, $this->stranger, 'Eigen Beta']] as [$team, $user, $text]) {
            $this->fixtures->create(Report::class, ['team' => $team, 'user' => $user, 'activ' => true, 'description' => $text, 'date' => new \DateTime('2026-06-01')]);
        }
        $this->loginAs($this->stranger);
        self::assertSame(200, $this->get('/bericht/reports'));
        $form = $this->client->getCrawler()->filter('form[name=report_export]')->form([
            'report_export[title]' => 'Tätigkeit 1/2', 'report_export[von]' => '2026-01-01', 'report_export[bis]' => '2026-12-31',
        ]);
        self::assertSame('GET', $form->getMethod());
        self::assertStringContainsString('/bericht/reports?', $form->getUri());
        $this->em->clear();
        $this->client->submit($form);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('.docx', (string)$this->client->getResponse()->headers->get('Content-Disposition'));

        $file = $this->client->getResponse()->getFile()->getPathname();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file));
        $document = $zip->getFromName('word/document.xml');
        unlink($file);
        self::assertStringContainsString('Eigen Beta', $document);
        self::assertStringNotContainsString('Geheim Alpha', $document);
    }

    private function actionToken(): string
    {
        // Any page with a button provides the token of the logged in user.
        $task = $this->fixtures->create(\App\Entity\Task::class, ['team' => $this->em->find(Team::class, $this->beta->getId()), 'user' => $this->em->find(User::class, $this->stranger->getId()), 'activ' => 1]);
        self::assertSame(200, $this->get('/task/edit?id=' . $task->getId()));

        return $this->client->getCrawler()->filter('form.action-form input[name=_token]')->attr('value');
    }
}
