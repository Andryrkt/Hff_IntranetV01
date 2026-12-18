<?php

namespace App\Service\da;

use App\Constants\da\StatutDaConstant;
use App\Entity\da\DemandeAppro;
use App\Entity\da\DemandeApproParent;
use App\Entity\dit\DemandeIntervention;
use App\Service\application\ApplicationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;
use App\Service\historiqueOperation\suivi\SuiviOperationService;

/**
 * Orchestre l'enregistrement d'une DA à la création : lignes, n° DAP, persist, observation, DaAfficher, mail.
 * Le contrôle de la date, le n° de DA (autoDecrement) et la redirection restent au contrôleur.
 */
class DaEnregistrementService
{
    private const NOTIFICATION = ['type' => 'success', 'message' => 'Votre demande a été enregistrée'];

    private EntityManagerInterface $em;
    private DaCreationLigneService $daCreationLigneService;
    private DaObservationService $daObservationService;
    private DaAfficherService $daAfficherService;
    private EmailDaService $emailDaService;
    private DaSoumissionValidationService $daSoumissionValidationService;

    public function __construct(
        EntityManagerInterface $em,
        DaCreationLigneService $daCreationLigneService,
        DaObservationService $daObservationService,
        DaAfficherService $daAfficherService,
        EmailDaService $emailDaService,
        DaSoumissionValidationService $daSoumissionValidationService
    ) {
        $this->em = $em;
        $this->daCreationLigneService = $daCreationLigneService;
        $this->daObservationService = $daObservationService;
        $this->daAfficherService = $daAfficherService;
        $this->emailDaService = $emailDaService;
        $this->daSoumissionValidationService = $daSoumissionValidationService;
    }

    /** DA avec DIT. */
    public function enregistrerDaAvecDit(DemandeAppro $demandeAppro, FormInterface $form, DemandeIntervention $dit, string $numDa, bool $firstCreation, string $bouton): array
    {
        $statutDal = StatutDaConstant::STATUT_DAL[$bouton];
        $demandeAppro->setNumeroDemandeAppro($numDa)->setNumeroDemandeApproMere($numDa)->setStatutDal($statutDal);

        $this->daCreationLigneService->traiterLignesAvecDit($form->get('DAL'), $demandeAppro, $numDa, $statutDal);
        $this->persisterDa($demandeAppro, $demandeAppro->getObservation(), $numDa, $firstCreation);

        $this->daAfficherService->generateDaAfficherOnCreationDa($demandeAppro, $firstCreation, $dit);

        if ($bouton === "soumissionAppro") $this->emailDaService->envoyerMailCreationDa($demandeAppro);

        return self::NOTIFICATION;
    }

    /** DA reappro mensuel. */
    public function enregistrerDaReapproMensuel(DemandeAppro $demandeAppro, string $numDa, bool $firstCreation, string $bouton): array
    {
        $this->appliquerAgenceServiceDebiteur($demandeAppro);

        $statutDal = StatutDaConstant::STATUT_DAL[$bouton];
        $demandeAppro
            ->setNumeroDemandeAppro($numDa)
            ->setNumeroDemandeApproMere($numDa)
            ->setDetailDal($demandeAppro->getDetailDal() ?? '-')
            ->setStatutDal($statutDal);

        $this->daCreationLigneService->traiterLignesReappro($demandeAppro, $numDa, $statutDal);
        $this->persisterDa($demandeAppro, $demandeAppro->getObservation(), $numDa, $firstCreation);

        $this->daAfficherService->generateDaAfficherOnCreationDa($demandeAppro, $firstCreation);

        if ($bouton === "soumissionAppro") $this->emailDaService->envoyerMailCreationDa($demandeAppro);

        return self::NOTIFICATION;
    }

    /** DA reappro ponctuel : enregistre les quantités puis déclenche la validation (PDF, DocuWare, soumission). */
    public function enregistrerDaReapproPonctuel(DemandeAppro $demandeAppro): array
    {
        $numDa = $demandeAppro->getNumeroDemandeAppro();

        SuiviOperationService::suivre('Enregistrement de la DA', function () use ($demandeAppro, $numDa) {
            $this->daCreationLigneService->traiterLignesReappro($demandeAppro, $numDa, StatutDaConstant::STATUT_VALIDE);
            $this->persisterDa($demandeAppro, $demandeAppro->getObservation(), $numDa, false);
        });

        SuiviOperationService::suivre('Mise à jour da_afficher', function () use ($numDa) {
            $this->daAfficherService->ajouterDansTableAffichageParNumDa($numDa, true, StatutDaConstant::STATUT_DW_A_VALIDE);
        });

        SuiviOperationService::suivre('PDF de la DA', function () use ($demandeAppro, $numDa) {
            $history = new DaConsumptionHistory();
            $dateRange = $history->getLast13MonthsDateRange();
            $monthsList = $history->getMonthsList($dateRange['start'], $dateRange['end']);
            $data = $history->getHistoriqueConsommation($demandeAppro, $dateRange, $monthsList);

            $this->daSoumissionValidationService->creationPDFReappro($demandeAppro, $this->daObservationService->getObservations($numDa), $monthsList, $data);
        });

        SuiviOperationService::suivre('DocuWare', function () use ($numDa) {
            $this->daSoumissionValidationService->copyPDFToDWReapproPonctuel($numDa);
        });

        SuiviOperationService::suivre('Base de données (DA soumise à validation)', function () use ($demandeAppro) {
            $this->daSoumissionValidationService->ajouterDansDaSoumisAValidation($demandeAppro);
        });

        return ['type' => 'success', 'message' => 'La DA a été enregistrée et soumise à validation'];
    }

    /** DA achat (parent). */
    public function enregistrerDaParent(DemandeApproParent $demandeApproParent, FormInterface $form, string $numDa, bool $firstCreation, string $bouton): array
    {
        $this->appliquerAgenceServiceDebiteur($demandeApproParent);

        $statutDal = StatutDaConstant::STATUT_DAL[$bouton];
        $demandeApproParent
            ->setNumeroDemandeAppro($numDa)
            ->setDetailDal($this->normaliserDetail($demandeApproParent->getDetailDal()))
            ->setStatutDal($statutDal);

        $this->daCreationLigneService->traiterLignesParent($form->get('demandeApproParentLines'), $numDa, $statutDal);
        $this->persisterDa($demandeApproParent, $demandeApproParent->getObservation(), $numDa, $firstCreation);

        $this->daAfficherService->generateDaAfficherOnCreationDaParent($demandeApproParent, $firstCreation);

        if ($bouton === "soumissionAppro") $this->emailDaService->envoyerMailCreationDaParent($demandeApproParent);

        return self::NOTIFICATION;
    }

    /** @param DemandeAppro|DemandeApproParent $da */
    private function appliquerAgenceServiceDebiteur($da): void
    {
        $da
            ->setAgenceDebiteur($da->getDebiteur()['agence'])
            ->setServiceDebiteur($da->getDebiteur()['service'])
            ->setAgenceServiceDebiteur($da->getAgenceDebiteur()->getCodeAgence() . '-' . $da->getServiceDebiteur()->getCodeService());
    }

    /** Normalise \r\n et \r isolés vers \n, puis réduit 3+ sauts de ligne consécutifs à 2. */
    private function normaliserDetail(?string $detail): string
    {
        $detail = preg_replace('/\r\n|\r/', "\n", (string) $detail);

        return preg_replace('/\n{3,}/', "\n\n", trim($detail));
    }

    /**
     * Met à jour la dernière id (1re création), persiste la DA et insère l'observation si elle existe.
     *
     * @param DemandeAppro|DemandeApproParent $da
     */
    private function persisterDa($da, ?string $observation, string $numDa, bool $firstCreation): void
    {
        if ($firstCreation) {
            (new ApplicationService($this->em))->mettreAJourDerniereIdApplication('DAP', $numDa);
        }

        $this->em->persist($da);
        $this->em->flush();

        if ($observation) $this->daObservationService->insertionObservation($numDa, $observation);
    }
}
