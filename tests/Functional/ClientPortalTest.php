<?php

namespace App\Tests\Functional;

use App\Entity\{ClientComment, ClientRequest, Team};
use App\Service\{ClientPasswordHasher, ClientRequestService};
use DoctrineMigrations\Version20261231120000;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;

class ClientPortalTest extends FunctionalTestCase
{
    private const PASSWORD = 'Mein Paßwort 123';
    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = $this->fixtures->team('Alpha');
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testNewRequestStoresNoReadablePassword(): void
    {
        self::assertSame(200, $this->get('/client/alpha/new'));
        $form = $this->client->getCrawler()->filter('form[name=client_request]')->form([
            'client_request[title]' => 'Auskunft', 'client_request[name]' => 'Kim', 'client_request[email]' => 'kim@example.org',
            'client_request[password]' => self::PASSWORD, 'client_request[description]' => 'Bitte um Auskunft', 'client_request[gdpr]' => '1',
        ]);
        $this->client->submit($form);
        self::assertSame('/client/alpha', $this->client->getResponse()->headers->get('Location'), 'The address could belong to someone else.');
        self::assertEmailCount(1);

        $request = $this->em->getRepository(ClientRequest::class)->findOneBy(['email' => 'kim@example.org']);
        self::assertStringStartsWith('$', $request->getPassword());
        self::assertEmailHtmlBodyContains(self::getMailerMessage(), $request->getUuid());
        $this->get('/client/alpha');
        $page = $this->client->getResponse()->getContent();
        self::assertStringContainsString('Ihre Anfrage ist gespeichert', $page);
        self::assertStringNotContainsString($request->getUuid(), $page);

        self::assertFalse($this->login($request, self::PASSWORD), 'The address is not confirmed yet.');
        self::assertSame(302, $this->get('/client/alpha/show?token=' . $request->getToken()));
        $this->confirm($request);
        self::assertSame(302, $this->get('/client/alpha/show?token=' . $request->getToken()), 'Confirming creates a new token.');
        self::assertTrue($this->login($request, self::PASSWORD));
        self::assertFalse($this->login($request, 'falsch'));
    }

    public function testOldPasswordsKeepWorkingWithoutMigration(): void
    {
        $request = $this->request(sha1(self::PASSWORD));
        self::assertFalse($this->login($request, 'falsch'));
        self::assertTrue($this->login($request, self::PASSWORD));
        self::assertStringStartsWith('$', $this->reload($request)->getPassword(), 'The hash is replaced at login.');
        self::assertTrue($this->login($request, self::PASSWORD));
    }

    public function testMigrationProtectsOldPasswordsAndKeepsThemWorking(): void
    {
        $request = $this->request(sha1(self::PASSWORD));
        $new = $this->request((new ClientPasswordHasher())->hash('neu'));
        $connection = $this->em->getConnection();
        require_once dirname(__DIR__, 2) . '/src/Migrations/Version20261231120000.php';
        $migration = new Version20261231120000($connection, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters());
        }

        $stored = $this->reload($request)->getPassword();
        self::assertStringNotContainsString(sha1(self::PASSWORD), $stored);
        self::assertStringStartsWith('sha1:$', $stored);
        self::assertFalse($this->login($request, sha1(self::PASSWORD)), 'The old hash itself is not a password.');
        self::assertTrue($this->login($request, self::PASSWORD));
        self::assertStringStartsWith('$', $this->reload($request)->getPassword());
        self::assertTrue($this->login($new, 'neu'));
    }

    public function testRequestIsOnlyFoundInItsOwnPortal(): void
    {
        $this->fixtures->team('Beta');
        $request = $this->request((new ClientPasswordHasher())->hash('geheim'));
        self::assertFalse($this->login($request, 'geheim', 'beta'));
        self::assertSame(302, $this->get('/client/beta/show?token=' . $request->getToken()));
        self::assertSame(200, $this->get('/client/alpha/show?token=' . $request->getToken()));
    }

    public function testCommentWithUnknownTokenDoesNotCrash(): void
    {
        self::assertSame(302, $this->post('/client/alpha/comment?token=unknown', ['client_reques_comment' => ['comment' => 'x']]));
        self::assertSame(0, $this->em->getRepository(ClientComment::class)->count([]));
    }

    public function testConfirmingTheEmailAddress(): void
    {
        $this->fixtures->user('admin@example.org', $this->team, true);
        $request = $this->request('x', false);
        self::assertSame(200, $this->get('/client/alpha/verify?token=' . $request->getUuid()), $this->lastError);
        self::assertSame(200, $this->post('/client/alpha/verify?token=' . $request->getUuid()));
        self::assertFalse($this->reload($request)->getEmailValid(), 'Opening the link alone confirms nothing.');
        $this->confirm($request);
        self::assertTrue($this->reload($request)->getEmailValid());
        self::assertEmailCount(2);
        self::assertSame(302, $this->get('/client/alpha/verify?token=' . $request->getUuid()));
    }

    public function testPasswordAttemptsAreLimited(): void
    {
        $request = $this->request((new ClientPasswordHasher())->hash('geheim'));
        $other = $this->request((new ClientPasswordHasher())->hash('neu'));
        for ($i = 0; $i < 10; $i++) {
            self::assertFalse($this->login($request, 'falsch'));
            self::assertSame(200, $this->client->getResponse()->getStatusCode());
        }
        self::assertFalse($this->login($request, 'geheim'));
        self::assertSame(429, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Zu viele Versuche', $this->client->getResponse()->getContent());
        self::assertTrue($this->login($other, 'neu'), 'Other tickets still work.');
    }

    public function testRequestsForOneAddressAreLimited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->get('/client/alpha/new');
            $this->client->submit($this->client->getCrawler()->filter('form[name=client_request]')->form([
                'client_request[title]' => 'Auskunft', 'client_request[name]' => 'Kim', 'client_request[email]' => $i % 2 ? 'Kim@example.org' : 'kim@example.org',
                'client_request[password]' => self::PASSWORD, 'client_request[description]' => 'Text', 'client_request[gdpr]' => '1',
            ]));
            self::assertSame($i < 5 ? 302 : 429, $this->client->getResponse()->getStatusCode());
        }
        self::assertSame(5, $this->em->getRepository(ClientRequest::class)->count([]));
    }

    public function testCommentIsKeptWhenTheStoredKeyIsUnusable(): void
    {
        $request = $this->request('x');
        $request->setPgp('kein Schlüssel');
        $this->em->flush();
        $request = $this->reload($request);
        self::assertTrue(static::getContainer()->get(ClientRequestService::class)->newComment($request, 'Antwort', 'Team', 1));
        self::assertSame(1, $this->em->getRepository(ClientComment::class)->count([]));
    }

    public function testPortalShowsTheTeamNameAsText(): void
    {
        $this->team->setName('<img src=x onerror=alert(1)>');
        $this->em->flush();
        self::assertSame(200, $this->get('/client/alpha'));
        self::assertStringNotContainsString('<img src=x', $this->client->getResponse()->getContent());
        self::assertStringContainsString('&lt;img src=x', $this->client->getResponse()->getContent());
    }

    private function request(string $password, bool $valid = true): ClientRequest
    {
        return $this->fixtures->create(ClientRequest::class, [
            'team' => $this->team, 'activ' => 1, 'open' => true, 'emailValid' => $valid, 'email' => 'person@example.org', 'password' => $password,
        ]);
    }

    private function confirm(ClientRequest $request): void
    {
        $this->get('/client/alpha/verify?token=' . $request->getUuid());
        $form = $this->client->getCrawler()->filter('form.action-form')->form();
        $this->em->clear();
        $this->client->submit($form);
        self::assertSame(302, $this->client->getResponse()->getStatusCode());
    }

    private function login(ClientRequest $request, string $password, string $slug = 'alpha'): bool
    {
        self::assertSame(200, $this->get('/client/' . $slug));
        $form = $this->client->getCrawler()->filter('form[name=client_request_view]')->form([
            'client_request_view[uuid]' => $request->getUuid(),
            'client_request_view[email]' => $request->getEmail(),
            'client_request_view[password]' => $password,
        ]);
        $this->em->clear();
        $this->client->submit($form);

        return str_contains((string)$this->client->getResponse()->headers->get('Location'), '/show?token=');
    }
}
