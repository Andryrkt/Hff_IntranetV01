<?php
namespace App\Model\bordereau;

use App\Model\Model;
use App\Model\Traits\ConversionModel;
use App\Controller\Traits\FormatageTrait;
use App\Model\inventaire\LignesInventaireTrait;
class BordereauModel extends Model{
    use ConversionModel;
    use FormatageTrait;
    use LignesInventaireTrait;
    public function bordereauListe($numInv, string $codeSociete){
        $lignes = $this->sqlLignesInventaire("AND i.ainvi_soc = '$codeSociete' AND i.ainvi_numinv = ( select  max(ainvi_numinv) from art_invi  where ainvi_soc = '$codeSociete' and ainvi_numinv_mait = '".$numInv."')");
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
                    	order by 4,2,3
                    ";
        $result = $this->connect->executeQuery($statement);
        //  dd($statement);
        $data = $this->connect->fetchResults($result);
        $resultat = $this->convertirEnUtf8($data);
        return $resultat;
    }
}