<?php

namespace App\Tests\Functional;

use App\Entity\{AkademieBuchungen, AkademieKurse, Answer, AuditTom, ClientRequest, Datenweitergabe, DatenweitergabeGrundlagen, DatenweitergabeStand, Forms, Kontakte, Loeschkonzept, Participation, Policies, Question, Questionnaire, QuestionnaireQuestion, Report, Software, SoftwareConfig, Task, Team, Tom, User, Vorfall, VVT, VVTDatenkategorie, VVTDsfa, VVTStatus};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Runs requests against a real database. Every test works in its own transaction, which is
 * rolled back afterwards, so nothing remains and the order of the tests does not matter.
 */
abstract class FunctionalTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected Fixtures $fixtures;
    protected string $lastError = '';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->fixtures = new Fixtures($this->em);
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
        $connection->close();
        parent::tearDown();
    }

    protected function loginAs(User $user): void
    {
        $this->client->loginUser($this->em->find(User::class, $user->getId()), 'main');
    }

    protected function get(string $uri): int
    {
        return $this->request('GET', $uri);
    }

    protected function post(string $uri, array $data = []): int
    {
        return $this->request('POST', $uri, $data);
    }

    private function request(string $method, string $uri, array $data = []): int
    {
        // Every request starts with a fresh view of the database, as in production.
        $this->em->clear();
        // PDF reports write to the output, a test has no use for that.
        ob_start();
        try {
            $this->client->request($method, $uri, $data);
        } catch (\Error $e) {
            // PHP errors are not turned into an error page by the kernel, the user sees an empty page.
            $this->lastError = $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine();

            return 500;
        } finally {
            ob_end_clean();
        }
        $this->lastError = '';

        return $this->client->getResponse()->getStatusCode();
    }

    protected function reload(object $entity): ?object
    {
        $this->em->clear();

        return $this->em->find($entity::class, $entity->getId());
    }

    /**
     * One object of every kind for a team. The keys are used in the tests as "{key}" placeholders.
     *
     * @return array<string, object>
     */
    protected function teamContent(Team $team, User $user): array
    {
        $f = $this->fixtures;
        $own = ['team' => $team, 'user' => $user, 'activ' => 1];
        $c = [];

        $c['kontakt'] = $f->create(Kontakte::class, ['team' => $team, 'activ' => 1]);
        $stand = $f->create(DatenweitergabeStand::class, ['team' => $team, 'activ' => true]);
        $grundlage = $f->create(DatenweitergabeGrundlagen::class, ['team' => $team, 'activ' => true]);
        $c['transfer'] = $f->create(Datenweitergabe::class, $own + ['kontakt' => $c['kontakt'], 'stand' => $stand, 'grundlage' => $grundlage, 'art' => 1]);
        $c['order'] = $f->create(Datenweitergabe::class, $own + ['kontakt' => $c['kontakt'], 'stand' => $stand, 'grundlage' => $grundlage, 'art' => 2]);
        $c['policy'] = $f->create(Policies::class, $own + ['person' => $user]);
        $c['software'] = $f->create(Software::class, ['activ' => true] + $own);
        $c['config'] = $f->create(SoftwareConfig::class, ['software' => $c['software'], 'activ' => false]);
        $c['tom'] = $f->create(Tom::class, $own);
        $c['audit'] = $f->create(AuditTom::class, $own + ['status' => $f->auditStatus(1)]);
        $c['auditDone'] = $f->create(AuditTom::class, $own + ['status' => $f->auditStatus(4)]);
        $c['incident'] = $f->create(Vorfall::class, $own);
        $c['form'] = $f->create(Forms::class, $own);
        $c['task'] = $f->create(Task::class, $own);
        $c['report'] = $f->create(Report::class, ['activ' => true] + $own);
        $c['category'] = $f->create(VVTDatenkategorie::class, ['activ' => true] + $own);
        $c['concept'] = $f->create(Loeschkonzept::class, ['activ' => true] + $own);
        $status = $f->create(VVTStatus::class, ['team' => $team, 'activ' => true]);
        $c['process'] = $f->create(VVT::class, $own + ['status' => $status, 'userContract' => $user]);
        $c['dsfa'] = $f->create(VVTDsfa::class, ['vvt' => $c['process'], 'user' => $user, 'activ' => 1]);
        $c['request'] = $f->create(ClientRequest::class, ['team' => $team, 'activ' => 1, 'open' => true, 'emailValid' => true, 'email' => 'person@example.org']);

        $c['questionnaire'] = $f->create(Questionnaire::class, ['team' => $team]);
        $c['question'] = $f->create(Question::class, ['type' => 'radio']);
        $f->create(Answer::class, ['question' => $c['question'], 'isCorrect' => true]);
        $f->create(QuestionnaireQuestion::class, ['question' => $c['question'], 'questionnaire' => $c['questionnaire'], 'step' => 1]);
        $c['course'] = $f->create(AkademieKurse::class, ['team' => [$team], 'user' => $user, 'activ' => true, 'questionnaire' => $c['questionnaire']]);
        $c['booking'] = $f->create(AkademieBuchungen::class, ['kurs' => $c['course'], 'user' => $user, 'zugewiesen' => new \DateTime('-1 day'), 'abgeschlossen' => false]);
        $c['participation'] = $f->create(Participation::class, ['questionnaire' => $c['questionnaire'], 'academyBilling' => $c['booking'], 'state' => 'assigned']);

        return $c;
    }
}
