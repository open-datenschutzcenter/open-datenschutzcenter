<?php
/**
 * Created by PhpStorm.
 * User: andreas.holzmann
 * Date: 06.06.2020
 * Time: 19:01
 */

namespace App\Service;


use App\Entity\Datenweitergabe;
use App\Entity\Kontakte;
use App\Entity\Policies;
use App\Entity\Software;
use App\Entity\Team;
use App\Entity\Tom;
use App\Entity\User;
use App\Entity\VVT;
use App\Repository\DatenweitergabeRepository;
use App\Repository\KontakteRepository;
use App\Repository\PoliciesRepository;
use App\Repository\SoftwareRepository;
use App\Repository\TeamRepository;
use App\Repository\TomRepository;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class SecurityService
{
    public function __construct(
        private readonly LoggerInterface           $logger,
        private readonly TranslatorInterface       $translator,
        private readonly TeamRepository            $teamRepository,
        private readonly DatenweitergabeRepository $transferRepository,
        private readonly TomRepository             $tomRepository,
        private readonly SoftwareRepository        $softwareRepository,
        private readonly KontakteRepository        $contactRepository,
        private readonly PoliciesRepository        $policyRepository,
    )
    {
    }

    public function adminCheck(User $user, ?Team $team): bool
    {
        if (!$this->teamCheck($team)) {
            return false;
        }

        // If user is super admin
        if (in_array('ROLE_ADMIN', $user->getRoles())) {
            return true;
        }

        // If user has admin rights for this team
        if ($user->hasAdminRole($team)) {
            return true;
        }

        // Else
        $message = [
            'typ' => 'LOGIN',
            'error' => true,
            'hinweis' => $this->translator->trans(id: 'error.userIsNotTeamAdministrator', domain: 'general'),
        ];
        $this->logger->error($message['typ'], $message);
        return false;
    }

    public function superAdminCheck(User $user): bool
    {
        // If user is super admin
        if (in_array('ROLE_ADMIN', $user->getRoles())) {
            return true;
        }

        // else
        $message = [
            'typ' => 'LOGIN',
            'error' => true,
            'hinweis' => $this->translator->trans(id: 'error.userNotAuthorizedToManageTeam', domain: 'general'),
        ];
        $this->logger->error($message['typ'], $message);
        return false;
    }

    public function teamArrayDataCheck($data, $team, $user): bool
    {
        if (!$this->teamCheck($team)) {
            return false;
        }

        //Sicherheitsfunktion, dass nur eigene Daten bearbeitet werden können
        if ($data === null || !in_array($team, $data->getTeam()->toarray())) {
            $message = [
                'typ' => 'LOGIN',
                'error' => true,
                'hinweis' => $this->translator->trans(id: 'error.userNotFoundInArray', domain: 'general'),
                'user' => $user->getUsername()];
            $this->logger->error($message['typ'], $message);
            return false;
        }

        return true;
    }

    public function teamCheck($team): bool
    {
        //Sicherheitsfunktion, dass ein Team vorhanden ist
        if ($team === null) {
            $message = [
                'typ' => 'LOGIN',
                'error' => true,
                'hinweis' => $this->translator->trans(id: 'error.userWithoutTeam', domain: 'general'),
            ];
            $this->logger->error($message['typ'], $message);
            return false;
        }
        return true;
    }

    public function teamDataCheck($data, $team): bool
    {
        if (!$this->teamCheck($team)) {
            return false;
        }

        //Sicherheitsfunktion, dass nur eigene Daten bearbeitet werden können
        if ($data === null || $team !== $data->getTeam()) {
            $this->logAccessDenied($team);
            return false;
        }

        return true;
    }

    /**
     * Objects without a team are defaults for everyone. Objects of a parent team can be seen, because
     * inherited processes link to them, but they can only be changed by the team they belong to.
     */
    public function checkTeamMayView(?Team $team, ?Team $owner): bool
    {
        if (!$this->teamCheck($team)) {
            return false;
        }

        if ($owner === null || in_array($owner, $this->teamRepository->getPath($team), true)) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    /** Defaults without a team belong to everyone and are therefore not changed by a single team. */
    public function checkAdminOfOwner(User $user, ?object $data): bool
    {
        return $data !== null && $this->adminCheck($user, $data->getTeam());
    }

    public function checkTeamAccessToData($team, $data): bool
    {
        if (!$this->teamCheck($team) || $data === null) {
            return false;
        }

        $teamPath = $this->teamRepository->getPath($team);
        $dataTeam = $data->getTeam();

        if ($dataTeam === $team || in_array($dataTeam, $teamPath) && $data->isInherited()) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    public function checkTeamAccessToProcess(?VVT $process, ?Team $team): bool
    {
        if (!$this->teamCheck($team) || $process === null) {
            return false;
        }

        $teamPath = $this->teamRepository->getPath($team);
        $processTeam = $process->getTeam();

        if ($processTeam === $team || in_array($processTeam, $teamPath) && $process->isInherited()) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    public function checkTeamAccessToTransfer(?Datenweitergabe $transfer, ?Team $team): bool
    {
        if (!$this->teamCheck($team) || $transfer === null) {
            return false;
        }

        if (in_array($transfer, $this->transferRepository->findAllByTeam($team))) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    public function checkTeamAccessToTom(?Tom $tom, ?Team $team): bool
    {
        if (!$this->teamCheck($team) || $tom === null) {
            return false;
        }

        if (in_array($tom, $this->tomRepository->findAllByTeam($team))) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    public function checkTeamAccessToSoftware(?Software $software, ?Team $team): bool
    {
        if (!$this->teamCheck($team) || $software === null) {
            return false;
        }

        if (in_array($software, $this->softwareRepository->findAllByTeam($team))) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    public function checkTeamAccessToContact(?Kontakte $contact, ?Team $team): bool
    {
        if (!$this->teamCheck($team) || $contact === null) {
            return false;
        }

        if (in_array($contact, $this->contactRepository->findAllByTeam($team))) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    public function checkTeamAccessToPolicy(?Policies $policy, ?Team $team): bool
    {
        if (!$this->teamCheck($team) || $policy === null) {
            return false;
        }

        if (in_array($policy, $this->policyRepository->findAllByTeam($team))) {
            return true;
        }

        $this->logAccessDenied($team);
        return false;
    }

    private function logAccessDenied(Team $team): void {
        $message = [
            'typ' => 'LOGIN',
            'error' => true,
            'hinweis' => $this->translator->trans(id: 'error.userNotInTeamAccessDenied', domain: 'general'),
            'team' => $team->getName(),
        ];
        $this->logger->error($message['typ'], $message);
    }
}
