<?php

namespace App\Mapper\Da;

use App\Constants\da\RouteConstant;
use App\Constants\da\StatutActionConstant;
use App\Constants\da\StatutBcConstant;
use App\Constants\da\StatutDaConstant;
use App\Service\da\DaIconService;
use App\Dto\Da\DaAfficherDto;
use App\Entity\da\DaAfficher;
use App\Entity\da\DaSoumissionBc;
use App\Entity\da\DemandeAppro;
use App\Model\da\DaAfficherModel;
use App\Model\da\DaSoumissionFacBlModel;
use App\Service\da\PermissionDaService;
use App\Service\Admin\UrlIdCipher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Markup;

class DaAfficherMapper
{
    private UrlGeneratorInterface $router;
    private PermissionDaService $permissionDaService;
    private DaIconService $daIconService;
    private EntityManagerInterface $em;
    private UrlIdCipher $urlIdCipher;
    private DaAfficherModel $daAfficherModel;
    private array $indicateursDa = [];

    public function __construct(
        UrlGeneratorInterface $router,
        EntityManagerInterface $em,
        UrlIdCipher $urlIdCipher
    ) {
        $this->em = $em;
        $this->router = $router;
        $this->permissionDaService = new PermissionDaService();
        $this->daIconService = new DaIconService();
        $this->urlIdCipher = $urlIdCipher;
        $this->daAfficherModel = new DaAfficherModel();
    }

    public function map(DaAfficher $data, array $options = []): DaAfficherDto
    {
        $estAdmin           = $options['estAdmin'] ?? false;
        $estAppro           = $options['estAppro'] ?? false;
        $estCreateur        = $options['estCreateur'] ?? false;
        $estAtelier         = $options['estAtelier'] ?? false;
        $codeAgenceUser     = $options['codeAgenceUser'] ?? null;
        $codeServiceUser    = $options['codeServiceUser'] ?? null;
        $agenceServiceIndex = $options['agenceServiceIndex'] ?? [];
        $slugRedirect       = $options['redirect'] ?? "-";

        $isListCdeFrn       = $slugRedirect === RouteConstant::SLUG_LISTE_CDE_FRN;

        $dto = new DaAfficherDto();
        $dto->id = $data->getId();
        $dto->objet = $data->getObjetDal();
        $dto->numeroLigne = $data->getNumeroLigne();
        $dto->numDaParent = $data->getNumeroDemandeApproMere();
        $dto->estPrepaVente = $data->getDit() !== null && $data->getDit()->estPrepaVente();
        $dto->numeroDemandeAppro = $data->getNumeroDemandeAppro();
        $dto->dateFinSouhaite = $data->getDateFinSouhaite() ? $data->getDateFinSouhaite()->format('d/m/Y') : 'N/A';
        $dto->artConstp = $data->getArtConstp();
        $dto->artRefp = $data->getArtRefp();
        $dto->artDesi = $data->getArtDesi();
        $dto->dateLivraisonPrevue = $data->getDateLivraisonPrevue() ? $data->getDateLivraisonPrevue()->format('d/m/Y') : 'N/A';
        $dto->estDalr = $data->getEstDalr();
        $dto->estAppro = $estAppro;

        // type de DA
        $dto->datype = $data->getDatypeId();
        $dto->daViaOR = $dto->datype === DemandeAppro::TYPE_DA_AVEC_DIT;
        $dto->daDirect = $dto->datype === DemandeAppro::TYPE_DA_DIRECT;
        $dto->daReapproMensuel = $dto->datype === DemandeAppro::TYPE_DA_REAPPRO_MENSUEL;
        $dto->daParent = $dto->datype === DemandeAppro::TYPE_DA_PARENT;

        // Icônes
        $dto->daTypeIcon = $this->getTypeDaIcon($dto->datype);
        $dto->allIcons = $this->daIconService->getAllIcons();
        if ($dto->daTypeIcon !== '') {
            // cache par DA : une même DA a plusieurs lignes
            $numDa = $dto->numeroDemandeAppro;
            $this->indicateursDa[$numDa] ??= [
                $this->daAfficherModel->aPiecesJointes($numDa),
                $this->daAfficherModel->countObservations($numDa),
            ];
            [$dto->aPiecesJointes, $dto->nbObservations] = $this->indicateursDa[$numDa];
        }
        $safeIconSuccess = new Markup('<i class="fas fa-check text-success"></i>', 'UTF-8');
        $safeIconXmark   = new Markup('<i class="fas fa-xmark text-danger"></i>', 'UTF-8');
        $safeIconBan     = new Markup('<i class="fas fa-ban text-muted"></i>', 'UTF-8');
        $dto->estFicheTechnique = $data->getEstFicheTechnique() ? $safeIconSuccess : $safeIconXmark;

        // Jours dispo
        $dto->joursDispo = $data->getJoursDispo();
        $dto->styleJoursDispo = ($dto->joursDispo < 0) ? 'text-danger' : '';

        // demandeur
        $dto->demandeur = $data->getDemandeur();
        $dto->dateDemande = $data->getDateDemande() ? $data->getDateDemande()->format('d/m/Y') : null;

        // Consultateur
        $dto->codeAgenceUser = $codeAgenceUser;
        $dto->codeServiceUser = $codeServiceUser;

        // QTE
        $dto->qteDem = $data->getQteDem() ?: '-';
        $dto->qteEnAttent = $data->getQteEnAttent() ?: '-';
        $dto->qteDispo = $data->getQteDispo() ?: '-';
        $dto->qteLivrer = $data->getQteLivrer() ?: '-';

        // Fournisseur
        $dto->numeroFournisseur = $data->getNumeroFournisseur();
        $dto->nomFournisseur = $data->getNomFournisseur();
        $dto->envoyeFrn = $data->getStatutCde() === StatutBcConstant::STATUT_BC_ENVOYE_AU_FOURNISSEUR;

        // OR
        $dto->numeroOr = $dto->daDirect || $dto->daParent ? null : $data->getNumeroOr();
        $dto->datePlannigOr = $dto->daViaOR ? ($data->getDatePlannigOr() ? $data->getDatePlannigOr()->format('d/m/Y') : null) : $safeIconBan;
        $dto->statutOr = $data->getStatutOr();
        if ($dto->datype == DemandeAppro::TYPE_DA_AVEC_DIT && !empty($dto->statutOr)) {
            $dto->statutOr = "OR - " . $dto->statutOr;
        }

        // Cde
        $dto->numeroCde = $data->getNumeroCde();
        $dto->positionBc = $data->getNumeroLigne();
        $dto->statutCde = !$estAppro && in_array($data->getStatutCde(), StatutBcConstant::STATUT_BC_EN_COURS) ? StatutBcConstant::BC_EN_COURS : $data->getStatutCde();
        $dto->statutDaSoumissionBc = $this->getStatutDaSoumissionBc($dto->numeroCde, $data->getCodeSociete());

        // acteur et action à faire
        if (!empty($agenceServiceIndex)) {
            $agServEmetteur = $agenceServiceIndex["{$data->getAgenceEmetteur()}-{$data->getServiceEmetteur()}"] ?? "N/A";
            $action = StatutActionConstant::getAction($data->getStatutDal(), $dto->datype, "{$agServEmetteur} — {$dto->demandeur}", $data->getStatutOr(), $data->getStatutCde());
            $dto->actionActeur = $action['acteur'];
            $dto->actionLibelle = $action['libelle'];
        }

        // DAL
        $dto->statutDal = !$estAppro && in_array($data->getStatutDal(), StatutDaConstant::STATUT_TRAITEMENT_APPRO) ? StatutDaConstant::TRAITEMENT_APPRO : $data->getStatutDal();
        $dto->verouille = $dto->datype === DemandeAppro::TYPE_DA_REAPPRO_PONCTUEL ? true : $this->permissionDaService->estDaVerrouillee(
            $dto->datype,
            $dto->statutDal,
            $dto->statutOr,
            $estAdmin,
            $estAppro,
            $estAtelier,
            $estCreateur
        );

        // DIT
        $dto->numeroDemandeDit = $dto->daViaOR ? $data->getNumeroDemandeDit() : $safeIconBan;
        $dto->niveauUrgence = $dto->daReapproMensuel ? $safeIconBan : $data->getNiveauUrgence();

        // Calculs de droits & URLs (Actions & URLs)
        $this->computeRightsAndUrls($dto, $data, $safeIconBan, $estAdmin, $estAppro, $estAtelier, $slugRedirect);

        // HTML Attributes
        $dto->tdNumCdeAttributes = $this->prepareTdNumCdeAttributes($dto);

        if ($isListCdeFrn) $dto->styleClickableCell = $dto->envoyeFrn ? 'clickable-td' : '';
        else $dto->styleClickableCell =
            in_array($data->getStatutDal(), StatutDaConstant::TRAITER_APPRO_LIST)
            && ($dto->daViaOR || $dto->daDirect)
            ? 'clickable-td'
            : '';

        $dto->tdCheckboxAttributes = $this->getCheckboxAttributes($dto, $isListCdeFrn);
        $dto->aDtLivPrevAttributes = $this->getADtLivPrevAttributes($dto);
        $dto->aArtDesiAttributes = $this->getAArtDesiAttributes($dto);
        $dto->ddpCloture = $this->getDdpStatutCloture($dto);

        // DDP
        $demandePaiementRepository = $options['demandePaiementRepository'] ?? null;

        if ($demandePaiementRepository  && $dto->numeroDemandeAppro) {
            $dto->statutCompta = $demandePaiementRepository->getDernierStatutDddp($dto->numeroCde, $dto->numeroDemandeAppro);
        } else {
            $dto->statutCompta = null;
        }

        return $dto;
    }

    public function mapList(array $data, array $options = []): array
    {
        $datasPrepared = [];
        foreach ($data as $item) {
            $datasPrepared[] = $this->map($item, $options);
        }
        return $datasPrepared;
    }

    private function computeRightsAndUrls(DaAfficherDto $dto, DaAfficher $item, Markup $safeIconBan,  bool $estAdmin, bool $estAppro, bool $estAtelier, string $slugRedirect): void
    {
        $dto->ajouterDA = $dto->daViaOR && ($estAtelier || $estAdmin);
        $statutDASupprimable = [StatutDaConstant::STATUT_EN_COURS_CREATION, StatutDaConstant::STATUT_SOUMIS_APPRO, StatutDaConstant::STATUT_SOUMIS_ATE, StatutDaConstant::STATUT_AUTORISER_EMETTEUR, StatutDaConstant::STATUT_VALIDE];
        $dto->supprimable = in_array($dto->statutDal, $statutDASupprimable) && ($dto->daViaOR || $dto->daDirect);
        $dto->demandeDevis = ($estAppro || $estAdmin) && $dto->statutDal === StatutDaConstant::STATUT_SOUMIS_APPRO && ($dto->daViaOR || $dto->daDirect);
        $dto->centrale = (!$dto->daViaOR) ? $item->getDesiCentrale() : $safeIconBan;
        $dto->statutValide = $item->getStatutDal() === StatutDaConstant::STATUT_VALIDE;

        // URLs optimisées : On ne génère que ce qui est nécessaire
        $daEntity = $item->getDemandeAppro();
        $parametres = [
            'daId'           => $daEntity ? ['id' => $daEntity->getId()] : [],
            'daToken'        => $daEntity ? ['token' => $this->urlIdCipher->encrypt((string) $daEntity->getId())] : [],
            'daParentId'     => $item->getDemandeApproParent() ? ['id' => $item->getDemandeApproParent()->getId()] : [],
            'daId-0-ditId'   => $item->getDit() ? ['daId' => 0, 'ditId' => $item->getDit()->getId()] : [],
            'daId-ditId'     => $daEntity && $item->getDit() ? ['daId' => $daEntity->getId(), 'ditId' => $item->getDit()->getId()] : [],
            'numDa-numLigne' => ['numDa' => $item->getNumeroDemandeAppro(), 'ligne' => $item->getNumeroLigne()],
        ];

        // URL Detail
        if ($parametres["daToken"]) {
            $dto->urlDetail = isset(RouteConstant::DETAIL[$dto->datype]) ? $this->router->generate(RouteConstant::DETAIL[$dto->datype], array_merge($parametres["daToken"], ['redirect' => $slugRedirect])) : '#';
        } else {
            $dto->urlDetail = '#';
        }

        // URL Creation (seulement si nécessaire)
        if ($dto->ajouterDA) {
            $ditEntity = $item->getDit();
            $paramsDit = $ditEntity ? ['daId' => 0, 'ditId' => $ditEntity->getId()] : null;
            $dto->urlCreation = ($paramsDit && isset(RouteConstant::CREATION[$dto->datype])) ? $this->router->generate(RouteConstant::CREATION[$dto->datype], $paramsDit) : '#';
        } else {
            $dto->urlCreation = '#';
        }

        // URL Delete (seulement si nécessaire)
        if ($dto->supprimable) {
            $dto->urlDelete = isset(RouteConstant::DELETE[$dto->datype]) ? $this->router->generate(RouteConstant::DELETE[$dto->datype], ['numDa' => $dto->numeroDemandeAppro, 'ligne' => $dto->positionBc]) : '#';
        } else {
            $dto->urlDelete = '#';
        }

        if (in_array($dto->statutDal, [StatutDaConstant::STATUT_EN_COURS_CREATION, StatutDaConstant::STATUT_AUTORISER_EMETTEUR]) && isset(RouteConstant::CREATION[$dto->datype])) {
            $params = ($dto->datype == DemandeAppro::TYPE_DA_AVEC_DIT) ? $parametres['daId-ditId']
                : (($dto->datype == DemandeAppro::TYPE_DA_PARENT) ? $parametres['daParentId'] : ($dto->datype == DemandeAppro::TYPE_DA_REAPPRO_MENSUEL ? $parametres['daId'] : $parametres['daToken']));
            $dto->urlProposition = $this->router->generate(RouteConstant::CREATION[$dto->datype], $params);
        } else {
            $params = in_array($dto->datype, [DemandeAppro::TYPE_DA_AVEC_DIT, DemandeAppro::TYPE_DA_DIRECT, DemandeAppro::TYPE_DA_REAPPRO_MENSUEL])
                ? $parametres['daToken']
                : (($dto->datype == DemandeAppro::TYPE_DA_PARENT) ? $parametres['daParentId'] : $parametres['daId']);
            $dto->urlProposition = isset(RouteConstant::PROPOSITION[$dto->datype]) ? $this->router->generate(RouteConstant::PROPOSITION[$dto->datype], $params) : '#';
        }

        // URL Demande Devis
        $dto->urlDemandeDevis = $daEntity ? $this->router->generate('api_da_demande_devis_en_cours', $parametres["daId"]) : '#';
    }

    private function prepareTdNumCdeAttributes(DaAfficherDto $dto): array
    {
        if (empty($dto->numeroCde)) {
            return ['class' => 'text-center'];
        }

        return [
            'class'             => 'text-center commande-cellule commande',
            'data-commande-id'  => $dto->numeroCde,
            'data-statut-bc'    => $dto->statutCde,
            'data-position-cde' => $dto->positionBc,
            'data-type-da'      => $dto->datype,
            'data-num-da'       => $dto->numeroDemandeAppro,
            'data-num-or'       => $dto->numeroOr,
            'data-statut-cde'   => $dto->statutDaSoumissionBc,
        ];
    }

    private function getCheckboxAttributes(DaAfficherDto $dto, bool $isListCdeFrn): array
    {
        return [
            'class'                     => !$isListCdeFrn && !$dto->styleClickableCell ? 'd-none' : "modern-checkbox",
            'type'                      => 'checkbox',
            'value'                     => $dto->id,
            'data-numero-demande-appro' => $dto->numeroDemandeAppro,
            'data-numero-ligne'         => $dto->positionBc,
        ];
    }

    private function getADtLivPrevAttributes(DaAfficherDto $dto): array
    {
        return [
            'href' => '#',
            "data-bs-toggle" => "modal",
            "data-bs-target" => "#dateLivraison",
            "data-numero-cde" => $dto->numeroCde,
            "data-date-actuelle" => $dto->dateLivraisonPrevue ?? '',
        ];
    }

    private function getAArtDesiAttributes(DaAfficherDto $dto): array
    {
        return [
            'href'              => $dto->urlProposition,
            'class'             => 'designation-btn',
            'data-numero-ligne' => $dto->numeroLigne,
            'data-numero-da'    => $dto->numeroDemandeAppro,
            'target'            => $dto->urlProposition === '#' ? '_self' : '_blank'
        ];
    }

    private function getTypeDaIcon($typeId): string
    {
        $daIcons = [
            DemandeAppro::TYPE_DA_AVEC_DIT         => $this->daIconService->getIconDaAvecDIT(),
            DemandeAppro::TYPE_DA_DIRECT           => $this->daIconService->getIconDaDirect(),
            DemandeAppro::TYPE_DA_REAPPRO_MENSUEL  => $this->daIconService->getIconDaReapproMensuel(),
            DemandeAppro::TYPE_DA_REAPPRO_PONCTUEL => $this->daIconService->getIconDaReapproPonctuel(),
            DemandeAppro::TYPE_DA_PARENT           => ''
        ];

        return $daIcons[$typeId] ?? (string) new Markup('<i class="fas fa-ban text-muted"></i>', 'UTF-8');
    }

    private function getDdpStatutCloture(DaAfficherDto $dto): array
    {
        return [
            'href' => '#',
            "data-bs-toggle" => "modal",
            "data-bs-target" => "#ddpCloture",
            "data-numero-cde" => $dto->numeroCde,
            "data-numero-da" => $dto->numeroDemandeAppro,
            "data-montant-commande" => $this->getTotalMontantCommande($dto->numeroCde),
        ];
    }

    /** DDPL */
    private function getTotalMontantCommande($numCde): float
    {
        $daSoumissionFacBlModel = new DaSoumissionFacBlModel();
        $totalMontantCommande = $daSoumissionFacBlModel->getMontantCde((int)$numCde);
        if ($totalMontantCommande) return (float)$totalMontantCommande['montant_total_cde_ht'];

        return 0;
    }

    private function getStatutDaSoumissionBc(?string $numCde, ?string $codeSociete): ?string
    {
        $daSoumissionBcRepository = $this->em->getRepository(DaSoumissionBc::class);
        return $daSoumissionBcRepository->getStatut($numCde, $codeSociete);
    }
}
