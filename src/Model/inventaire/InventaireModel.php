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

    public function listeInventaire($criteria)
    {
        $agence = $this->agence($criteria);
        $dateD = $this->dateDebut($criteria);
        $dateF = $this->dateFin($criteria);
        $statement = "SELECT  
        
            decode((select count(*) from art_invp where ainvp_numinv = (SELECT  MAX(ainvi_numinv) FROM art_invi WHERE ainvi_numinv_mait = ainvi.ainvi_numinv_mait ) and ainvp_ctrlok > 0 and ainvp_stktheo > 0),0,'Non','Oui') as saisie_comptage,
            (select max(b.ainvi_sequence) from art_invi b where b.ainvi_numinv_mait = ainvi.ainvi_numinv) as comptage_encours,

                ainvi_numinv_mait as numero_inv, 
                ainvi_date as ouvert_le, 
                (SELECT MAX(DATE (ladm_date)) FROM log_art_invi A 
                JOIN log_adm b ON A.ladm_id = b.ladm_id
                WHERE A.ainvi_soc = ainvi.ainvi_soc
                AND A.ainvi_numinv = (SELECT  MAX(ainvi_numinv) FROM art_invi WHERE ainvi_numinv_mait = ainvi.ainvi_numinv_mait )
                AND A.ainvi_cloture = 'O'
                ) AS date_clo,
                TRIM(ainvi_comment) as description,
                 (
                    select
                        Count(distinct astp_casier)
                    from
                        art_invp,
                        art_stp
                    WHERE
                        ainvp_soc = ainvi_soc
                        AND ainvp_succ = ainvi_succ
                        AND ainvp_numinv = ainvi_numinv
                        AND ainvp_stktheo <> 0
                        AND astp_succ = ainvp_succ
                        AND astp_constp = ainvp_constp
                        AND astp_refp = ainvp_refp
                )  as nbre_casier,
                count(ainvp_refp) as nbre_ref,
                ROUND(sum(ainvp_stktheo)) as qte_comptee,
                 CASE
                    WHEN (
                        select
                            Count(ainvp_refp) from art_invp WHERE  ainvp_soc = ainvi_soc
                            AND ainvp_succ = ainvi_succ
                            AND ainvp_numinv = ainvi_numinv
                            AND ainvp_ecart <> 0
                            ) = 0
                        AND (
                        select Count(ainvp_refp) from art_invp WHERE ainvp_soc = ainvi_soc
                            AND ainvp_succ = ainvi_succ
                            AND ainvp_numinv = ainvi_numinv
                            AND ainvp_ctrlok = 0
                            AND ainvp_nbordereau > 0
                            ) = 0 AND (
                            (SELECT MAX(DATE (ladm_date)) FROM log_art_invi A 
                JOIN log_adm b ON A.ladm_id = b.ladm_id
                WHERE A.ainvi_soc = ainvi.ainvi_soc
                AND A.ainvi_numinv = (SELECT  MAX(ainvi_numinv) FROM art_invi WHERE ainvi_numinv_mait = ainvi.ainvi_numinv_mait )
                AND A.ainvi_cloture = 'O'
                ) ='' ) THEN 
                            'SOLDE'
                    ELSE 
                    (SELECT DECODE (ainvi_cloture, 'O', 'CLOTURE', 'ENCOURS') 
                    FROM  art_invi WHERE ainvi_numinv = ( SELECT MAX(ainvi_numinv) FROM  art_invi WHERE ainvi_numinv_mait = ainvi.ainvi_numinv_mait)        
                     )
                END as statut,
                trunc(sum(ainvp_prix * ainvp_stktheo)) as Montant
                FROM
                art_invi ainvi
                INNER JOIN art_invp s ON s.ainvp_numinv = ainvi.ainvi_numinv_mait
                  WHERE ainvi.ainvi_soc = 'HF'
                AND ainvi.ainvi_sequence = 1
                AND (
                    s.ainvp_stktheo <> 0
                    OR s.ainvp_ecart <> 0
                )
                $agence
                $dateD
                $dateF
             AND ainvi.ainvi_comment NOT LIKE 'KPI STOCK%'
                group by
                ainvi_numinv_mait,
                ainvi_date,
                ainvi_comment,
                ainvi_cloture,
                nbre_casier,
                date_clo,
                statut,
                saisie_comptage,
                comptage_encours
                order by ainvi_numinv_mait desc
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
        $statement = "SELECT 
                    COUNT(distinct ainvp_refp) as nombre_ref,
                    trunc(SUM(ainvp_stktheo * ainvp_prix)) as Mont_Total,
                    SUM(CASE WHEN ainvp_ecart > 0 THEN 1 ELSE 0 END) AS nbre_ref_ecarts_positif,
                    SUM(CASE WHEN ainvp_ecart < 0 THEN 1 ELSE 0 END) AS nbre_ref_ecarts_negatifs,
                    SUM(CASE WHEN ainvp_ecart > 0 THEN 1 ELSE 0 END) + SUM(CASE WHEN ainvp_ecart < 0 THEN 1 ELSE 0 END) AS total_nbre_ref_ecarts,
                        ROUND(
                            (SUM(CASE WHEN ainvp_ecart > 0 THEN 1 ELSE 0 END) +
                            SUM(CASE WHEN ainvp_ecart < 0 THEN 1 ELSE 0 END)) 
                            / COUNT(DISTINCT ainvp_refp) * 100
                            ) as pourcentage_ref_avec_ecart,
                    trunc(SUM(ainvp_ecart * ainvp_prix)) as montant_ecart,
                    TRUNC(
                        (SUM(ainvp_ecart * ainvp_prix) / SUM(ainvp_stktheo * ainvp_prix)
                        ) * 100
                        ) as pourcentage_ecart
                    FROM art_invp WHERE  (ainvp_stktheo <> 0 or ( ainvp_ecart <> 0 ))
                    and ainvp_numinv = '" . $numInvMax . "'
                    ";
        // dump($statement);
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }
    public function inventaireDetail($numInv)
    {
        $statement = "SELECT    ainvp_datecpt as dateInv,  
                                ainvp_soc as soc,
                                 ainvp_succ as succ, 
                                 ainvp_constp as cst, 
                                 TRIM(ainvp_refp) as refp,
                                  TRIM(abse_desi) as desi ,
                                   TRIM(astp_casier) as casier,
                                    round(ainvp_stktheo) as stock_theo, 
                        '' as qte_comptee, 
                        round(ainvp_ecart) as ecart,
                        		CASE
                                WHEN ainvp_stktheo != 0 THEN
                                     ROUND((ainvp_ecart / ainvp_stktheo) * 100 )|| '%' 
                                ELSE
                                '100'
                                END as pourcentage_nbr_ecart,
                        ROUND(ainvp_prix) as PMP,
                        ROUND(ainvp_prix * ainvp_stktheo)as montant_inventaire,
                        ROUND(ainvp_prix * ainvp_ecart) as montant_ajuste,
                        CASE
                        WHEN ROUND((ainvp_prix * ainvp_stktheo)) != 0 THEN
                        ROUND( ( ainvp_prix * ainvp_ecart) / (ainvp_prix * ainvp_stktheo) * 100 ) || ' %'
                        ELSE
                        '100'
                        END  as pourcentage_ecart
                        FROM art_invp
                        INNER JOIN art_bse on abse_constp = ainvp_constp and abse_refp = ainvp_refp
                        INNER JOIN art_stp on astp_constp = ainvp_constp and astp_refp = ainvp_refp and astp_soc = ainvp_soc and astp_succ = ainvp_succ
                        WHERE ainvp_numinv = (select max(ainvi_numinv) from art_invi where ainvi_numinv_mait = '" . $numInv . "')
                        and ainvp_ecart <> 0 --and astp_casier not in ('NP','@@@@','CASIER C')
                        group by 1,2,3,4,5,6,7,8,9,10,11,12,13,14,15
                        ";
        //   dump($statement);
        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }

    public function sumInventaireDetail($numInv)
    {
        $statement = "SELECT  
                            SUM( round(ainvp_stktheo) ) as stock_theo,
                            SUM(round(ainvp_ecart) ) as ecart,
                            CASE
                            WHEN SUM(ainvp_stktheo) != 0 THEN
                                ROUND((SUM(ainvp_ecart) / SUM(ainvp_stktheo)) * 100) || '%'
                            ELSE
                                '100'
                            END AS pourcentage_nbr_ecart,
                           ROUND( SUM(ainvp_prix) )as PMP,
                            ROUND( SUM(ainvp_prix * ainvp_stktheo) ) as montant_inventaire,
                            ROUND( SUM(ainvp_prix * ainvp_ecart ) )  as montant_ecart,
                            CASE
                            WHEN ROUND(SUM(ainvp_prix * ainvp_stktheo)) != 0 THEN
                                ROUND((SUM(ainvp_prix * ainvp_ecart) / SUM(ainvp_prix * ainvp_stktheo)) * 100) || ' %'
                            ELSE
                                '100'
                            END AS pourcentage_ecart   
                            FROM art_invp
                            INNER JOIN art_bse on abse_constp = ainvp_constp and abse_refp = ainvp_refp
                            INNER JOIN art_stp on astp_constp = ainvp_constp and astp_refp = ainvp_refp
                            WHERE ainvp_numinv = (select max(ainvi_numinv) from art_invi where ainvi_numinv_mait = '" . $numInv . "')
                            AND  ainvp_ecart <> 0 AND astp_casier NOT IN ('NP','@@@@','CASIER C')

                     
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
        $statement = " SELECT ROUND((ainvp_stktheo + ainvp_ecart)) as qte_comptee
                        FROM art_invp
                        INNER JOIN art_bse on abse_constp = ainvp_constp 
                        and abse_refp = ainvp_refp
                        INNER JOIN art_stp on astp_constp = ainvp_constp 
                        and astp_refp = ainvp_refp
                        WHERE ainvp_numinv = (select ainvi_numinv from art_invi where ainvi_numinv_mait = '" . $numInv . "' and ainvi_sequence = '" . $nb_sequence . "')
                        and ainvp_refp ='" . $refp . "'
                        and ainvp_ecart <> 0 and astp_casier not in ('NP','@@@@','CASIER C')
        ";
        $result = $this->connect->executeQuery($statement);
        //  dump($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }
    public function bordereauListe($numInv, $criteria)
    {
        if ($criteria['choix'] == 'ECART') {
            $ecart = "AND AINVP_ECART <> 0";
        } else {
            $ecart = "";
        }
        $statement = " SELECT   ainvp_numinv as numInv,
                                ainvp_nbordereau as numBordereau ,
                               ainvp_nligne as ligne,
                                (select astp_casier 
                                from art_stp
                                 WHERE astp_soc = ainvp_soc 
                                 AND astp_succ = ainvp_succ 
                                 AND astp_constp = ainvp_constp 
                                 AND astp_refp = ainvp_refp) as casier ,
	                            ainvp_constp as cst, 
                                TRIM(ainvp_refp) as refp,
                                TRIM((select abse_desi 
                                from art_bse 
                                WHERE abse_constp = ainvp_constp 
                                AND abse_refp = ainvp_refp)) as descrip,
                                ROUND(ainvp_stktheo) as qte_theo,
	                            ROUND((select astp_reserv 
                                from art_stp 
                                WHERE astp_soc = ainvp_soc 
                                AND astp_succ = ainvp_succ 
                                AND astp_constp = ainvp_constp
                                AND astp_refp = ainvp_refp)) as qte_alloue,
	                            ainvp_date as dateinv
                        from art_invp
	                    WHERE ainvp_soc = 'HF'  
	                    AND ainvp_numinv = ( select  max(ainvi_numinv) from art_invi  where ainvi_numinv_mait = '" . $numInv . "')
	                    AND ainvp_nbordereau > 0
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
     * Lignes d'inventaire : art_invi sert de pivot ; les quantités viennent de
     * art_invp (ainvi_typinv <> 'D') ou de art_invs (ainvi_typinv = 'D').
     * Les comptages 1/2/3 sont les séquences rattachées au même inventaire maître.
     */
    public function ligneInventaire($criteria, string $codeSociete)
    {
        $inventDispo = $this->invenatireDispoligne($criteria);

        $statement = "SELECT l.numinv                                                   as numinv,
                decode(l.ctrlok, 0, 'Non', 'Oui')                                       as saisie_comptage,
                l.date_inv                                                              as date,
                (select max(maxi.ainvi_sequence) from art_invi maxi
                  where maxi.ainvi_soc = l.soc and maxi.ainvi_numinv_mait = l.numinv)                            as nbr_comptage,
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
                SELECT d.numinv, d.nbordereau, d.nligne, d.constp, d.refp,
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
                      where m.ainvi_soc = '$codeSociete' and m.ainvi_numinv_mait = d.numinv)                   as nbr
                FROM (
                    -- Inventaires hors 'D' : quantités et prix dans art_invp
                    SELECT i.ainvi_numinv_mait as numinv, i.ainvi_sequence as seq, i.ainvi_date as date_inv,
                        p.ainvp_soc as soc, p.ainvp_succ as succ, p.ainvp_nbordereau as nbordereau,
                        p.ainvp_nligne as nligne, p.ainvp_constp as constp, p.ainvp_refp as refp,
                        p.ainvp_stktheo as stktheo, p.ainvp_ecart as ecart, p.ainvp_prix as prix,
                        p.ainvp_ctrlok as ctrlok
                    FROM art_invi i
                    JOIN art_invp p ON p.ainvp_soc = i.ainvi_soc AND p.ainvp_succ = i.ainvi_succ AND p.ainvp_numinv = i.ainvi_numinv
                    WHERE i.ainvi_soc = '$codeSociete'
                      AND p.ainvp_soc = '$codeSociete'
                      AND i.ainvi_typinv <> 'D'
                      AND p.ainvp_nbordereau <> 0
                      $inventDispo

                    UNION ALL

                    -- Inventaires 'D' : quantités dans art_invs ; art_invs n'a pas de prix,
                    -- on prend celui de la ligne art_invp, sinon le PMP article
                    SELECT i.ainvi_numinv_mait, i.ainvi_sequence, i.ainvi_date,
                        s.ainvs_soc, s.ainvs_succ, s.ainvs_nbordereau,
                        s.ainvs_nligne, s.ainvs_constp, s.ainvs_refp,
                        s.ainvs_stktheo, s.ainvs_ecart, nvl(p.ainvp_prix, stp.astp_pmp),
                        s.ainvs_ctrlok
                    FROM art_invi i
                    JOIN art_invs s ON s.ainvs_soc = i.ainvi_soc AND s.ainvs_succ = i.ainvi_succ AND s.ainvs_numinv = i.ainvi_numinv
                    LEFT JOIN art_invp p ON p.ainvp_soc = s.ainvs_soc AND p.ainvp_succ = s.ainvs_succ AND p.ainvp_numinv = s.ainvs_numinv
                        AND p.ainvp_nbordereau = s.ainvs_nbordereau AND p.ainvp_nligne = s.ainvs_nligne
                        AND p.ainvp_constp = s.ainvs_constp AND p.ainvp_refp = s.ainvs_refp
                    LEFT JOIN art_stp stp ON stp.astp_soc = s.ainvs_soc AND stp.astp_succ = s.ainvs_succ
                        AND stp.astp_constp = s.ainvs_constp AND stp.astp_refp = s.ainvs_refp
                    WHERE i.ainvi_soc = '$codeSociete'
                      AND s.ainvs_soc = '$codeSociete'
                      AND i.ainvi_typinv = 'D'
                      AND s.ainvs_nbordereau <> 0
                      $inventDispo
                ) d
                GROUP BY d.numinv, d.nbordereau, d.nligne, d.constp, d.refp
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
