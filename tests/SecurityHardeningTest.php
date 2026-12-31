<?php

namespace App\Tests;

use App\Controller\CronController;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\DompdfBundle\Factory\DompdfFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

class SecurityHardeningTest extends KernelTestCase
{
    private function sanitize(string $html): string
    {
        return self::getContainer()->get(HtmlSanitizerInterface::class)->sanitize($html);
    }

    public function testFormattingSurvivesSanitizing(): void
    {
        $html = '<div>Zweck <strong>fett</strong> <em>kursiv</em></div><ul><li>Punkt</li></ul><h1>Titel</h1>';
        self::assertSame($html, $this->sanitize($html));
    }

    public function testLongTextsAreNotTruncated(): void
    {
        self::assertSame(100000, strlen($this->sanitize(str_repeat('a', 100000))));
    }

    public function testActiveAndExternalContentIsRemoved(): void
    {
        $clean = $this->sanitize('<b onclick="x()">Hallo</b><script>x()</script><img src="https://example.com/a.png"><style>a{}</style>');
        self::assertStringContainsString('Hallo', $clean);
        foreach (['onclick', 'script', 'example.com', 'style'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $clean);
        }
    }

    public function testEmptyFieldsCanBeRendered(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertSame('', $twig->createTemplate("{{ d.x|default('')|sanitize_html }}")->render(['d' => ['x' => null]]));
    }

    public function testPdfDoesNotLoadRemoteFiles(): void
    {
        $options = self::getContainer()->get(DompdfFactoryInterface::class)->create()->getOptions();
        self::assertFalse($options->getIsRemoteEnabled());
        self::assertFalse($options->getIsPhpEnabled());
    }

    /**
     * @dataProvider cronTokens
     */
    public function testCronUrlRejectsMissingOrWrongToken(string $configured, ?string $sent): void
    {
        $_ENV['CRON_TOKEN'] = $_SERVER['CRON_TOKEN'] = $configured;
        self::bootKernel();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('getRepository');
        $controller = new CronController($em);
        $request = Request::create('/cron/akademie_update', 'GET', $sent === null ? [] : ['token' => $sent], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $locator = new class(self::getContainer()->getParameterBag()) implements \Psr\Container\ContainerInterface {
            public function __construct(private $bag) {}
            public function get(string $id): mixed { return $this->bag; }
            public function has(string $id): bool { return $id === 'parameter_bag'; }
        };
        $controller->setContainer($locator);
        $response = $controller->updateCronAkademie(
            self::getContainer()->get(\App\Service\NotificationService::class),
            $request,
            new \Psr\Log\NullLogger(),
        );
        self::assertTrue(json_decode($response->getContent(), true)['error']);
    }

    public static function cronTokens(): array
    {
        return [
            'disabled, no token' => ['', null],
            'disabled, empty token' => ['', ''],
            'wrong token' => ['right', 'wrong'],
        ];
    }
}
