<?php

namespace App\Tests\Functional;

use App\Entity\{Settings, Team, User, Vorfall};
use KnpU\OAuth2ClientBundle\Client\{ClientRegistry, OAuth2ClientInterface};
use League\OAuth2\Client\Token\AccessToken;
use Stevenmaguire\OAuth2\Client\Provider\KeycloakResourceOwner;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class LoginAndEncryptionTest extends FunctionalTestCase
{
    public function testPagesNeedALogin(): void
    {
        foreach (['/', '/vvt', '/bericht/vvt', '/client-requests', '/manage_settings'] as $page) {
            self::assertSame(302, $this->get($page), $page);
            self::assertStringEndsWith('/login', $this->client->getResponse()->headers->get('Location'), $page);
        }
    }

    public function testKeycloakLogin(): void
    {
        $team = $this->fixtures->team('Alpha');
        $user = $this->fixtures->user('kim@example.org', $team);

        self::assertSame(['/', ['ROLE_USER']], $this->loginWithKeycloak('kim@example.org', []));
        self::assertSame('keycloak-id', $this->reload($user)->getKeycloakId());
        self::assertSame(200, $this->get('/vvt'));
        self::assertSame(302, $this->get('/manage_teams'), 'Only super admins manage teams.');
    }

    public function testSuperAdminRoleComesFromKeycloak(): void
    {
        $this->fixtures->user('kim@example.org', $this->fixtures->team('Alpha'));
        [, $roles] = $this->loginWithKeycloak('kim@example.org', ['odc-super-admin']);
        self::assertContains('ROLE_ADMIN', $roles);
        self::assertSame(200, $this->get('/manage_teams'));
    }

    public function testEncryptedFieldsAreUnreadableInTheDatabase(): void
    {
        $team = $this->fixtures->team('Alpha');
        $incident = $this->fixtures->create(Vorfall::class, ['team' => $team, 'user' => $this->fixtures->user('a@example.org', $team), 'fakten' => 'Laptop gestohlen']);

        $stored = $this->em->getConnection()->fetchOne('SELECT fakten FROM vorfall WHERE id = ?', [$incident->getId()]);
        self::assertStringNotContainsString('Laptop', $stored);
        self::assertStringEndsWith('<ENC>', $stored);
        self::assertSame('Laptop gestohlen', $this->reload($incident)->getFakten());
    }

    /** @dataProvider keycloakGroups */
    public function testAdminRoleEndsWithTheKeycloakGroup(array $data, array $roles, array $teams, array $admin): void
    {
        $this->mapGroups(Settings::KEYCLOAK_GROUP_MAPPING);
        $alpha = $this->fixtures->team('Alpha');
        $beta = $this->fixtures->team('Beta');
        $user = $this->fixtures->user('kim@example.org', $alpha, true);
        $beta->addAdmin($user);
        $this->em->flush();

        $this->loginWithKeycloak('kim@example.org', $roles, $data);
        $user = $this->reload($user);
        self::assertSame($teams, $this->names($user->getTeams()));
        self::assertSame($admin, $this->names($user->getAdminRoles()));
    }

    public static function keycloakGroups(): array
    {
        return [
            'one group left' => [['groups' => ['Alpha']], [], ['Alpha'], ['Alpha']],
            'no group left' => [['groups' => []], [], [], []],
            'Keycloak leaves out the list if it is empty' => [[], [], [], []],
            'super admins keep their roles' => [['groups' => ['Alpha']], ['odc-super-admin'], ['Alpha', 'Beta'], ['Alpha', 'Beta']],
        ];
    }

    /** @dataProvider apiAnswers */
    public function testTeamsOfTheGroupServiceAreRemovedAgain(?array $divisions, array $teams, array $admin): void
    {
        $this->mapGroups(Settings::API_GROUP_MAPPING);
        $user = $this->fixtures->user('kim@example.org', $this->fixtures->team('Manuell'), true);
        foreach (['Nord', 'Süd'] as $name) {
            $team = $this->fixtures->create(Team::class, ['name' => $name, 'slug' => $name, 'activ' => true, 'immutable' => true]);
            $user->addTeam($team);
            $team->addAdmin($user);
        }
        $this->em->flush();
        $answer = $divisions === null ? new MockResponse('', ['http_code' => 500]) : new MockResponse(json_encode([
            'groups' => array_map(static fn(string $name): array => ['divisionKey' => $name, 'parentKey' => null, 'displayName' => $name], ['Nord', 'Süd']),
            'roles' => array_map(static fn(string $name): array => ['id' => 'CHANGEME', 'divisionKey' => $name], $divisions),
        ]));
        static::getContainer()->set('group.client', new MockHttpClient($answer, 'http://localhost'));

        $this->loginWithKeycloak('kim@example.org', [], ['CHANGEME' => 'u1']);
        $user = $this->reload($user);
        self::assertSame($teams, $this->names($user->getTeams()));
        self::assertSame($admin, $this->names($user->getAdminRoles()));
    }

    public static function apiAnswers(): array
    {
        return [
            'one group left' => [['Nord'], ['Manuell', 'Nord'], ['Manuell', 'Nord']],
            'no group left' => [[], ['Manuell'], ['Manuell']],
            'service not available' => [null, ['Manuell', 'Nord', 'Süd'], ['Manuell', 'Nord', 'Süd']],
        ];
    }

    private function mapGroups(int $mapping): void
    {
        $this->em->createQuery('DELETE FROM ' . Settings::class)->execute();
        $this->fixtures->create(Settings::class, ['groupMapping' => $mapping]);
    }

    private function names(iterable $teams): array
    {
        $names = array_map(static fn(Team $team): string => $team->getName(), [...$teams]);
        sort($names);

        return $names;
    }

    private function loginWithKeycloak(string $email, array $clientRoles, array $data = []): array
    {
        $clientId = static::getContainer()->getParameter('KEYCLOAK_ID');
        $keycloak = $this->createMock(OAuth2ClientInterface::class);
        $keycloak->method('getAccessToken')->willReturn(new AccessToken(['access_token' => 'token', 'id_token' => 'id']));
        $keycloak->method('fetchUserFromToken')->willReturn(new KeycloakResourceOwner([
            'sub' => 'keycloak-id', 'email' => $email, 'resource_access' => [$clientId => ['roles' => $clientRoles]],
        ] + $data));
        $registry = $this->createMock(ClientRegistry::class);
        $registry->method('getClient')->willReturn($keycloak);
        static::getContainer()->set(ClientRegistry::class, $registry);

        self::assertSame(302, $this->get('/login/keycloak_login/check?code=x&state=y'));
        $target = $this->client->getResponse()->headers->get('Location');
        $this->em->clear();

        return [$target, $this->em->getRepository(User::class)->findOneBy(['email' => $email])->getRoles()];
    }
}
