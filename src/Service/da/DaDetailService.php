<?php

namespace App\Service\da;

use App\Entity\da\DemandeAppro;
use App\Entity\da\DaObservation;
use App\Constants\da\StatutDaConstant;

/**
 * Orchestre le détail d'une DA : préparation de l'affichage et envoi d'une observation.
 */
class DaDetailService
{
    private DaService $daService;
    private EmailDaService $emailDaService;
    private DaObservationService $daObservationService;
    private DaAfficherService $daAfficherService;

    public function __construct(
        DaService $daService,
        EmailDaService $emailDaService,
        DaObservationService $daObservationService,
        DaAfficherService $daAfficherService
    ) {
        $this->daService = $daService;
        $this->emailDaService = $emailDaService;
        $this->daObservationService = $daObservationService;
        $this->daAfficherService = $daAfficherService;
    }

    /**
     * Enregistre une observation depuis le détail : insertion, autorisation de l'émetteur (APPRO, si coché),
     * mise à jour de DaAfficher, mail. Renvoie la notification, la redirection reste au contrôleur.
     * Pour un Reappro, le formulaire n'a pas de case « statutChange » (toujours false) : aucun changement de statut.
     */
    public function envoyerObservation(DemandeAppro $demandeAppro, DaObservation $daObservation, bool $estAppro): array
    {
        $numDa = $demandeAppro->getNumeroDemandeAppro();

        $this->daObservationService->insertionObservation($numDa, $daObservation->getObservation(), $daObservation->getFileNames());

        if ($estAppro && $daObservation->getStatutChange()) {
            $this->daService->appliquerChangementStatut($demandeAppro, StatutDaConstant::STATUT_AUTORISER_EMETTEUR);

            $this->daAfficherService->ajouterDansTableAffichageParNumDa($numDa);
        }

        $this->emailDaService->envoyerMailObservationDa($demandeAppro, $daObservation->getObservation(), $estAppro);

        return [
            'type'    => 'success',
            'message' => 'Votre observation a été enregistré avec succès.',
        ];
    }

    /**
     * Prépare les lignes DAL pour l'affichage Twig (détail).
     *
     * @param iterable $dals                lignes demande appro (DemandeApproL)
     * @param callable $supprimable         fn(numeroLigne): bool — l'utilisateur peut-il supprimer cette ligne
     */
    public function prepareDataForDisplayDetail(iterable $dals, callable $supprimable): array
    {
        $datasPrepared = [];

        foreach ($dals as $dal) {
            $datasPrepared[] = [
                "artFams1"           => $dal->getArtFams1() ?? "-",
                "artFams2"           => $dal->getArtFams2() ?? "-",
                "artRefp"            => $dal->getArtRefp() ?? "-",
                "artDesi"            => $dal->getArtDesi(),
                "nomFournisseur"     => $dal->getNomFournisseur(),
                "dateFinSouhaite"    => $dal->getDateFinSouhaite() ? $dal->getDateFinSouhaite()->format('d/m/Y') : '',
                "prixUnitaire"       => $dal->getPrixUnitaire(),
                "qteDem"             => $dal->getQteDem(),
                "commentaire"        => $dal->getCommentaire() == "" ? "-" : $dal->getCommentaire(),
                "fileNames"          => $dal->getFileNames(),
                "nomFicheTechnique"  => $dal->getNomFicheTechnique(),
                "numeroDemandeAppro" => $dal->getNumeroDemandeAppro(),
                "demandeApproLR"     => $dal->getDemandeApproLR(),
                "estFicheTechnique"  => $dal->getEstFicheTechnique(),
                "supprimable"        => $supprimable($dal->getNumeroLigne()),
                "numeroLigne"        => $dal->getNumeroLigne(),
            ];
        }

        return $datasPrepared;
    }
}
