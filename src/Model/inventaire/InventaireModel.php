<?php

namespace App\Model\inventaire;

use App\Model\Model;
use App\Model\Traits\ConversionModel;
use App\Controller\Traits\FormatageTrait;

class InventaireModel extends Model
{
    use ConversionModel;
    use FormatageTrait;
    use InventaireModelTrait;
    use LignesInventaireTrait;
    public function recuperationAgenceIrium()
    {
        $statement = " SELECT  trim(asuc_num) as asuc_num ,
                               trim(asuc_lib) as asuc_lib
                      FROM agr_succ
                      WHERE asuc_codsoc = 'HF'
                      AND  (ASUC_NUM like '01' 
                      or ASUC_NUM like '02' 
                      or ASUC_NUM like '10'
                       or ASUC_NUM like '20'
                       or ASUC_NUM like '30'
                       or ASUC_NUM like '40'
                       or ASUC_NUM like '50'
                       or ASUC_NUM like '60'
                       or ASUC_NUM like '92'
                       
                       )
                      order by 1
        ";
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $dataUtf8 = $this->convertirEnUtf8($data);
        return
            array_map(function ($item) {
                return [$item['asuc_num'] . '-' . $item['asuc_lib'] => $item['asuc_num']];
            }, $dataUtf8);
    }

    public function listeInventaire($criteria, string $codeSociete)
    {
        $agence = $this->agence($criteria);
        $dateD = $this->dateDebut($criteria);
        $dateF = $this->dateFin($criteria);
        $stock = $this->stock($criteria);

        // inventaires maîtres (séquence 1) correspondant aux critères
        $maitres = "SELECT ainvi_numinv FROM art_invi
                    WHERE ainvi_soc = '$codeSociete' AND ainvi_sequence = 1
                    $stock $agence $dateD $dateF
                    AND ainvi_comment NOT LIKE 'KPI STOCK%'";
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_numinv_mait IN ($maitres)");

        $statement = "SELECT
                decode(a.nb_saisie, 0, 'Non', 'Oui')                    as saisie_comptage,
                a.comptage_encours                                      as comptage_encours,
                ainvi.ainvi_numinv_mait                                 as numero_inv,
                ainvi.ainvi_date                                        as ouvert_le,
                (SELECT MAX(DATE(ladm_date)) FROM log_art_invi la
                    JOIN log_adm b ON la.ladm_id = b.ladm_id
                  WHERE la.ainvi_soc = ainvi.ainvi_soc
                    AND la.ainvi_numinv = a.dernier_numinv
                    AND la.ainvi_cloture = 'O')                         as date_clo,
                TRIM(ainvi.ainvi_comment)                               as description,
                CASE ainvi.ainvi_typinv WHEN 'D' THEN
                    (SELECT count(distinct astp_casier) FROM art_invs, art_stp
                      WHERE ainvs_soc = ainvi.ainvi_soc AND ainvs_succ = ainvi.ainvi_succ
                        AND ainvs_numinv = ainvi.ainvi_numinv AND ainvs_stktheo <> 0
                        AND astp_soc = ainvs_soc AND astp_succ = ainvs_succ
                        AND astp_constp = ainvs_constp AND astp_refp = ainvs_refp)
                ELSE
                    (SELECT count(distinct astp_casier) FROM art_invp, art_stp
                      WHERE ainvp_soc = ainvi.ainvi_soc AND ainvp_succ = ainvi.ainvi_succ
                        AND ainvp_numinv = ainvi.ainvi_numinv AND ainvp_stktheo <> 0
                        AND astp_soc = ainvp_soc AND astp_succ = ainvp_succ
                        AND astp_constp = ainvp_constp AND astp_refp = ainvp_refp)
                END                                                     as nbre_casier,
                a.nbre_ref                                              as nbre_ref,
                a.qte_comptee                                           as qte_comptee,
                decode(der.ainvi_cloture, 'O', 'CLOTURE', 'ENCOURS')    as statut,
                a.montant                                               as Montant
            FROM art_invi ainvi
            JOIN (
                SELECT l.mait,
                    max(dern.seq_max)                                                       as comptage_encours,
                    max(dern.numinv)                                                        as dernier_numinv,
                    sum(case when l.seq = 1 and (l.stktheo <> 0 or l.ecart <> 0) then 1 else 0 end) as nbre_ref,
                    ROUND(sum(case when l.seq = 1 then l.stktheo else 0 end))               as qte_comptee,
                    trunc(sum(case when l.seq = 1 then l.prix * l.stktheo else 0 end))      as montant,
                    sum(case when l.numinv = dern.numinv and l.ctrlok > 0 and l.stktheo > 0 then 1 else 0 end) as nb_saisie
                FROM ($lignes) l
                JOIN (SELECT ainvi_numinv_mait as mait, max(ainvi_numinv) as numinv, max(ainvi_sequence) as seq_max
                        FROM art_invi WHERE ainvi_soc = '$codeSociete' GROUP BY 1) dern ON dern.mait = l.mait
                GROUP BY l.mait
            ) a ON a.mait = ainvi.ainvi_numinv
            JOIN art_invi der ON der.ainvi_numinv = a.dernier_numinv
            WHERE ainvi.ainvi_soc = '$codeSociete'
              AND ainvi.ainvi_sequence = 1
              AND a.nbre_ref > 0
            ORDER BY ainvi.ainvi_numinv_mait DESC
        ";
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }

    public function maxNumInv($numInv)
    {
        $statement = "SELECT  max(ainvi_numinv) as numInvMax
                      FROM art_invi WHERE ainvi_numinv_mait = '" . $numInv . "' 
                      ";
        $result = $this->connect->executeQuery($statement);
        //  dump($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }

    public function getInventairesAssocies($numInv)
    {
        $statement = "SELECT  ainvi_numinv as numInv
                      FROM art_invi WHERE ainvi_numinv_mait = '" . $numInv . "' 
                     -- ORDER BY ainvi_numinv DESC
                      ";
        $result = $this->connect->executeQuery($statement);
        //  dump($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }

    public function inventaireLigneEC($numInvMax)
    {
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_numinv = '" . $numInvMax . "'");
        $statement = "SELECT
                    COUNT(distinct refp) as nombre_ref,
                    trunc(SUM(stktheo * prix)) as Mont_Total,
                    SUM(CASE WHEN ecart > 0 THEN 1 ELSE 0 END) AS nbre_ref_ecarts_positif,
                    SUM(CASE WHEN ecart < 0 THEN 1 ELSE 0 END) AS nbre_ref_ecarts_negatifs,
                    SUM(CASE WHEN ecart <> 0 THEN 1 ELSE 0 END) AS total_nbre_ref_ecarts,
                    ROUND(SUM(CASE WHEN ecart <> 0 THEN 1 ELSE 0 END) / COUNT(DISTINCT refp) * 100) as pourcentage_ref_avec_ecart,
                    trunc(SUM(ecart * prix)) as montant_ecart,
                    TRUNC(SUM(ecart * prix) / SUM(stktheo * prix) * 100) as pourcentage_ecart
                    FROM ($lignes) l
                    WHERE stktheo <> 0 or ecart <> 0
                    ";
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }
    public function inventaireDetail($numInv)
    {
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_numinv = (select max(ainvi_numinv) from art_invi where ainvi_numinv_mait = '" . $numInv . "')");
        $statement = "SELECT    l.datecpt as dateInv,  
                                l.soc as soc,
                                 l.succ as succ, 
                                 l.constp as cst, 
                                 TRIM(l.refp) as refp,
                                  TRIM(abse_desi) as desi ,
                                   TRIM(astp_casier) as casier,
                                    round(l.stktheo) as stock_theo, 
                        '' as qte_comptee, 
                        round(l.ecart) as ecart,
                        		CASE
                                WHEN l.stktheo != 0 THEN
                                     ROUND((l.ecart / l.stktheo) * 100 )|| '%' 
                                ELSE
                                '100'
                                END as pourcentage_nbr_ecart,
                        ROUND(l.prix) as PMP,
                        ROUND(l.prix * l.stktheo)as montant_inventaire,
                        ROUND(l.prix * l.ecart) as montant_ajuste,
                        CASE
                        WHEN ROUND((l.prix * l.stktheo)) != 0 THEN
                        ROUND( ( l.prix * l.ecart) / (l.prix * l.stktheo) * 100 ) || ' %'
                        ELSE
                        '100'
                        END  as pourcentage_ecart
                        FROM ($lignes) l
                        INNER JOIN art_bse on abse_constp = l.constp and abse_refp = l.refp
                        INNER JOIN art_stp on astp_constp = l.constp and astp_refp = l.refp and astp_soc = l.soc and astp_succ = l.succ
                        WHERE l.ecart <> 0 --and astp_casier not in ('NP','@@@@','CASIER C')
                        group by 1,2,3,4,5,6,7,8,9,10,11,12,13,14,15
                        order by 7, 5
                        ";
        //   dump($statement);
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }

    public function sumInventaireDetail($numInv)
    {
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_numinv = (select max(ainvi_numinv) from art_invi where ainvi_numinv_mait = '" . $numInv . "')");
        $statement = "SELECT  
                            SUM( round(l.stktheo) ) as stock_theo,
                            SUM(round(l.ecart) ) as ecart,
                            CASE
                            WHEN SUM(l.stktheo) != 0 THEN
                                ROUND((SUM(l.ecart) / SUM(l.stktheo)) * 100) || '%'
                            ELSE
                                '100'
                            END AS pourcentage_nbr_ecart,
                           ROUND( SUM(l.prix) )as PMP,
                            ROUND( SUM(l.prix * l.stktheo) ) as montant_inventaire,
                            ROUND( SUM(l.prix * l.ecart ) )  as montant_ecart,
                            CASE
                            WHEN ROUND(SUM(l.prix * l.stktheo)) != 0 THEN
                                ROUND((SUM(l.prix * l.ecart) / SUM(l.prix * l.stktheo)) * 100) || ' %'
                            ELSE
                                '100'
                            END AS pourcentage_ecart   
                            FROM ($lignes) l
                            INNER JOIN art_bse on abse_constp = l.constp and abse_refp = l.refp
                            INNER JOIN art_stp on astp_constp = l.constp and astp_refp = l.refp
                            WHERE l.ecart <> 0 AND astp_casier NOT IN ('NP','@@@@','CASIER C')

                     
        ";
        //  dump($statement);
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }
    public function countSequenceInvent($numInv)
    {
        $statement = " SELECT DISTINCT(ainvi_sequence) as nb_sequence
                                        FROM art_invi 
                                        WHERE ainvi_numinv_mait ='" . $numInv . "'
                        ";
        $result = $this->connect->executeQuery($statement);
        //  dump($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }

    public function qteCompte($numInv, $nb_sequence, $refp)
    {
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_numinv = (select ainvi_numinv from art_invi where ainvi_numinv_mait = '" . $numInv . "' and ainvi_sequence = '" . $nb_sequence . "')");
        $statement = " SELECT ROUND((l.stktheo + l.ecart)) as qte_comptee
                        FROM ($lignes) l
                        INNER JOIN art_bse on abse_constp = l.constp 
                        and abse_refp = l.refp
                        INNER JOIN art_stp on astp_constp = l.constp 
                        and astp_refp = l.refp
                        WHERE l.refp ='" . $refp . "'
                        and l.ecart <> 0 and astp_casier not in ('NP','@@@@','CASIER C')
        ";
        $result = $this->connect->executeQuery($statement);
        //  dump($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }
    public function bordereauListe($numInv, $criteria, string $codeSociete)
    {
        if ($criteria['choix'] == 'ECART') {
            $ecart = "AND l.ecart <> 0";
        } else {
            $ecart = "";
        }
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_soc = '$codeSociete' AND i.ainvi_numinv = ( select  max(ainvi_numinv) from art_invi  where ainvi_soc = '$codeSociete' and ainvi_numinv_mait = '" . $numInv . "')");
        $statement = " SELECT   l.numinv as numInv,
                                l.nbordereau as numBordereau ,
                               l.nligne as ligne,
                                (select astp_casier 
                                from art_stp
                                 WHERE astp_soc = l.soc 
                                 AND astp_succ = l.succ 
                                 AND astp_constp = l.constp 
                                 AND astp_refp = l.refp) as casier ,
	                            l.constp as cst, 
                                TRIM(l.refp) as refp,
                                TRIM((select abse_desi 
                                from art_bse 
                                WHERE abse_constp = l.constp 
                                AND abse_refp = l.refp)) as descrip,
                                ROUND(l.stktheo) as qte_theo,
	                            ROUND((select astp_reserv 
                                from art_stp 
                                WHERE astp_soc = l.soc 
                                AND astp_succ = l.succ 
                                AND astp_constp = l.constp
                                AND astp_refp = l.refp)) as qte_alloue,
	                            l.date_ligne as dateinv
                        FROM ($lignes) l
	                    WHERE l.nbordereau > 0
                        $ecart
                    	order by 2,3
                    ";
        //  dd($statement);
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }

    public function recuperationListeInventaireDispo(array $criteria, string $codeSociete)
    {
        $agence = $this->agenceArray($criteria);
        $dateDebut = $this->dateDebutArray($criteria);
        $dateFin = $this->dateFinArray($criteria);
        $statement = " SELECT  ainvi_numinv as ainvi_numinv, 
                            ainvi_comment as ainvi_comment
                       FROM art_invi
                       WHERE ainvi_soc = '$codeSociete'
                        $agence
                        $dateDebut
                        $dateFin
                        AND  ainvi_comment not matches 'KPI*'
                        AND ainvi_sequence = 1
                       order by 1
        ";
        // dd($statement);
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $dataUtf8 = $this->convertirEnUtf8($data);

        return
            array_map(function ($item) {
                return [$item['ainvi_numinv'] . '-' . $item['ainvi_comment'] => $item['ainvi_numinv']];
            }, $dataUtf8);
    }

    /**
     * Lignes d'inventaire (art_invp ou art_invs selon ainvi_typinv, cf. sqlLignesInventaire).
     * Les comptages 1/2/3 sont les séquences rattachées au même inventaire maître.
     */
    public function ligneInventaire($criteria, string $codeSociete)
    {
        $inventDispo = $this->invenatireDispoligne($criteria);
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_soc = '$codeSociete' $inventDispo");

        $statement = "SELECT l.numinv                                                   as numinv,
                decode(l.ctrlok, 0, 'Non', 'Oui')                                       as saisie_comptage,
                l.date_inv                                                              as date,
                l.nbr                                                                   as nbr_comptage,
                ROUND(l.nbordereau)                                                     as nb_bordereau,
                ROUND(l.nligne)                                                         as ligne,
                l.constp                                                                as cst,
                trim(l.refp)                                                            as ref,
                trim((select abse_desi from art_bse
                       where abse_constp = l.constp and abse_refp = l.refp))            as desi,
                trim((select astp_casier from art_stp
                       where astp_soc = l.soc and astp_succ = l.succ
                         and astp_constp = l.constp and astp_refp = l.refp))            as casier,
                ROUND(l.stktheo)                                                        as tsk,
                l.prix                                                                  as prix,
                l.stktheo * l.prix                                                      as Valeur_Stock,
                ROUND(l.cpt1)                                                           as comptage1,
                ROUND(l.cpt1) - ROUND(l.stktheo)                                        as ecart1,
                ROUND(l.cpt2)                                                           as comptage2,
                case when ROUND(l.cpt2) > 0 then ROUND(l.cpt2) - ROUND(l.stktheo) end   as ecart2,
                ROUND(l.cpt3)                                                           as comptage3,
                case when ROUND(l.cpt3) > 0 then ROUND(l.cpt3) - ROUND(l.stktheo) end   as ecart3,
                ROUND(case l.nbr when 1 then l.ecart1 when 2 then l.ecart2 else l.ecart3 end)          as ecart,
                case l.nbr when 1 then l.ecart1 when 2 then l.ecart2 else l.ecart3 end * l.prix        as Montant_Ecart
            FROM (
                SELECT d.mait as numinv, d.nbordereau, d.nligne, d.constp, d.refp,
                    max(case when d.seq = 1 then d.date_inv end)                as date_inv,
                    max(case when d.seq = 1 then d.soc end)                     as soc,
                    max(case when d.seq = 1 then d.succ end)                    as succ,
                    max(case when d.seq = 1 then d.ctrlok end)                  as ctrlok,
                    max(case when d.seq = 1 then d.stktheo end)                 as stktheo,
                    max(case when d.seq = 1 then d.prix end)                    as prix,
                    max(case when d.seq = 1 then d.stktheo + d.ecart end)       as cpt1,
                    max(case when d.seq = 2 then d.stktheo + d.ecart end)       as cpt2,
                    max(case when d.seq = 3 then d.stktheo + d.ecart end)       as cpt3,
                    max(case when d.seq = 1 then d.ecart end)                   as ecart1,
                    max(case when d.seq = 2 then d.ecart end)                   as ecart2,
                    max(case when d.seq = 3 then d.ecart end)                   as ecart3,
                    (select max(m.ainvi_sequence) from art_invi m
                      where m.ainvi_soc = '$codeSociete' and m.ainvi_numinv_mait = d.mait) as nbr
                FROM ($lignes) d
                WHERE d.nbordereau <> 0
                GROUP BY d.mait, d.nbordereau, d.nligne, d.constp, d.refp
                HAVING max(case when d.seq = 1 then 1 else 0 end) = 1
            ) l
            ORDER BY l.numinv, l.nbordereau, l.nligne
        ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }
}
