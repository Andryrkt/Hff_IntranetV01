<?php

namespace App\Service\da;

use App\Constants\da\StatutBcConstant;
use App\Constants\da\StatutDaConstant;
use App\Constants\da\StatutOrConstant;
use App\Entity\da\DemandeAppro;
use App\Entity\da\DaAfficher;

/**
 * Qui peut supprimer une ligne d'article de DA ?
 * Matrice : rôle, type de DA, statut DA, statut OR / DW, statut CDE (seuls les cas autorisés sont listés).
 * Même principe que PermissionDaService : un rôle autorisé suffit.
 *
 * PERMISSIONS[rôle][type de DA][statut DA] = true                          → autorisé quel que soit le reste
 *                                          | [statut OR/DW => true         → autorisé quel que soit le statut CDE
 *                                                           | [statuts CDE autorisés]]
 * Tout ce qui n'est pas listé est interdit.
 * Le statut OR est lu tel que stocké dans da_afficher ('Validé', sans le préfixe "OR - " ajouté à l'affichage).
 */
class PermissionSuppressionLigneDaService
{
    /** DA avant subdivision (parent) et DA ponctuelle : supprimable tant que la DA n'est pas traitée */
    private const AVANT_TRAITEMENT = [
        StatutDaConstant::STATUT_SOUMIS_APPRO      => true,
        StatutDaConstant::STATUT_EN_COURS_CREATION => true,
    ];

    private const PERMISSIONS = [
        'appro' => [
            DemandeAppro::TYPE_DA_DIRECT => [
                StatutDaConstant::STATUT_DEVIS_A_RELANCER => true,
                StatutDaConstant::STATUT_VALIDE           => [
                    StatutOrConstant::STATUT_DW_VALIDEE => [
                        StatutBcConstant::STATUT_A_ENVOYER_AU_FOURNISSEUR,
                        StatutBcConstant::STATUT_A_GENERER,
                        StatutBcConstant::STATUT_A_VALIDER_DA,
                        StatutBcConstant::STATUT_BC_ENVOYE_AU_FOURNISSEUR,
                        StatutBcConstant::STATUT_NON_DISPO,
                        StatutBcConstant::STATUT_PARTIELLEMENT_LIVRE,
                    ],
                ],
            ],
            DemandeAppro::TYPE_DA_REAPPRO_PONCTUEL => self::AVANT_TRAITEMENT,
            DemandeAppro::TYPE_DA_AVEC_DIT         => [
                StatutDaConstant::STATUT_VALIDE => [
                    StatutOrConstant::STATUT_VALIDE => [
                        StatutBcConstant::STATUT_A_ENVOYER_AU_FOURNISSEUR,
                        StatutBcConstant::STATUT_A_GENERER,
                        StatutBcConstant::STATUT_A_SOUMETTRE_A_VALIDATION,
                        StatutBcConstant::STATUT_NON_DISPO,
                    ],
                ],
            ],
        ],
        'demandeur' => [
            DemandeAppro::TYPE_DA_PARENT           => self::AVANT_TRAITEMENT,
            DemandeAppro::TYPE_DA_REAPPRO_PONCTUEL => self::AVANT_TRAITEMENT,
            DemandeAppro::TYPE_DA_DIRECT           => [
                StatutDaConstant::STATUT_SOUMIS_APPRO      => [StatutOrConstant::STATUT_DW_A_MODIFIER => true],
                StatutDaConstant::STATUT_EN_COURS_CREATION => [StatutOrConstant::STATUT_DW_A_MODIFIER => true],
                StatutDaConstant::STATUT_DEMANDE_DEVIS      => true,
                StatutDaConstant::STATUT_AUTORISER_EMETTEUR => true,
                StatutDaConstant::STATUT_SOUMIS_ATE         => true,
            ],
            DemandeAppro::TYPE_DA_AVEC_DIT => [
                StatutDaConstant::STATUT_VALIDE               => [StatutOrConstant::STATUT_VIDE => true],
                StatutDaConstant::STATUT_AUTORISER_EMETTEUR   => true,
                StatutDaConstant::STATUT_SOUMIS_APPRO         => true,
                StatutDaConstant::STATUT_EN_COURS_CREATION    => true,
                StatutDaConstant::STATUT_DEMANDE_DEVIS        => true,
                StatutDaConstant::STATUT_DEVIS_A_RELANCER     => true,
                StatutDaConstant::STATUT_EN_COURS_PROPOSITION => true,
                StatutDaConstant::STATUT_SOUMIS_ATE           => true,
            ],
        ],
    ];

    /**
     * @param string[] $roles rôles de l'utilisateur (clés de PERMISSIONS)
     */
    public function peutSupprimer(int $daType, string $statutDa, ?string $statutOr, ?string $statutCde, array $roles): bool
    {
        foreach ($roles as $role) {
            $conditions = self::PERMISSIONS[$role][$daType][$statutDa] ?? null;
            if ($conditions === true) return true;
            if ($conditions === null) continue;

            $statutsCde = $conditions[(string) $statutOr] ?? null;
            if ($statutsCde === true) return true;
            if (is_array($statutsCde) && in_array((string) $statutCde, $statutsCde, true)) return true;
        }

        return false;
    }

    /** Les 4 paramètres non-rôle sont lus sur la ligne da_afficher (source unique). */
    public function peutSupprimerLigne(?DaAfficher $ligne, array $roles): bool
    {
        if (!$ligne) return false;

        return $this->peutSupprimer((int) $ligne->getDaTypeId(), (string) $ligne->getStatutDal(), $ligne->getStatutOr(), $ligne->getStatutCde(), $roles);
    }

    /**
     * Vérificateur par numéro de ligne à partir des lignes da_afficher d'une DA (dernière version).
     *
     * @param DaAfficher[] $daAffichers
     * @return callable fn(string|int $numeroLigne): bool
     */
    public function verificateurParNumeroLigne(array $daAffichers, array $roles): callable
    {
        $index = [];
        foreach ($daAffichers as $ligne) {
            $index[$ligne->getNumeroLigne()] = $ligne;
        }

        return function ($numeroLigne) use ($index, $roles) {
            return $this->peutSupprimerLigne($index[$numeroLigne] ?? null, $roles);
        };
    }

    /**
     * Construit la liste des rôles à partir des booléens habituels.
     * L'admin cumule les droits de l'appro et du demandeur (un rôle autorisé suffit : c'est l'union).
     */
    public static function roles(bool $estAdmin, bool $estAppro, bool $isDemandeur): array
    {
        return array_keys(array_filter([
            'appro'     => $estAppro || $estAdmin,
            'demandeur' => $isDemandeur || $estAdmin,
        ]));
    }
}
