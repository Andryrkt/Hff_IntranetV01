<?php


namespace App\Mapper\Da\ListCdeFrn;

use App\Dto\Da\ListeCdeFrn\DaDdpaDto;
use App\Dto\Da\ListeCdeFrn\DaSituationReceptionDto;
use App\Dto\Da\ListeCdeFrn\DaSoumissionFacBlDto;
use App\Entity\da\DaSoumissionFacBl;
use App\Entity\ddp\DemandePaiement;

class DaSoumissionFacBlMapper
{
    public function map(DaSoumissionFacBlDto $dto): DaSoumissionFacBl
    {
        $daSoumissionFacBl = new DaSoumissionFacBl();
        $daSoumissionFacBl
            ->setNumeroDemandeAppro($dto->numeroDemandeAppro)
            ->setNumeroDemandeDit($dto->numeroDemandeDit)
            ->setNumeroOR($dto->numeroOR)
            ->setNumeroCde($dto->numeroCde)
            ->setCodeSociete($dto->codeSociete)
            ->setNumLiv($dto->numLiv)
            ->setStatut($dto->statutFacBl)
            ->setPieceJoint1($dto->pieceJoint1)
            ->setUtilisateur($dto->utilisateur)
            ->setNumeroVersion($dto->numeroVersionFacBl)
            ->setMontantBlFacture($dto->montantBlFacture)
            ->setMontantBlFactureTtc($dto->montantBlFactureTtc)
            ->setMontantReceptionIps($dto->montantReceptionIps)
            ->setNumeroFournisseur($dto->numeroFournisseur)
            ->setNomFournisseur($dto->nomFournisseur)
        ;

        return $daSoumissionFacBl;
    }

    public static function mapBap(DaSoumissionFacBlDto $dto): DaSoumissionFacBl
    {
        $daSoumissionFacBl = new DaSoumissionFacBl();
        $daSoumissionFacBl
            ->setNumeroDemandeAppro($dto->numeroDemandeAppro)
            ->setNumeroDemandePaiement($dto->demandePaiementDto->numeroDdp)
            ->setNumeroDemandeDit($dto->numeroDemandeDit)
            ->setNumeroOR($dto->numeroOR)
            ->setNumeroCde($dto->numeroCde)
            ->setNumLiv($dto->numLiv)
            ->setRefBlFac($dto->refBlFac)
            ->setDateBlFac($dto->dateBlFac)
            ->setDateClotLiv($dto->dateClotLiv)
            ->setStatut($dto->statutFacBl)
            ->setPieceJoint1($dto->pieceJoint1)
            ->setUtilisateur($dto->utilisateur)
            ->setNumeroVersion($dto->numeroVersionFacBl)
            ->setDateSoumissionCompta($dto->dateSoumissionCompta)
            ->setMontantBlFacture($dto->montantBlFacture)
            ->setMontantBlFactureTtc($dto->montantBlFactureTtc)
            ->setMontantReceptionIps($dto->montantReceptionIps)
            ->setNumeroFournisseur($dto->numeroFournisseur)
            ->setNomFournisseur($dto->nomFournisseur)
            ->setNumeroFactureFournisseur($dto->numeroFactureFournisseur)
            ->setEstFactureReappro($dto->estfactureReappro)
            ->setNumeroFactureReappro($dto->numerofactureReappro)
            ->setCodeSociete($dto->codeSociete)
        ;

        return $daSoumissionFacBl;
    }

    public static  function mapDdp(DaDdpaDto $ddpaDto, DemandePaiement $ddp): DaDdpaDto
    {
        $ddpaDto->numeroDdp = $ddp->getNumeroDdp();
        $ddpaDto->dateCreation = $ddp->getDateCreation();
        $ddpaDto->motif = $ddp->getMotif();
        $ddpaDto->montant = $ddp->getMontantAPayers();
        $ddpaDto->ratio = $ddpaDto->getRatio();
        $ddpaDto->statut = $ddp->getStatut();


        return $ddpaDto;
    }

    public static function mapTotalPayer($dto, float $montantTotalDejaPayer, float $ratioTotalPayer, float $montantAregulariser, float $ratioMontantARegul)
    {
        $dto->montantDejaPaye = $montantTotalDejaPayer;
        $dto->ratioMontantDejaPaye = $ratioTotalPayer;
        $dto->montantAregulariser = $montantAregulariser;
        $dto->ratioMontantARegul = $ratioMontantARegul;

        return $dto;
    }

    public static function mapReception(DaSituationReceptionDto $situRecepDto, array $reception)
    {
        $situRecepDto->const = $reception['constructeur'];
        $situRecepDto->ref = $reception['reference'];
        $situRecepDto->designation = $reception['designation'];
        $situRecepDto->qteCde = $reception['qte_cde'];
        $situRecepDto->qteReceptionnee = $reception['qte_receptionnee'];
        $situRecepDto->qteReliquat = $reception['qte_reliquat'];
        self::getStatutRecep($situRecepDto);

        return $situRecepDto;
    }

    private static function getStatutRecep($dto)
    {
        $qteCde = (int)$dto->qteCde;
        $qteReliq = (int)$dto->qteReliquat;
        $qteRecep = (int)$dto->qteReceptionnee;

        $partiellementDispo = $qteReliq !== 0 && $qteRecep > 0 && $qteCde !== $qteReliq;
        $completNonLivrer =  $qteReliq === 0 && $qteCde === $qteRecep;
        $nonReceptionner = $qteRecep === 0 && $qteCde === $qteReliq;


        if ($partiellementDispo) {
            $dto->statutRecep = 'Partiellement dispo';
            $dto->class = 'bg-info';
        } elseif ($completNonLivrer) {
            $dto->statutRecep = 'Complet non livré';
            $dto->class = 'bg-primary';
        } elseif ($nonReceptionner) {
            $dto->statutRecep = 'Non receptionné';
            $dto->class = 'bg-danger';
        } else {
            $dto->statutRecep = 'erreur';
            $dto->class = 'bg-danger';
        }
    }

    public function mapDaDdp(DaSoumissionFacBlDto $dto): DaSoumissionFacBl
    {
        $daSoumissionFacBl = new DaSoumissionFacBl();
        $daSoumissionFacBl
            ->setNumeroDemandeAppro($dto->numeroDemandeAppro)
            ->setNumeroDemandePaiement($dto->demandePaiementDto->numeroDdp)
            ->setNumeroDemandeDit(null)
            ->setNumLiv($dto->numLiv)
            ->setNumeroOR($dto->numeroOR)
            ->setNumeroCde($dto->numeroCde)
            ->setCodeSociete($dto->codeSociete)
            ->setStatut($dto->statutFacBl)
            ->setPieceJoint1($dto->pieceJoint1)
            ->setUtilisateur($dto->utilisateur)
            ->setNumeroVersion($dto->numeroVersionFacBl)
            ->setMontantBlFacture($dto->montantBlFacture)
            ->setMontantBlFactureTtc($dto->montantBlFactureTtc)
            ->setMontantReceptionIps($dto->montantReceptionIps)
        ;

        return $daSoumissionFacBl;
    }
}
