<?php

namespace App\Model\inventaire;

trait LignesInventaireTrait
{
    /**
     * Lignes d'inventaire, art_invi en pivot : art_invp si ainvi_typinv <> 'D', art_invs si 'D'.
     * art_invs n'a pas de prix : on prend celui de la ligne art_invp, sinon le PMP article.
     * $filtre est une condition sur l'art_invi de la ligne (alias i).
     */
    private function sqlLignesInventaire(string $filtre): string
    {
        return "SELECT i.ainvi_numinv as numinv, i.ainvi_numinv_mait as mait, i.ainvi_sequence as seq,
                    i.ainvi_date as date_inv, i.ainvi_soc as soc, i.ainvi_succ as succ,
                    p.ainvp_nbordereau as nbordereau, p.ainvp_nligne as nligne,
                    p.ainvp_constp as constp, p.ainvp_refp as refp,
                    p.ainvp_stktheo as stktheo, p.ainvp_ecart as ecart, p.ainvp_prix as prix,
                    p.ainvp_ctrlok as ctrlok, p.ainvp_datecpt as datecpt, p.ainvp_date as date_ligne
                FROM art_invi i
                JOIN art_invp p ON p.ainvp_soc = i.ainvi_soc AND p.ainvp_succ = i.ainvi_succ AND p.ainvp_numinv = i.ainvi_numinv
                WHERE i.ainvi_typinv <> 'D' $filtre

                UNION ALL

                SELECT i.ainvi_numinv, i.ainvi_numinv_mait, i.ainvi_sequence,
                    i.ainvi_date, i.ainvi_soc, i.ainvi_succ,
                    s.ainvs_nbordereau, s.ainvs_nligne,
                    s.ainvs_constp, s.ainvs_refp,
                    s.ainvs_stktheo, s.ainvs_ecart, nvl(p.ainvp_prix, stp.astp_pmp),
                    s.ainvs_ctrlok, s.ainvs_datecpt, s.ainvs_date
                FROM art_invi i
                JOIN art_invs s ON s.ainvs_soc = i.ainvi_soc AND s.ainvs_succ = i.ainvi_succ AND s.ainvs_numinv = i.ainvi_numinv
                LEFT JOIN art_invp p ON p.ainvp_soc = s.ainvs_soc AND p.ainvp_succ = s.ainvs_succ AND p.ainvp_numinv = s.ainvs_numinv
                    AND p.ainvp_nbordereau = s.ainvs_nbordereau AND p.ainvp_nligne = s.ainvs_nligne
                    AND p.ainvp_constp = s.ainvs_constp AND p.ainvp_refp = s.ainvs_refp
                LEFT JOIN art_stp stp ON stp.astp_soc = s.ainvs_soc AND stp.astp_succ = s.ainvs_succ
                    AND stp.astp_constp = s.ainvs_constp AND stp.astp_refp = s.ainvs_refp
                WHERE i.ainvi_typinv = 'D' $filtre";
    }
}
