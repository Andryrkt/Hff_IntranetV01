<?php

namespace App\Service\genererPdf\da;

use TCPDF;
use App\Entity\da\DemandeAppro;
use App\Entity\da\DaObservation;
use App\Entity\dit\DemandeIntervention;
use App\Service\genererPdf\GeneratePdf;
use App\Service\genererPdf\PdfTableMatriceGenerator;

abstract class GenererPdfDa extends GeneratePdf
{
    /** 
     * Fonction pour générer l'entête du PDF de la DA
     */
    protected function renderHeaderPdfDA(TCPDF $pdf, DemandeAppro $demandeAppro, ?DemandeIntervention $dit = null): void
    {
        $titre = [
            DemandeAppro::TYPE_DA_AVEC_DIT          => "DEMANDE D’APPROVISIONNEMENT",
            DemandeAppro::TYPE_DA_DIRECT            => "DEMANDE D’ACHAT",
            DemandeAppro::TYPE_DA_REAPPRO_MENSUEL   => "DEMANDE DE REAPPRO MENSUEL",
            DemandeAppro::TYPE_DA_REAPPRO_PONCTUEL  => "DEMANDE DE REAPPRO PONCTUEL",
        ];

        $pdf->setFont('helvetica', 'B', 14);
        $pdf->setAbsY(11);
        $pdf->Image("{$this->basePathAssets}/logoHff.jpg", '', '', 45, 12);
        $pdf->setAbsX(55);
        $pdf->Cell(110, 6, $titre[$demandeAppro->getDaTypeId()], 0, 0, 'C', false, '', 0, false, 'T', 'M');

        // entête email
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', 'BI', 10);
        $pdf->SetY(2);
        $pdf->Cell(0, 6, "email : {$demandeAppro->getUser()->getMail()}", 0, 0, 'R');

        $pdf->setAbsXY(170, 11);
        $pdf->setFont('helvetica', 'B', 10);
        $pdf->Cell(35, 6, $demandeAppro->getNumeroDemandeAppro(), 0, 0, 'L', false, '', 0, false, 'T', 'M');

        $pdf->Ln(6);

        if ($dit) {
            $pdf->setFont('helvetica', 'B', 12);
            $pdf->setAbsX(55);
            $pdf->cell(110, 6, $dit->getTypeDocument() ? $dit->getTypeDocument()->getDescription() : '', 0, 0, 'C', false, '', 0, false, 'T', 'M');
        } elseif (in_array($demandeAppro->getAgenceEmetteur()->getCodeAgence(), ['90', '91', '92'])) {
            $pdf->setFont('helvetica', 'B', 12);
            $pdf->setAbsX(90);
            $pdf->cell(110, 6, "Centrale : " . ($demandeAppro->getCodeCentrale() ?? '-'), 0, 0, 'L', false, '', 0, false, 'T', 'M');
        }

        $pdf->SetTextColor(0, 0, 0);
        $pdf->setFont('helvetica', 'B', 10);
        $pdf->setAbsX(170);
        $pdf->cell(35, 6, 'Le : ' . $demandeAppro->getDateCreation()->format('d/m/Y'), 0, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->Ln(7);
    }

    /** 
     * Fonction pour générer l'objet et le détail du PDF de la DA
     */
    protected function renderObjetDetailPdfDA(TCPDF $pdf, string $objetDal, string $detailDal): void
    {
        $pdf->SetTextColor(0, 0, 0);
        $pdf->setFont('helvetica', 'B', 10);
        $pdf->cell(25, 6, 'Objet :', 0, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->setFont('helvetica', '', 9);
        $pdf->cell(0, 6, $objetDal, 1, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->Ln(7);

        $pdf->setFont('helvetica', 'B', 10);
        $pdf->cell(25, 6, 'Détails :', 0, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->setFont('helvetica', '', 9);

        $maxHeight = 103;
        $cellWidth = 165;
        $neededHeight = $pdf->getStringHeight($cellWidth, $detailDal, false, true, '', 1);

        if ($neededHeight > $maxHeight) {
            // Le texte dépasse : on tronque progressivement jusqu'à ce que ça rentre
            $truncated = $detailDal;
            while ($pdf->getStringHeight($cellWidth, $truncated . ' ...', false, true, '', 1) > $maxHeight && mb_strlen($truncated) > 0) {
                $truncated = mb_substr($truncated, 0, -10);
            }
            $detailDal = $truncated . ' ...';
        }

        $pdf->MultiCell($cellWidth, $maxHeight, $detailDal, 1, '', 0, 0, '', '', true);

        $pdf->Ln(3);
        $pdf->setAbsY(135);
    }

    /** 
     * Fonction pour générer l'agence et service du PDF de la DA
     */
    protected function renderAgenceServicePdfDA(TCPDF $pdf, DemandeAppro $demandeAppro): void
    {
        $this->renderTextWithLine($pdf, 'Agence - Service');

        $pdf->SetTextColor(0, 0, 0);
        $pdf->setFont('helvetica', 'B', 10);

        $pdf->cell(25, 6, 'Emetteur :', 0, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->cell(50, 6, $demandeAppro->getAgenceServiceEmetteur(), 1, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->setAbsX(130);
        $pdf->cell(20, 6, 'Débiteur :', 0, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->cell(0, 6, $demandeAppro->getAgenceServiceDebiteur(), 1, 0, '', false, '', 0, false, 'T', 'M');
        $pdf->Ln(8);
    }

    /** 
     * Fonction pour générer la table matrice du PDF de la DA
     */
    protected function renderTableArticlesValidesPdfDA(TCPDF $pdf, iterable $dals): void
    {
        $generator = new PdfTableMatriceGenerator();
        $this->renderTextWithLine($pdf, 'Articles validés');

        // Légende "Fournisseurs validés"
        $x = $pdf->GetX() + 140;
        $y = $pdf->GetY();

        // Rectangle jaune avec bordure
        $pdf->SetFillColor(251, 187, 1);   // jaune
        $pdf->SetDrawColor(120, 70, 0);   // bordure dorée
        $pdf->Rect($x, $y, 12, 5, 'FD');  // largeur 10, hauteur 5

        // Texte à droite du rectangle
        $pdf->SetXY($x + 12, $y);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->setFont('helvetica', 'B', 8);
        $pdf->Cell(37, 5, ': Fournisseurs pré-validés', 0, 1, 'L');

        $pdf->Ln(3);

        $pdf->SetTextColor(0, 0, 0);
        $pdf->setFont('helvetica', '', 10);
        $generator->genererEtEcrire($dals, $pdf);
        $pdf->Ln(3);
    }

    /** 
     * Fonction pour générer la table sur la liste des articles demandés du service émetteur
     */
    protected function renderTableArticleDemandeReappro(TCPDF $pdf, iterable $dals, bool $isPonctuel): void
    {
        $generator = new PdfTableReappro;
        $this->renderTextWithLine($pdf, 'Liste des articles demandés');

        $pdf->Ln(3);

        $pdf->SetTextColor(0, 0, 0);
        $pdf->setFont('helvetica', '');
        $html = $generator->generateTableArticleDemandeReappro($dals, $isPonctuel);
        $pdf->writeHTML($html, false, false, true, false, '');
        $pdf->Ln(3);
    }

    /** 
     * Fonction pour générer la table sur l'historique de consommation du service émetteur
     */
    protected function renderTableHistoriqueConsomReappro(TCPDF $pdf, array $monthsList, array $dataHistoriqueConsommation): void
    {
        $generator = new PdfTableReappro;

        if (empty($dataHistoriqueConsommation["data"])) {
            $this->renderTextWithLine($pdf, 'Historique des consommations');
            $pdf->SetTextColor(0, 0, 0);
            $pdf->setFont('helvetica', '', 10);
            $pdf->cell(0, 6, 'Aucun historique de consommation disponible', 0, 1);
            $pdf->Ln(3);
        } else {
            $margins = $pdf->getMargins();
            $originalTop = $margins['top'];
            $originalLeft = $margins['left'];
            $originalRight = $margins['right'];
            [$autoPageBreak, $originalBottom] = $pdf->getAutoPageBreak();

            $pdf->setMargins(0.5, 3, 0.5, true);
            $pdf->SetAutoPageBreak(true, 7);
            $pdf->AddPage('L');

            $this->renderTextWithLine($pdf, 'Historique des consommations');
            $pdf->SetTextColor(0, 0, 0);
            $pdf->setFont('helvetica', '', 10);
            $html = $generator->generateHistoriqueTable($monthsList, $dataHistoriqueConsommation);
            $pdf->writeHTML($html, false, false, true, false, '');

            $pdf->SetMargins($originalTop, $originalLeft, $originalRight, true);
            $pdf->SetAutoPageBreak($autoPageBreak, $originalBottom);
            $pdf->AddPage('P');
        }
    }

    /**
     * Affiche une conversation type chat dans un PDF TCPDF.
     *
     * @param TCPDF $pdf
     * @param iterable<DaObservation> $observations Liste d'objets (getUtilisateur(), getObservation(), getDateCreation())
     */
    protected function renderChatMessages(TCPDF $pdf, iterable $observations): void
    {
        if (empty($observations)) return;

        $appro = ['marie', 'vania', 'stg.tahina', 'narindra.veloniaina', 'hobimalala'];

        $w_total = $pdf->GetPageWidth();  // Largeur totale du PDF
        $margins = $pdf->GetMargins();    // Tableau des marges (left, top, right)

        $leftColor  = [220, 220, 220];    // messages autres (gris)
        $rightColor = [255, 209, 69];     // messages APPRO  (orange doux)
        $borderRadius = 2;
        $maxWidth = ($w_total - $margins['left'] - $margins['right']) * 0.75;  // largeur max autorisée

        $previousUser = null;

        foreach ($observations as $obs) {
            $user    = $obs->getUtilisateur();
            $message = str_replace('<br>', "\n", trim($obs->getObservation()));
            if (trim($message) === '') continue;
            $date    = $obs->getDateCreation()->format('d/m/Y H:i');
            $isAppro = in_array($user, $appro);

            $fillColor = $isAppro ? $rightColor : $leftColor;
            $align = $isAppro ? 'R' : 'L';

            // Calcul dynamique de la largeur : prendre en compte chaque ligne
            $pdf->SetFont('helvetica', '', 10);
            $lines       = explode("\n", $message);
            $lineWidths  = array_map(fn($line) => $pdf->GetStringWidth($line), $lines);
            $textWidth   = max($lineWidths) + 11;  // +11 pour padding
            $bubbleWidth = min($textWidth, $maxWidth);

            // position X selon côté
            $x = $isAppro ? $w_total - $margins['right'] - $bubbleWidth : $margins['left'];

            // Hauteur d'un bloc = bulle (texte + padding 4) + espace sous la bulle (3)
            $pdf->SetFont('helvetica', '', 10);
            $contentWidth = $bubbleWidth - 6;
            $blockHeight  = fn(string $text) => $pdf->getStringHeight($contentWidth, $text) + 4 + 3;

            // Message plus haut qu'une page vierge (nom 5 + date 4 inclus) : on le coupe
            $maxPageHeight = $pdf->getPageHeight() - $pdf->getBreakMargin() - $margins['top'] - 9;
            $parts = $blockHeight($message) > $maxPageHeight
                ? $this->splitTextToFit($pdf, $message, $contentWidth, $maxPageHeight - 7)
                : [$message];

            foreach ($parts as $part) {
                $showName = $previousUser !== $user;

                // Le bloc (nom + date + bulle) doit tenir en entier, sinon nouvelle page avec nom répété
                if ($this->exceedsPage($pdf, ($showName ? 5 : 0) + 4 + $blockHeight($part))) {
                    $pdf->AddPage();
                    $showName = true;
                }

                if ($showName) {
                    $pdf->SetFont('helvetica', 'B', 9);
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetXY($x, $pdf->GetY());
                    $pdf->Cell($bubbleWidth, 5, $user, 0, 1, $align, false);
                }

                // Afficher la date au-dessus de chaque message
                $pdf->SetFont('helvetica', '', 8);
                $pdf->SetTextColor(100, 100, 100);
                $pdf->SetXY($x, $pdf->GetY());
                $pdf->Cell($bubbleWidth, 4, $date, 0, 1, $align, false);

                $this->drawMessageBubble($pdf, $part, $fillColor, $x, $bubbleWidth, $isAppro, $borderRadius, $margins);

                $previousUser = $user;
            }
        }
    }

    /** Vrai si $neededHeight dépasse l'espace restant avant le saut de page automatique */
    protected function exceedsPage(TCPDF $pdf, float $neededHeight): bool
    {
        $pageBreakTrigger = $pdf->getPageHeight() - $pdf->getBreakMargin();
        return $pdf->GetY() + $neededHeight > $pageBreakTrigger;
    }

    /**
     * Dessine une bulle avec texte (gauche ou droite).
     * Le saut de page est géré par l'appelant (renderChatMessages).
     */
    protected function drawMessageBubble(TCPDF $pdf, string $message, array $fillColor, float $x, float $bubbleWidth, bool $isAppro, int $borderRadius, array $margins): void
    {
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetTextColor(0, 0, 0);

        $msgHeight = $pdf->getStringHeight($bubbleWidth - 6, $message);
        $yBubble = $pdf->GetY();

        // ---- Ombre douce ----
        $pdf->SetFillColor(...array_map(fn($c) => round($c * 0.8), $fillColor)); // atténuation de la couleur
        $pdf->RoundedRect($x + ($isAppro ? 4.625 : 0.625), $yBubble + 0.625, $bubbleWidth - 4, $msgHeight + 4, $borderRadius, '1111', 'F');

        // ---- Bulle principale ----
        $pdf->SetFillColor(...$fillColor);
        $pdf->RoundedRect($x + ($isAppro ? 4 : 0), $yBubble, $bubbleWidth - 4, $msgHeight + 4, $borderRadius, '1111', 'F');

        // ---- Texte ----
        $pdf->SetXY($x + ($isAppro ? 6 : 3), $yBubble + 2);
        $pdf->MultiCell($bubbleWidth - 6, 0, $message, 0, 'L', false, 1);

        $pdf->Ln(3);
    }

    /**
     * Coupe un texte en plusieurs parties de sorte que chacune tienne dans la hauteur max.
     * Retourne un tableau de parties : [part1, part2, part3, ...]
     *
     * Note : on reconstitue le texte avec un espace entre les mots (perd éventuellement
     * les espaces multiples ou tabulations), mais la mise en page résultante respectera
     * le wrapping automatique de TCPDF.
     */
    protected function splitTextToFit(TCPDF $pdf, string $text, float $width, float $maxHeight): array
    {
        $pdf->SetFont('helvetica', '', 10);

        // Découpage en mots en conservant le séparateur (espace ou \n) à la fin de chaque mot,
        // pour ne pas perdre les retours à la ligne.
        $words = preg_split('/(?<=[ \n])/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return [''];
        }

        $parts = [];
        $current = '';

        foreach ($words as $word) {
            $test = $current . $word;

            // mesurer la hauteur si on ajoute ce mot
            $height = $pdf->getStringHeight($width, rtrim($test));

            if ($height <= $maxHeight) {
                // on peut ajouter le mot à la partie courante
                $current = $test;
            } else {
                // la partie courante est complète : on la sauve
                // si elle est vide (un mot trop long), on doit forcer au moins ce mot dans une part
                if ($current === '') {
                    // mot très long (probablement un mot sans espaces) : on essaie de placer tel quel
                    // pour éviter boucle infinie, on met le mot seul dans une part (même si il dépasse)
                    $parts[] = $word;
                } else {
                    $parts[] = rtrim($current);
                    // on démarre une nouvelle partie avec le mot actuel
                    $current = $word;
                }
            }
        }

        // pousser la dernière partie si non vide
        if ($current !== '') {
            $parts[] = rtrim($current);
        }

        // cas limite : si aucune part (texte vide), renvoyer tableau avec chaîne vide
        return count($parts) ? $parts : [''];
    }

    /**
     * Sauvegarde un PDF dans le répertoire spécifique à un DA.
     * 
     * Cette fonction :
     * 1. Construit le chemin absolu du répertoire pour le DA donné.
     * 2. Vérifie si ce répertoire existe, et le crée si nécessaire.
     * 3. Enregistre le PDF dans ce répertoire avec le nom <numDa>.pdf.
     *
     * @param TCPDF  $pdf   L’objet PDF à sauvegarder.
     * @param string $numDa Numéro de DA utilisé pour le nom du dossier et du fichier.
     * @param string $dest  Destination à envoyer le document 
     *
     * @throws \RuntimeException Si le répertoire ne peut pas être créé.
     */
    protected function saveBonAchatValide(TCPDF $pdf, string $numDa, string $dest = "F"): void
    {
        // Obtention du chemin absolu du répertoire de travail
        $Dossier = "{$this->basePathFile}/da/$numDa";

        // Vérification si le répertoire existe, sinon le créer
        if (!is_dir($Dossier)) {
            if (!mkdir($Dossier, 0777, true)) {
                throw new \RuntimeException("Impossible de créer le répertoire : $Dossier");
            }
        }

        $pdf->Output("$Dossier/$numDa.pdf", $dest);
    }
}
