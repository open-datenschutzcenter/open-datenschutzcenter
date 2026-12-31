<?php

namespace App\Controller;

use App\DataTypes\ParticipationStateTypes;
use App\Entity\AkademieBuchungen;
use App\Entity\Participation;
use App\Repository\AkademieBuchungenRepository;
use App\Service\AkademieService;
use App\Service\SecurityService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\DompdfBundle\Wrapper\DompdfWrapper;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\ParamConverter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/akademie', name: 'akademie')]
class AkademieController extends BaseController
{


    public function __construct(
        private readonly TranslatorInterface $translator,
        private EntityManagerInterface       $em,
    )
    {
    }

    #[Route(path: '/kurs', name: '_kurs')]
    public function academyLesson(
        Request                     $request,
        SecurityService             $securityService,
        AkademieBuchungenRepository $academyBillingRepository,
    ): Response
    {
        $team = $this->getUser()->getAkademieUser();
        $today = new DateTime();
        $buchung = $academyBillingRepository->find($request->get('kurs'));

        if (!$securityService->teamCheck($team) || $buchung?->getUser() !== $this->getUser()) {
            return $this->redirectToRoute('akademie');
        }

        if ($buchung->getZugewiesen() < $today) {
            if ($buchung->getStart() == null) {
                $buchung->setStart($today);
            }
            if (!$buchung->getAbgeschlossen()) {
                $buchung->setFinishedID(md5(uniqid()));
            }

            $this->em->persist($buchung);
            $this->em->flush();

            return $this->render('akademie/kurs.html.twig', [
                'kurs' => $buchung->getKurs(),
                'buchung' => $buchung,
            ]);
        }

        return $this->redirectToRoute('akademie');
    }

    #[Route(path: '/kurs/zertifikat/{id}', name: '_kurs_zertifikat')]
    #[ParamConverter(data: 'billing', class: AkademieBuchungen::class, options: ['mapping' => ['id' => 'id']])]
    public function academyLessonCertificate(
        AkademieBuchungen $billing,
        DompdfWrapper     $wrapper,
    ): Response
    {
        if ($billing->getUser() !== $this->getUser()) {
            return $this->redirectToRoute('akademie');
        }

        //Abfrage, ob der Kurs abgeschlossen ist
        if ($billing->getParticipations()[0]?->isPassed()) {
            // Retrieve the HTML generated in our twig file
            $html = $this->renderView('bericht/zertifikatAkademie.html.twig', [
                'daten' => $billing,
                'team' => $this->getUser()->getAkademieUser(),
                'user' => $this->getUser(),
            ]);

            //Generate PDF File for Download
            $response = $wrapper->getStreamResponse($html, $this->translator->trans(id: 'certificate', domain: 'academy'));
            return $response;
        }

        return $this->redirectToRoute('akademie');
    }

    #[Route(path: '/kurs/finish', name: '_kurs_finish')]
    public function academyLessonFinish(
        Request                     $request,
        SecurityService             $securityService,
        AkademieBuchungenRepository $academyBillingRepository,
        AkademieService             $academyService,
    ): Response
    {
        $team = $this->getUser()->getAkademieUser();

        $buchung = $academyBillingRepository->findOneBy(['finishedID' => $request->get('id')]);

        if (!$securityService->teamCheck($team) || $buchung?->getUser() !== $this->getUser()) {
            return $this->redirectToRoute('akademie');
        }

        // Courses with a questionnaire are finished by passing it.
        if ($buchung->getParticipations()->isEmpty()) {
            $academyService->finish($buchung);
        }

        return $this->redirectToRoute('akademie');
    }

    #[Route(path: '', name: '')]
    public function index(
        SecurityService             $securityService,
        AkademieBuchungenRepository $bookingRepository
    ): Response
    {
        $team = $this->getUser()->getAkademieUser();

        if (!$securityService->teamCheck($team)) {
            return $this->redirectToRoute('dashboard');
        }

        $bookings = $bookingRepository->findMyBuchungenByUser($this->getUser());
        return $this->render('akademie/index.html.twig', [
            'buchungen' => $bookings,
            'currentTeam' => $team,
            'today' => new DateTime(),
        ]);
    }
}
