<?php

namespace App\Model\da;

use App\Model\Model;
use App\Entity\da\DemandeAppro;
use App\Constants\da\StatutBcConstant;
use App\Constants\da\StatutDaConstant;
use App\Constants\da\StatutOrConstant;
use App\Constants\da\StatutActionConstant;

class DaAfficherModel extends Model
{
    /**
     * Récupère le statut fiable (dernière version de DaAfficher) + classe de couleur d'affichage d'une DA,
     * ainsi que l'acteur et l'action à faire correspondants.
     *
     * @return array{action:string,statutDa:string,classStatutDa:string}
     */
    public function getStatutEtActionAffichage(string $numDa, string $demandeur): array
    {
        $action = [];
        $statutDa = $typeDa = $statutOr = $statutBc = null;

        $sql = "SELECT DISTINCT
                    da.da_type_id AS type_da,
                    da.statut_dal AS statut_da,
                    da.statut_or  AS statut_or,
                    da.statut_cde AS statut_bc
                FROM da_afficher da
                JOIN (
                    SELECT numero_demande_appro, max(numero_version) AS max_version
                    FROM da_afficher
                    GROUP BY numero_demande_appro
                ) m  ON da.numero_demande_appro = m.numero_demande_appro
                    AND da.numero_version = m.max_version
                WHERE da.numero_demande_appro = '$numDa'";

        $result = $this->connexion->query($sql);

        $firstRow = $lastRow = $rowPasDansOR = null;

        while ($row = odbc_fetch_array($result)) {
            $row = $this->convertDataSqlServerToUTF8($row);
            $firstRow ??= $row;
            $lastRow = $row;

            if (($row['statut_bc'] ?? null) === StatutBcConstant::STATUT_PAS_DANS_OR) {
                $rowPasDansOR = $row;
            }

            $isCasSimple = (int) $row['type_da'] != DemandeAppro::TYPE_DA_AVEC_DIT
                || $row['statut_da'] !== StatutDaConstant::STATUT_VALIDE
                || $row['statut_or'] !== StatutOrConstant::STATUT_VALIDE;

            if ($isCasSimple) {
                $chosenRow = $row;
                break;
            }
        }

        $chosenRow ??= $rowPasDansOR ?? $lastRow;

        $typeDa   = isset($chosenRow['type_da']) ? (int) $chosenRow['type_da'] : null;
        $statutDa = $chosenRow['statut_da'];
        $statutOr = $chosenRow['statut_or'];
        $statutBc = $chosenRow['statut_bc'];

        $action = StatutActionConstant::getAction($statutDa, $typeDa, $demandeur, $statutOr, $statutBc);

        return [
            'action'        => $action["action"] ?: "-",
            'statutDa'      => $statutDa,
            'classStatutDa' => StatutDaConstant::getCssClassDa($statutDa),
        ];
    }

    /**
     * Récupère la timeline complète d'une DA par étape.
     * Pour chaque étape il retourne le statut de la DA, sa date de création, date de demande, 
     * numéro d'or, statut d'or, date de mise à jour du statut d'or et statut de commande.
     *
     * @return array<int,array{statutDal:?string,dateCreation:?\DateTimeInterface,dateDemande:?\DateTimeInterface,numeroOr:?string,statutOr:?string,dateMajStatutOr:?\DateTimeInterface,statutCde:?string}>
     */
    public function getDaLifecycleSteps(string $numDa): array
    {
        $sql = "SELECT DISTINCT da.statut_dal, da.date_creation, da.date_demande, da.numero_or, da.statut_or, da.date_maj_statut_or, da.statut_cde
                FROM da_afficher da
                WHERE da.numero_demande_appro='$numDa'
                ORDER BY da.date_creation";

        $stmt = $this->connexion->query($sql);

        $results = [];
        while ($row = odbc_fetch_array($stmt)) {
            $row = $this->convertDataSqlServerToUTF8($row);

            $results[] = [
                'statutDal'       => $row['statut_dal'],
                'dateCreation'    => $row['date_creation'] ? new \DateTime($row['date_creation']) : null,
                'dateDemande'     => $row['date_demande'] ? new \DateTime($row['date_demande']) : null,
                'numeroOr'        => $row['numero_or'],
                'statutOr'        => $row['statut_or'],
                'dateMajStatutOr' => $row['date_maj_statut_or'] ? new \DateTime($row['date_maj_statut_or']) : null,
                'statutCde'       => $row['statut_cde']
            ];
        }

        return $results;
    }

    /** 
     * Réupère un cycle d'OR
     * 
     * @param string $numDa
     * 
     * @return array{numeroOr:string,statut:string,date:?\DateTimeInterface}
     */
    public function getORLifeCycleSteps(string $numDa): array
    {
        $sql = "SELECT TOP 1 
            da.numero_or, 
            da.statut_or, 
            CAST(da.date_maj_statut_or AS DATE) as date_maj,
            GREATEST(dodr.date_validation_finale_or, dodr.date_fin_validation_ca, dodr.date_fin_validation_dt, dodr.date_fin_validation_ci, dodr.date_fin_validation_fleet_m) AS date_validation_dw
        FROM da_afficher da 
            JOIN DW_Ordre_De_Reparation dodr ON da.numero_or = dodr.numero_or AND da.numero_version_or_maj_statut = dodr.numero_version
            WHERE da.numero_demande_appro = '$numDa'
            AND da.numero_or IS NOT NULL
            AND da.numero_or <> ''
            AND da.numero_version = (SELECT max(da2.numero_version) FROM da_afficher da2 WHERE da.numero_demande_appro=da2.numero_demande_appro)";

        $row = $this->convertDataSqlServerToUTF8(odbc_fetch_array($this->connexion->query($sql)));

        if (empty($row)) return [];

        $date = $row["date_validation_dw"] ?? $row["date_maj"];

        return [
            "numeroOr" => $row["numero_or"],
            "statut"   => $row["statut_or"],
            "date"     => $date ? new \DateTime($date) : null,
        ];
    }

    /**
     * Récupère la date de validation (dernière version) d'une DA directe dans DW_DA_Direct.
     */
    public function getDateValidationDaDirect(string $numDa): ?\DateTime
    {
        $sql = "SELECT TOP 1 date_validation_da 
                FROM DW_DA_Direct 
                WHERE numero_da_dir = '$numDa' 
                ORDER BY id_da_dir DESC";

        $row = odbc_fetch_array($this->connexion->query($sql));

        return $row && $row['date_validation_da'] ? new \DateTime($row['date_validation_da']) : null;
    }

    /**
     * Récupère, pour chaque numéro de BC de la dernière version d'une DA, les étapes clés
     * du cycle de vie du BC (génération IPS, validation DW, envoi fournisseur Intranet, réception, livraison) en une seule requête groupée.
     *
     * @return array<string,array{dateCreationBc:?\DateTimeInterface,dateValidationBc:?\DateTimeInterface,dateEnvoiFournisseur:?\DateTimeInterface,dateReceptionArticle:?\DateTimeInterface,dateDerniereReception:?\DateTimeInterface,situationCde:string}>
     */
    public function getBcLifecycleSteps(string $numDa, int $daTypeId): array
    {
        $sitCdeMap = [
            'TOUS_LIVRES'         => StatutBcConstant::STATUT_TOUS_LIVRES,
            'PARTIELLEMENT_LIVRE' => StatutBcConstant::STATUT_PARTIELLEMENT_LIVRE,
            'PARTIELLEMENT_DISPO' => StatutBcConstant::STATUT_PARTIELLEMENT_DISPO,
            'COMPLET_NON_LIVRE'   => StatutBcConstant::STATUT_COMPLET_NON_LIVRE
        ];

        $sql = "--sql
        WITH da_derniere_version AS (
            SELECT MAX(numero_version) AS max_version
            FROM da_afficher
            WHERE numero_demande_appro = '$numDa'
        ),
        bc_derniere_version AS (
            SELECT
                b.numero_bca,
                b.date_validation
            FROM DW_BC_Appro b
            INNER JOIN (
                SELECT numero_bca, MAX(numero_version) AS max_version
                FROM DW_BC_Appro
                WHERE numero_da = '$numDa'
                GROUP BY numero_bca
            ) m
                ON  m.numero_bca = b.numero_bca
                AND m.max_version = b.numero_version
            WHERE b.numero_da = '$numDa'
        ),
        cde_agregee AS (
            SELECT
                d.numero_cde,
                MIN(d.date_envoi_fournisseur) AS date_envoi_fournisseur,
                SUM(d.qte_dem)                AS sum_qte_dem,
                SUM(d.qte_dispo)              AS sum_qte_dispo,
                SUM(d.qte_livrer)             AS sum_qte_livrer
            FROM da_afficher d
            INNER JOIN da_derniere_version v
                ON d.numero_version = v.max_version
            WHERE   d.numero_demande_appro = '$numDa'
                AND d.numero_cde <> ''
                AND d.deleted = 0
            GROUP BY d.numero_cde
        )
        SELECT
            c.numero_cde             AS numero_cde,
            bc.date_validation       AS date_validation_bc,
            c.date_envoi_fournisseur AS date_envoi_fournisseur,
            CASE
                WHEN c.sum_qte_livrer = c.sum_qte_dem
                    THEN '{$sitCdeMap['TOUS_LIVRES']}'
                WHEN c.sum_qte_livrer > 0 AND c.sum_qte_livrer < c.sum_qte_dem
                    THEN '{$sitCdeMap['PARTIELLEMENT_LIVRE']}'
                WHEN c.sum_qte_livrer = 0 AND c.sum_qte_dispo > 0 AND c.sum_qte_dispo < c.sum_qte_dem
                    THEN '{$sitCdeMap['PARTIELLEMENT_DISPO']}'
                WHEN c.sum_qte_dispo = c.sum_qte_dem
                    THEN '{$sitCdeMap['COMPLET_NON_LIVRE']}'
                ELSE ''
            END AS situation_cde
        FROM cde_agregee c
        LEFT JOIN bc_derniere_version bc
            ON bc.numero_bca = c.numero_cde
        ORDER BY c.numero_cde ASC";

        $result = $this->connexion->query($sql);

        $bcLifecycleIPS = $this->getBcLifecycleIPS($numDa, $daTypeId);

        $donnees = [];

        while ($row = odbc_fetch_array($result)) {
            $numCde = $row['numero_cde'];
            $bcInfo = $bcLifecycleIPS[$numCde] ?? null;
            $dateDerniereReception = $bcInfo['derniere_reception'] ?? null;

            $donnees[$numCde] = [
                'dateCreationBc'        => $bcInfo['date_creation_bc_ips'] ?? null,
                'dateValidationBc'      => $row['date_validation_bc'] ? new \DateTime($row['date_validation_bc']) : null,
                'dateEnvoiFournisseur'  => $row['date_envoi_fournisseur'] ? (new \DateTime($row['date_envoi_fournisseur']))->modify('today') : null,
                'dateReceptionArticle'  => $bcInfo['premiere_reception'] ?? null,
                'dateDerniereReception' => $dateDerniereReception && $row['situation_cde'] ? $dateDerniereReception : null,
                'situationCde'          => $dateDerniereReception && $row['situation_cde'] ? $row['situation_cde'] : "",
            ];
        }

        return $donnees;
    }

    /**
     * Récupère, pour chaque numéro de BC de la dernière version d'une DA, les étapes clés
     * du cycle de vie du BC dans IPS.
     *
     * @return array<string,array{date_creation_bc_ips:?\DateTimeInterface,premiere_reception:?\DateTimeInterface,derniere_reception:?\DateTimeInterface}>
     */
    private function getBcLifecycleIPS(string $numDa, int $daTypeId): array
    {
        if (in_array($daTypeId, [DemandeAppro::TYPE_DA_REAPPRO_MENSUEL, DemandeAppro::TYPE_DA_REAPPRO_PONCTUEL])) return [];

        $statement = "--sql
        WITH cde_ips AS (
            SELECT
            fcde_numcde AS num_bc,
            fcde_date AS date_creation_bc_ips
            FROM {$this->dbIps}:Informix.frn_cde
            WHERE fcde_cdeext = '$numDa'
        ),
        livraisons AS (
            SELECT
            fllf_numcde AS num_bc,
            MIN(fliv_datel) AS premiere_reception,
            MAX(fliv_datel) AS derniere_reception
            FROM {$this->dbIps}:Informix.frn_llf
            INNER JOIN {$this->dbIps}:Informix.frn_liv
            ON  fliv_numliv = fllf_numliv
            AND fliv_soc = fllf_soc
            AND fliv_succ = fllf_succ
            GROUP BY fllf_numcde
        )
        SELECT
            c.num_bc,
            c.date_creation_bc_ips,
            l.premiere_reception,
            l.derniere_reception
        FROM cde_ips c
        LEFT JOIN livraisons l ON c.num_bc = l.num_bc";

        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);

        $donnees = [];

        foreach ($data as $row) {
            $donnees[$row['num_bc']] = [
                'date_creation_bc_ips' => $row['date_creation_bc_ips'] ? new \DateTime($row['date_creation_bc_ips']) : null,
                'premiere_reception'   => $row['premiere_reception'] ? new \DateTime($row['premiere_reception'])   : null,
                'derniere_reception'   => $row['derniere_reception'] ? new \DateTime($row['derniere_reception'])   : null,
            ];
        }

        return $donnees;
    }

    /**
     * Vrai si une ligne de DA ou une observation de la DA a des pièces jointes.
     */
    public function aPiecesJointes(string $numDa): bool
    {
        $numDa = str_replace("'", "''", $numDa);
        $sql = "SELECT TOP 1 1 AS ok FROM Demande_Appro_L
                WHERE numero_demande_appro = '$numDa'
                AND file_names IS NOT NULL AND CAST(file_names AS VARCHAR(MAX)) <> '[]'
                UNION ALL
                SELECT TOP 1 1 FROM da_observation
                WHERE numero_da = '$numDa'
                AND file_names IS NOT NULL AND CAST(file_names AS VARCHAR(MAX)) <> '[]'";

        return (bool) odbc_fetch_array($this->connexion->query($sql));
    }

    public function countObservations(string $numDa): int
    {
        $numDa = str_replace("'", "''", $numDa);
        $result = $this->connexion->query("SELECT COUNT(*) AS nb FROM da_observation WHERE numero_da = '$numDa'");
        $row = odbc_fetch_array($result);

        return (int) ($row['nb'] ?? 0);
    }

    public function checkLivraisonPartielle(string $numDa, string $numCde): bool
    {
        $sql = "SELECT DISTINCT
                    dabc.numero_livraison 
                FROM da_soumission_facture_bl dabc
                WHERE dabc.numero_demande_appro = '$numDa'
                AND dabc.numero_cde = '$numCde'
                AND dabc.code_societe = 'HF'";

        $allLivraisonSoumis = array_column($this->retournerResult28($sql), 'numero_livraison');

        if (empty($allLivraisonSoumis)) return false;

        $conditionNumLivraison = "AND fllf_numliv IN ('" . implode("', '", $allLivraisonSoumis) . "')";
        $statement = "SELECT
                        CASE 
                            WHEN c.qte_commandee IS NULL THEN TRIM('inconnu')
                            WHEN c.qte_commandee = NVL(l.qte_livree, 0) THEN TRIM('tous_livre')
                            ELSE TRIM('partiel_livre') 
                        END AS statut
                    FROM (
                        SELECT SUM(fcdl_qte) AS qte_commandee
                        FROM Informix.frn_cdl
                        WHERE fcdl_numcde = '$numCde'
                            AND fcdl_soc  = 'HF'
                    ) c,
                    (
                        SELECT SUM(fllf_qteliv) AS qte_livree
                        FROM Informix.frn_llf
                        WHERE fllf_numcde = '$numCde'
                            AND fllf_soc    = 'HF'
                            $conditionNumLivraison
                    ) l";

        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);

        return ($data[0]['statut'] ?? "-") === 'partiel_livre';
    }
}
