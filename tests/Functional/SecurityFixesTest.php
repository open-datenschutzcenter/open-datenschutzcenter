<?php

namespace App\Tests\Functional;

use App\Entity\{AuditTom, ClientRequest, SoftwareConfig, Team, User, VVTGrundlage, VVTPersonen, VVTRisiken};
use Symfony\Component\HttpFoundation\Request;

/** Gaps that were closed with release 4.1.0. */
class SecurityFixesTest extends FunctionalTestCase
{
    private Team $alpha;
    private Team $beta;
    private User $member;
    private array $own;
    private array $foreign;
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->fixtures->team('Alpha');
        $this->beta = $this->fixtures->team('Beta');
        $this->member = $this->fixtures->user('member@example.org', $this->alpha);
        $this->own = $this->teamContent($this->alpha, $this->member);
        $this->foreign = $this->teamContent($this->beta, $this->fixtures->user('other@example.org', $this->beta));
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        unset($_ENV['AUDIT_TEMPLATE_TEAM'], $_SERVER['AUDIT_TEMPLATE_TEAM']);
        parent::tearDown();
    }

    public function testAssistantDoesNotOpenProcessesOfOtherTeams(): void
    {
        $process = $this->foreign['process'];
        $process->setName('Geheim Beta')->setZweck('Geheimer Zweck');
        $this->em->flush();
        $this->loginAs($this->member);
        $this->choose(2, $process->getId());

        self::assertSame(200, $this->get('/assistant/step/2'), $this->lastError);
        self::assertStringNotContainsString('Geheim', $this->client->getResponse()->getContent());

        $this->submitProcess('Neu von Alpha');
        self::assertSame('Geheim Beta', $this->reload($process)->getName());
        $created = $this->em->getRepository($process::class)->findOneBy([], ['id' => 'DESC']);
        self::assertSame('Neu von Alpha', $created?->getName());
        self::assertSame($this->alpha->getId(), $created->getTeam()->getId());
    }

    public function testAssistantDoesNotOpenOrLinkOtherContentOfOtherTeams(): void
    {
        $this->foreign['transfer']->setGegenstand('Geheim Transfer');
        $this->foreign['process']->setName('Geheim Verfahren');
        $this->foreign['software']->setName('Geheim Software');
        $this->foreign['kontakt']->setFirma('Geheim Firma');
        $this->foreign['category']->setName('Geheim Kategorie');
        $this->em->flush();
        $this->loginAs($this->member);
        foreach ([0 => 'software', 1 => 'category', 2 => 'process', 3 => 'kontakt', 4 => 'transfer'] as $step => $name) {
            $this->choose($step, [$this->foreign[$name]->getId()]);
        }
        foreach ([2, 4] as $step) {
            self::assertSame(200, $this->get('/assistant/step/' . $step), $this->lastError);
            self::assertStringNotContainsString('Geheim', $this->client->getResponse()->getContent());
        }
    }

    public function testAssistantStillUsesTheChosenContentOfTheOwnTeam(): void
    {
        $this->own['process']->setName('Eigenes Verfahren');
        $this->em->flush();
        $this->loginAs($this->member);
        $this->choose(0, [$this->own['software']->getId()]);
        $this->choose(1, [$this->own['category']->getId()]);
        self::assertSame(200, $this->get('/assistant/step/2'), $this->lastError);
        self::assertSame([(string)$this->own['software']->getId()], $this->selected('software'));
        self::assertSame([(string)$this->own['category']->getId()], $this->selected('kategorien'));

        $this->choose(2, [$this->own['process']->getId()]);
        self::assertSame(200, $this->get('/assistant/step/2'));
        self::assertStringContainsString('value="Eigenes Verfahren"', $this->client->getResponse()->getContent());
        $this->submitProcess('Umbenannt');
        self::assertSame('Umbenannt', $this->reload($this->own['process'])->getName());

        $this->choose(3, [$this->own['kontakt']->getId()]);
        self::assertSame(200, $this->get('/assistant/step/4'), $this->lastError);
        self::assertSame([(string)$this->own['kontakt']->getId()], $this->selected('kontakt'));
        self::assertSame([(string)$this->own['process']->getId()], $this->selected('verfahren'));
    }

    public function testInheritedProcessesAreNotOpenedForEditing(): void
    {
        $this->alpha->setParent($this->beta);
        $this->foreign['process']->setName('Vererbt')->setInherited(true);
        $this->em->flush();
        $this->loginAs($this->member);
        $this->choose(2, [$this->foreign['process']->getId()]);
        self::assertSame(200, $this->get('/assistant/step/2'), $this->lastError);
        self::assertStringNotContainsString('value="Vererbt"', $this->client->getResponse()->getContent());
    }

    /** @dataProvider uploads */
    public function testUploadedFilesNeverRunAsPage(string $content, string $type, string $disposition): void
    {
        $dir = static::getContainer()->getParameter('kernel.project_dir') . '/data/software';
        is_dir($dir) || mkdir($dir, 0777, true);
        $this->files[] = $file = $dir . '/test-' . bin2hex(random_bytes(6)) . '.gif';
        file_put_contents($file, $content);
        $config = $this->fixtures->create(SoftwareConfig::class, ['software' => $this->own['software'], 'activ' => true, 'upload' => basename($file)]);
        $this->loginAs($this->member);

        self::assertSame(200, $this->get('/software/config/download/' . $config->getId()), $this->lastError);
        $headers = $this->client->getResponse()->headers;
        self::assertSame($type, $headers->get('Content-Type'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertStringStartsWith($disposition, $headers->get('Content-Disposition'));
        self::assertFalse($headers->hasCacheControlDirective('public'));
    }

    public static function uploads(): array
    {
        return [
            'image with script' => ["GIF89a\x01\x00\x01\x00\x80\x00\x00<script>alert(1)</script>", 'image/gif', 'inline'],
            'page' => ['<html><script>alert(1)</script></html>', 'application/octet-stream', 'attachment'],
        ];
    }

    public function testMissingUploadIsNotFound(): void
    {
        $this->loginAs($this->member);
        self::assertSame(404, $this->get('/software/config/download/' . $this->own['config']->getId()));
    }

    /** @dataProvider templateTeams */
    public function testAuditQuestionsAreOnlyCopiedFromTheTemplateTeam(bool $configured): void
    {
        $this->foreign['audit']->setFrage('Frage von Beta');
        $this->em->flush();
        $_ENV['AUDIT_TEMPLATE_TEAM'] = $_SERVER['AUDIT_TEMPLATE_TEAM'] = $configured ? (string)$this->beta->getId() : '';
        $this->loginAs($this->member);

        self::assertSame(200, $this->get('/audit-tom'), $this->lastError);
        self::assertSame($configured, str_contains($this->client->getResponse()->getContent(), '/audit-tom/clone'));
        self::assertSame(302, $this->get('/audit-tom/clone'), $this->lastError);
        self::assertSame(404, $this->get('/tom/clone'));
        $copies = array_filter(
            $this->em->getRepository(AuditTom::class)->findBy(['team' => $this->alpha->getId()]),
            static fn(AuditTom $audit): bool => $audit->getFrage() === 'Frage von Beta',
        );
        self::assertCount($configured ? 1 : 0, $copies);
    }

    public static function templateTeams(): array
    {
        return ['no template team' => [false], 'template team' => [true]];
    }

    public function testPortalMailsContainNoForeignHtml(): void
    {
        $html = '<a href="https://example.com">Müller & Söhne</a>';
        $this->alpha->setName('Verein <b>Alpha</b>');
        $request = $this->own['request'];
        $request->setTitle($html)->setName($html);
        $this->em->flush();
        $request = $this->em->find(ClientRequest::class, $request->getId());
        $twig = static::getContainer()->get('twig');
        static::getContainer()->get('request_stack')->push(Request::create('http://localhost/'));

        foreach (['Verify', 'New', 'Comment', 'CommentInternal'] as $mail) {
            $body = $twig->render("email/client/notification$mail.html.twig", ['data' => $request, 'title' => $html, 'team' => $this->alpha]);
            self::assertStringNotContainsString('<a href="https://example.com">', $body, $mail);
            self::assertStringNotContainsString('<b>Alpha</b>', $body, $mail);
            self::assertStringContainsString('&lt;a href="https://example.com"&gt;Müller &amp; Söhne', $body, $mail);
            self::assertMatchesRegularExpression('~<a href="http://localhost/client[^"]+"~', $body, $mail);
        }
    }

    public function testPortalOnlyOpensRequestsOfItsOwnTeam(): void
    {
        $request = $this->foreign['request'];
        $request->setToken('token-beta');
        $this->em->flush();
        self::assertSame(200, $this->get('/client/beta/show?token=token-beta'), $this->lastError);
        self::assertSame(302, $this->get('/client/alpha/show?token=token-beta'));
        self::assertSame(302, $this->post('/client/alpha/comment?token=token-beta'));
        $request = $this->reload($request);
        $request->setEmailValid(false);
        $this->em->flush();
        $this->get('/client/alpha/verify?token=' . $request->getUuid());
        self::assertFalse((bool)$this->reload($request)->getEmailValid());
    }

    private function choose(int $step, int|array $ids): void
    {
        $this->get('/assistant/step/' . $step);
        self::assertSame(302, $this->get('/assistant/select?' . http_build_query(['assistant_select' => $ids])), $this->lastError);
    }

    private function selected(string $field): array
    {
        return $this->client->getCrawler()->filter(sprintf('select[name*="[%s]"] option[selected]', $field))->extract(['value']);
    }

    private function submitProcess(string $name): void
    {
        foreach ([VVTGrundlage::class, VVTPersonen::class, VVTRisiken::class] as $class) {
            $this->fixtures->create($class, ['team' => $this->em->find(Team::class, $this->alpha->getId()), 'activ' => true]);
        }
        $this->get('/assistant/step/2');
        $crawler = $this->client->getCrawler()->filter('form[name=vvt]');
        $values = $crawler->form()->disableValidation()->getPhpValues();
        $values['vvt']['name'] = $name;
        foreach ($crawler->filter('select') as $select) {
            preg_match('/\[(\w+)]/', $select->getAttribute('name'), $match);
            foreach ($select->getElementsByTagName('option') as $option) {
                if ($option->getAttribute('value') !== '' && in_array($values['vvt'][$match[1]] ?? '', ['', []], true)) {
                    $values['vvt'][$match[1]] = $select->hasAttribute('multiple') ? [$option->getAttribute('value')] : $option->getAttribute('value');
                }
            }
        }
        foreach ($crawler->filter('input[type=text], textarea') as $input) {
            preg_match('/\[(\w+)]/', $input->getAttribute('name'), $match);
            $values['vvt'][$match[1]] = ($values['vvt'][$match[1]] ?? '') ?: 'x';
        }
        self::assertSame(302, $this->post('/assistant/step/2', $values), $this->lastError ?: strip_tags($this->client->getResponse()->getContent()));
    }
}
