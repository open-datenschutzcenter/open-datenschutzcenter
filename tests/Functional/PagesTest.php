<?php

namespace App\Tests\Functional;

/** Opens the pages of the application, so that a page that crashes is noticed before the release. */
class PagesTest extends FunctionalTestCase
{
    /** {name} is replaced with the id of the object of that name, see FunctionalTestCase::teamContent(). */
    private const PAGES = [
        '/', '/akademie', '/akademie/kurs?kurs={booking}', '/assign', '/assistant', '/assistant/step/0', '/assistant/step/1',
        '/audit-tom', '/audit-tom/new', '/audit-tom/edit?tom={audit}', '/auftragsverarbeitung', '/auftragsverarbeitung/new',
        '/bericht', '/bericht/akademie', '/bericht/audit', '/bericht/audit?activ=1', '/bericht/audit?open=1', '/bericht/audit?id={audit}',
        '/bericht/backupconcept', '/bericht/revoceryconcept', '/bericht/weitergabe?art=1', '/bericht/weitergabe?art=2',
        '/bericht/weitergabe?id={transfer}', '/bericht/loeschkonzept', '/bericht/reports', '/bericht/global_tom',
        '/bericht/vorfall', '/bericht/vorfall?id={incident}', '/bericht/policy', '/bericht/policy?id={policy}',
        '/bericht/request', '/bericht/request?id={request}', '/bericht/software', '/bericht/software?id={software}',
        '/bericht/tom', '/bericht/tom?id={tom}', '/bericht/vvt', '/bericht/vvt?id={process}', '/bericht/vvt?all=1', '/bericht/vvt?min=1',
        '/client-requests', '/client-requests/show?id={request}', '/client-requests/edit?id={request}', '/client-requests/internalNote?id={request}',
        '/datenweitergabe', '/datenweitergabe/new', '/datenweitergabe/edit?id={transfer}', '/datenweitergabe/edit?id={order}',
        '/dsfa', '/dsfa/new?vvt={process}', '/dsfa/edit?dsfa={dsfa}', '/ext-dsb', '/external', '/ext_team_dsb',
        '/forms', '/forms/new', '/forms/edit?id={form}', '/kontakt', '/kontakt/neu', '/kontakt/edit?id={kontakt}',
        '/kurs/new', '/kurs/edit?id={course}', '/kurs/anmelden?id={course}', '/akademie/admin',
        '/loeschkonzept/', '/loeschkonzept/new', '/loeschkonzept/{concept}/edit', '/loeschkonzept/{concept}/details',
        '/vvtdatenkategorie/', '/vvtdatenkategorie/new', '/vvtdatenkategorie/edit/{category}', '/vvtdatenkategorie/show/{category}',
        '/policies', '/policy/new', '/policy/edit?id={policy}', '/questionnaire/create', '/questionnaire/edit/{questionnaire}',
        '/questionnaire/details/{questionnaire}', '/questionnaire/question/create/{questionnaire}', '/questionnaire/question/edit/{question}',
        '/questionnaire/question/details/{question}', '/report', '/report/new', '/report/edit?id={report}',
        '/software', '/software/new', '/software/edit?id={software}', '/software/config?id={software}',
        '/task/new', '/task/edit?id={task}', '/task/edit?id={task}&edit=1', '/tasks',
        '/team_abteilungen', '/team_custom', '/team_edit', '/team_mitglieder', '/manage_teams', '/manage_settings',
        '/tom', '/tom/new', '/tom/edit?tom={tom}', '/vorfall', '/vorfall/new', '/vorfall/edit?id={incident}',
        '/vvt', '/vvt/new', '/vvt/edit?id={process}', '/client/alpha', '/client/alpha/new',
    ];

    /** @dataProvider roles */
    public function testNoPageCrashes(string $role): void
    {
        $team = $this->fixtures->team('Alpha');
        $users = [
            'admin' => $this->fixtures->user('admin@example.org', $team, true),
            'member' => $this->fixtures->user('member@example.org', $team),
            'super' => $this->fixtures->user('super@example.org', $team, true, ['ROLE_ADMIN']),
            'noAcademy' => $this->fixtures->user('academy@example.org', $team, true, [], null),
            'noTeam' => $this->fixtures->user('new@example.org', null),
        ];
        $content = $this->teamContent($team, $users['admin']);
        $this->loginAs($users[$role]);

        self::assertSame([], $this->crashes($this->ids($content)));
    }

    public static function roles(): array
    {
        return [
            'team admin' => ['admin'], 'team member' => ['member'], 'super admin' => ['super'],
            'admin without academy' => ['noAcademy'], 'user without team' => ['noTeam'],
        ];
    }

    public function testUnknownIdsDoNotCrash(): void
    {
        $team = $this->fixtures->team('Alpha');
        $admin = $this->fixtures->user('admin@example.org', $team, true);
        $unknown = array_fill_keys(array_keys($this->ids($this->teamContent($team, $admin))), 0);
        $this->loginAs($admin);

        self::assertSame([], $this->crashes($unknown));
    }

    public function testContentOfOtherTeamsIsNotShown(): void
    {
        $owner = $this->fixtures->user('owner@example.org', $alpha = $this->fixtures->team('Alpha'), true);
        $stranger = $this->fixtures->user('stranger@example.org', $this->fixtures->team('Beta'), true);
        $ids = $this->ids($this->teamContent($alpha, $owner));
        $this->loginAs($stranger);

        $shown = [];
        foreach (self::PAGES as $page) {
            if (str_contains($page, '{') && $this->get(strtr($page, $ids)) === 200) {
                $shown[] = $page;
            }
        }

        self::assertSame([], $shown);
    }

    /** @param array<string, object> $content */
    private function ids(array $content): array
    {
        $ids = [];
        foreach ($content as $name => $object) {
            $ids['{' . $name . '}'] = $object->getId();
        }

        return $ids;
    }

    private function crashes(array $ids): array
    {
        $crashes = [];
        foreach (self::PAGES as $page) {
            $status = $this->get(strtr($page, $ids));
            if ($status >= 500) {
                $crashes[] = trim($status . ' ' . $page . ' ' . $this->lastError);
            }
        }

        return $crashes;
    }
}
