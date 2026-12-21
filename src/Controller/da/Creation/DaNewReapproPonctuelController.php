<?php

namespace App\Controller\da\Creation;

use App\Controller\Controller;
use App\Entity\da\DemandeAppro;
use App\Service\Admin\UrlIdCipher;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\da\DaEnregistrementService;
use App\Repository\da\DemandeApproRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use App\Form\da\DemandeApproReapproPonctuelFormType;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use App\Service\historiqueOperation\suivi\SuiviOperationService;

/**
 * @Route("/demande-appro")
 */
class DaNewReapproPonctuelController extends Controller
{
    private DemandeApproRepository $demandeApproRepository;
    private DaEnregistrementService $daEnregistrementService;
    private UrlIdCipher $urlIdCipher;

    public function __construct(EntityManagerInterface $em, DaEnregistrementService $daEnregistrementService)
    {
        $this->daEnregistrementService = $daEnregistrementService;
        $this->demandeApproRepository  = $em->getRepository(DemandeAppro::class);
        $this->urlIdCipher             = new UrlIdCipher;
    }

    /**
     * @Route("/new-da-reappro-ponctuel/{token}", name="da_new_reappro_ponctuel")
     */
    public function newDAReapproPonctuel(string $token, Request $request)
    {
        $id = $this->urlIdCipher->decryptInt($token);
        if (empty($id)) throw new ResourceNotFoundException();

        $demandeAppro = $this->demandeApproRepository->find($id);
        if ($demandeAppro === null) throw new ResourceNotFoundException();

        $form = $this->getFormFactory()->createBuilder(DemandeApproReapproPonctuelFormType::class, $demandeAppro, [
            'em' => $this->getEntityManager()
        ])->getForm();
        $this->traitementForm($form, $request);

        return $this->render('da/new-da-reappro-ponctuel.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    private function traitementForm($form, Request $request): void
    {
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var DemandeAppro $demandeAppro */
            $demandeAppro = $form->getData();
            $suivi = SuiviOperationService::demarrer(SuiviOperationService::TYPE_DA_CREATION_REAPPRO_PONCTUEL, $demandeAppro->getNumeroDemandeAppro());

            if ($demandeAppro->getDateFinSouhaite() < new \DateTime()) {
                $message = 'La date fin souhaitée ne peut pas être antérieure à la date du jour.';
                $this->getSessionService()->set('notification', ['type' => 'error', 'message' => $message]);
                $suivi->echecOperation($message);
            } else {
                $this->getSessionService()->set('notification', $this->daEnregistrementService->enregistrerDaReapproPonctuel($demandeAppro));
                $this->redirectToRoute("list_da", ['mes_da_a_traiter' => 0, 'page' => 1]);
            }
        }
    }
}
