<?php

namespace App\Tests\Functional;

use App\Entity\{User, Vorfall};
use KnpU\OAuth2ClientBundle\Client\{ClientRegistry, OAuth2ClientInterface};
use League\OAuth2\Client\Token\AccessToken;
use Stevenmaguire\OAuth2\Client\Provider\KeycloakResourceOwner;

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

    private function loginWithKeycloak(string $email, array $clientRoles): array
    {
        $clientId = static::getContainer()->getParameter('KEYCLOAK_ID');
        $keycloak = $this->createMock(OAuth2ClientInterface::class);
        $keycloak->method('getAccessToken')->willReturn(new AccessToken(['access_token' => 'token', 'id_token' => 'id']));
        $keycloak->method('fetchUserFromToken')->willReturn(new KeycloakResourceOwner([
            'sub' => 'keycloak-id', 'email' => $email, 'resource_access' => [$clientId => ['roles' => $clientRoles]],
        ]));
        $registry = $this->createMock(ClientRegistry::class);
        $registry->method('getClient')->willReturn($keycloak);
        static::getContainer()->set(ClientRegistry::class, $registry);

        self::assertSame(302, $this->get('/login/keycloak_login/check?code=x&state=y'));
        $target = $this->client->getResponse()->headers->get('Location');
        $this->em->clear();

        return [$target, $this->em->getRepository(User::class)->findOneBy(['email' => $email])->getRoles()];
    }
}
