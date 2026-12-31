<?php

namespace App\Tests\Functional;

use App\Entity\{Team, User};

/** Deleting and changing rights needs a button with a token. A link from another website must have no effect. */
class ProtectedActionsTest extends FunctionalTestCase
{
    private Team $team;
    private User $admin;
    private array $content;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = $this->fixtures->team('Alpha');
        $this->admin = $this->fixtures->user('admin@example.org', $this->team, true);
        $this->content = $this->teamContent($this->team, $this->admin);
        $this->loginAs($this->admin);
    }

    /** name of the object, page with the button, address of the action */
    public static function disableActions(): array
    {
        return [
            'contact' => ['kontakt', '/kontakt/edit?id=%d', '/kontakt/disable?id=%d'],
            'process' => ['process', '/vvt/edit?id=%d', '/vvt/disable?id=%d'],
            'tom' => ['tom', '/tom/edit?tom=%d', '/tom/disable?id=%d'],
            'policy' => ['policy', '/policy/edit?id=%d', '/policy/disable?id=%d'],
            'form' => ['form', '/forms/edit?id=%d', '/forms/disable?id=%d'],
            'data transfer' => ['transfer', '/datenweitergabe/edit?id=%d', '/datenweitergabe/disable?id=%d'],
            'task' => ['task', '/task/edit?id=%d', '/task/disable?id=%d'],
            'report' => ['report', '/report/edit?id=%d', '/report/delete?id=%d'],
        ];
    }

    /** @dataProvider disableActions */
    public function testDisable(string $name, string $page, string $action): void
    {
        $object = $this->content[$name];
        $before = $object->getActiv();
        $action = sprintf($action, $object->getId());

        self::assertSame(405, $this->get($action), 'A link must not work.');
        self::assertSame(403, $this->post($action), 'A form without token must not work.');
        self::assertSame(403, $this->post($action, ['_token' => 'wrong']));
        self::assertEquals($before, $this->reload($object)->getActiv());

        $this->pressButton(sprintf($page, $object->getId()), $action);
        self::assertNotEquals($before, $this->reload($object)->getActiv());
    }

    public static function deleteActions(): array
    {
        return [
            'software config' => ['config', '/software/edit?id=%2$d', '/software/config/delete?config=%1$d', 'software'],
            'question' => ['question', '/questionnaire/question/details/%1$d', '/questionnaire/question/delete/%1$d', 'question'],
        ];
    }

    /** @dataProvider deleteActions */
    public function testDelete(string $name, string $page, string $action, string $pageObject): void
    {
        $object = $this->content[$name];
        $ids = [$object->getId(), $this->content[$pageObject]->getId()];
        $action = vsprintf($action, $ids);

        self::assertSame(405, $this->get($action));
        self::assertSame(403, $this->post($action));
        self::assertNotNull($this->reload($object));

        $id = $object->getId();
        $this->pressButton(vsprintf($page, $ids), $action);
        $this->em->clear();
        self::assertNull($this->em->find($object::class, $id));
    }

    public function testMakingSomebodyAdminNeedsTheButton(): void
    {
        $member = $this->fixtures->user('member@example.org', $this->team);
        $action = sprintf('/team_mitglieder/admin?memberId=%d&teamId=%d', $member->getId(), $this->team->getId());

        self::assertSame(405, $this->get($action));
        self::assertSame(403, $this->post($action));
        self::assertFalse($this->reload($member)->hasAdminRole());

        $this->pressButton('/team_mitglieder', $action);
        self::assertTrue($this->reload($member)->hasAdminRole());
    }

    public function testRemoveMember(): void
    {
        $member = $this->fixtures->user('member@example.org', $this->team);
        $action = sprintf('/team_mitglieder/remove?memberId=%d&teamId=%d&type=odc', $member->getId(), $this->team->getId());

        self::assertSame(405, $this->get($action));
        self::assertSame(403, $this->post($action));
        $this->pressButton('/team_mitglieder', $action);
        self::assertFalse($this->reload($member)->hasTeam($this->em->find(Team::class, $this->team->getId())));
    }

    public function testDeletionConceptChecksItsToken(): void
    {
        $concept = $this->content['concept'];
        $action = sprintf('/loeschkonzept/%d/delete', $concept->getId());

        $this->post($action);
        self::assertTrue($this->reload($concept)->getActiv());
        $this->pressButton(sprintf('/loeschkonzept/%d/details', $concept->getId()), $action);
        self::assertFalse($this->reload($concept)->getActiv());
    }

    private function pressButton(string $page, string $action): void
    {
        self::assertSame(200, $this->get($page));
        $form = $this->client->getCrawler()->filter(sprintf('form[action="%s"]', $action));
        self::assertGreaterThan(0, $form->count(), "No button for $action on $page");
        $token = $form->first()->filter('input[name=_token]')->attr('value');
        self::assertLessThan(400, $this->post($action, ['_token' => $token]), $this->lastError);
    }
}
