<?php

namespace App\Tests\Functional;

use App\Entity\{ClientComment, ClientRequest, Team};
use App\Service\ClientPasswordHasher;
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
    }

    public function testNewRequestStoresNoReadablePassword(): void
    {
        self::assertSame(200, $this->get('/client/alpha/new'));
        $form = $this->client->getCrawler()->filter('form[name=client_request]')->form([
            'client_request[title]' => 'Auskunft', 'client_request[name]' => 'Kim', 'client_request[email]' => 'kim@example.org',
            'client_request[password]' => self::PASSWORD, 'client_request[description]' => 'Bitte um Auskunft', 'client_request[gdpr]' => '1',
        ]);
        $this->client->submit($form);
        self::assertTrue($this->client->getResponse()->isRedirect(), (string)$this->client->getCrawler()->filter('form')->text(''));

        $request = $this->em->getRepository(ClientRequest::class)->findOneBy(['email' => 'kim@example.org']);
        self::assertStringStartsWith('$', $request->getPassword());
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
        self::assertSame(302, $this->get('/client/alpha/verify?token=' . $request->getUuid()), $this->lastError);
        self::assertTrue($this->reload($request)->getEmailValid());
        self::assertEmailCount(2);
    }

    private function request(string $password, bool $valid = true): ClientRequest
    {
        return $this->fixtures->create(ClientRequest::class, [
            'team' => $this->team, 'activ' => 1, 'open' => true, 'emailValid' => $valid, 'email' => 'person@example.org', 'password' => $password,
        ]);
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
