<?php

namespace App\Service\da;

use App\Constants\da\StatutBcConstant;
use App\Constants\da\StatutDaConstant;
use App\Entity\da\DemandeAppro;
use App\Entity\da\DaAfficher;

/**
 * Qui peut supprimer une ligne d'article de DA ?
 * Matrice à 5 paramètres : rôle, type de DA, statut DA, statut OR, statut CDE.
 * Même principe que PermissionDaService : un rôle autorisé suffit.
 *
 * PERMISSIONS[rôle] = [
 *   'daType'  => types de DA concernés,
 *   'statuts' => [ statutDa => true | ['statutOr' => [...], 'statutCde' => [...]] ],
 * ]
 * Dans le tableau de conditions, une clé absente = tout statut accepté.
 * Statut DA absent = suppression interdite.
 */
class PermissionSuppressionLigneDaService
{
    private const TYPES_DA = [DemandeAppro::TYPE_DA_AVEC_DIT, DemandeAppro::TYPE_DA_DIRECT];

    /** Ligne pas encore commandée / pas encore partie chez le fournisseur */
    private const CDE_NON_COMMANDEE = [
        '', // pas de commande
        StatutBcConstant::STATUT_PAS_DANS_BC,
        StatutBcConstant::STATUT_A_GENERER,
        StatutBcConstant::STATUT_A_EDITER,
        StatutBcConstant::STATUT_A_SOUMETTRE_A_VALIDATION,
    ];

    private const PERMISSIONS = [
        'admin' => [
            'daType'  => self::TYPES_DA,
            'statuts' => [
                StatutDaConstant::STATUT_SOUMIS_ATE         => true,
                StatutDaConstant::STATUT_SOUMIS_APPRO       => true,
                StatutDaConstant::STATUT_AUTORISER_EMETTEUR => true,
                StatutDaConstant::STATUT_VALIDE             => ['statutCde' => self::CDE_NON_COMMANDEE],
            ],
        ],
        'appro' => [
            'daType'  => self::TYPES_DA,
            'statuts' => [
                StatutDaConstant::STATUT_SOUMIS_ATE   => true,
                StatutDaConstant::STATUT_SOUMIS_APPRO => true,
                StatutDaConstant::STATUT_VALIDE       => ['statutCde' => self::CDE_NON_COMMANDEE],
            ],
        ],
        'atelier' => [
            'daType'  => self::TYPES_DA,
            'statuts' => [
                StatutDaConstant::STATUT_SOUMIS_ATE         => true,
                StatutDaConstant::STATUT_AUTORISER_EMETTEUR => true,
            ],
        ],
        'createur_da_directe' => [
            'daType'  => [DemandeAppro::TYPE_DA_DIRECT],
            'statuts' => [
                StatutDaConstant::STATUT_SOUMIS_ATE         => true,
                StatutDaConstant::STATUT_AUTORISER_EMETTEUR => true,
            ],
        ],
    ];

    /**
     * @param string[] $roles rôles de l'utilisateur (clés de PERMISSIONS)
     */
    public function peutSupprimer(int $daType, string $statutDa, ?string $statutOr, ?string $statutCde, array $roles): bool
    {
        foreach ($roles as $role) {
            $regle = self::PERMISSIONS[$role] ?? null;
            if (!$regle || !in_array($daType, $regle['daType'], true)) continue;

            $conditions = $regle['statuts'][$statutDa] ?? false;
            if ($conditions === true) return true;
            if ($conditions === false) continue;

            if (
                (!isset($conditions['statutOr'])  || in_array((string) $statutOr, $conditions['statutOr'], true)) &&
                (!isset($conditions['statutCde']) || in_array((string) $statutCde, $conditions['statutCde'], true))
            ) {
                return true;
            }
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

    /** Construit la liste des rôles à partir des booléens habituels. */
    public static function roles(bool $estAdmin, bool $estAppro, bool $estAtelier, bool $estCreateur): array
    {
        return array_keys(array_filter([
            'admin'               => $estAdmin,
            'appro'               => $estAppro,
            'atelier'             => $estAtelier,
            'createur_da_directe' => $estCreateur,
        ]));
    }
}
