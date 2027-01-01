<?php

namespace App\Tests\Functional;

use App\Entity\{Team, User, VVTDatenkategorie};

/** Gaps that were closed with release 4.2.0. */
class AccessRightsTest extends FunctionalTestCase
{
    private Team $team;
    private User $member;
    private User $admin;
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = $this->fixtures->team('Alpha');
        $this->member = $this->fixtures->user('member@example.org', $this->team);
        $this->admin = $this->fixtures->user('admin@example.org', $this->team, true);
        $this->superAdmin = $this->fixtures->user('super@example.org', $this->team, true, ['ROLE_ADMIN']);
    }

    public function testOnlyTeamAdminsApproveProcesses(): void
    {
        $process = $this->teamContent($this->team, $this->member)['process'];
        $this->loginAs($this->member);
        self::assertSame(302, $this->get('/vvt/approve?id=' . $process->getId()), $this->lastError);
        self::assertFalse((bool)$this->reload($process)->getApproved());

        $this->loginAs($this->admin);
        self::assertSame(302, $this->get('/vvt/approve?id=' . $process->getId()), $this->lastError);
        self::assertTrue((bool)$this->reload($process)->getApproved());
    }

    public function testDefaultCategoriesAreOnlyChangedBySuperAdmins(): void
    {
        $default = $this->fixtures->create(VVTDatenkategorie::class, ['team' => null, 'activ' => true, 'name' => 'Vorgabe']);
        $own = $this->fixtures->create(VVTDatenkategorie::class, ['team' => $this->team, 'activ' => true]);
        $prefix = '/vvtdatenkategorie';
        foreach ([[$this->member, false], [$this->admin, false], [$this->superAdmin, true]] as [$user, $allowed]) {
            $this->loginAs($user);
            self::assertSame(200, $this->get("$prefix/"), $this->lastError);
            self::assertSame($allowed, str_contains($this->client->getResponse()->getContent(), "$prefix/edit/{$default->getId()}"));
            self::assertSame(200, $this->get("$prefix/show/{$default->getId()}"), $this->lastError);
            self::assertSame($allowed, str_contains($this->client->getResponse()->getContent(), "$prefix/edit/{$default->getId()}"));
            self::assertSame($allowed ? 200 : 302, $this->get("$prefix/edit/{$default->getId()}"), $this->lastError);
            self::assertSame(200, $this->get("$prefix/edit/{$own->getId()}"), $this->lastError);
        }
    }

    public function testExternalLinksRunNoScript(): void
    {
        $this->team->setExternalLink('javascript:alert(1)')->setVideo('"><script>alert(1)</script>');
        $this->em->flush();
        $this->loginAs($this->member);
        self::assertSame(200, $this->get('/external'), $this->lastError);
        $page = $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('href="javascript:', $page);
        self::assertStringNotContainsString('<script>alert(1)', $page);
    }

    public function testDeletingAnEmptyTeamAsksForItsName(): void
    {
        $empty = $this->fixtures->team('<b>Leer</b>');
        $this->loginAs($this->superAdmin);
        self::assertSame(200, $this->get('/manage_teams/delete?id=' . $empty->getId()), $this->lastError);
        self::assertStringNotContainsString('<b>Leer</b>', $this->client->getResponse()->getContent());
        $form = $this->client->getCrawler()->filter('form')->form(['delete_team[teamName]' => '<b>Leer</b>']);
        $id = $empty->getId();
        $this->em->clear();
        $this->client->submit($form);
        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        $this->em->clear();
        self::assertNull($this->em->find(Team::class, $id));
    }
}
