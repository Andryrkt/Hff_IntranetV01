<?php

namespace App\Service\genererPdf\magasin\devis;

use App\Service\genererPdf\HeaderPdf;
use App\Service\genererPdf\GeneratePdf;
use App\Service\TableauEnStringService;
use App\Dto\Magasin\Devis\Soumission\SoumissionDto;

class GeneratePdfDeviMagasinVp extends GeneratePdf
{
    /**
     * copie la page de garde fusionner du devis magasin dans docuware
     * pour verification prix
     * @param string $fileName
     * @param string $numeroDevis
     * @return void
     */
    public function copyToDWDevisVpMagasin(string $fileName, string $numeroDevis): void
    {
        $cheminFichierDistant = "{$this->basePathDocuWare}/VERIFICATION_PRIX_MAGASIN/{$fileName}";
        $cheminDestinationLocal = "{$this->basePathFile}/magasin/devis/{$numeroDevis}/{$fileName}";
        $this->copyFile($cheminDestinationLocal, $cheminFichierDistant);
    }

    public function genererPdf(SoumissionDto $dto, string $filePath): void
    {
        $pdf = new HeaderPdf(null);
        $font2 = "helvetica";

        $pdf->AddPage();
        $pdf->SetFont($font2, 'B', 12);
        $pdf->Cell(30, 10, 'Commercial : ', 0, 0, 'L');
        $pdf->SetFont($font2, '', 10);
        $pdf->Cell(0, 10, $dto->userName . ' - ' . $dto->userMail, 0, 1, 'L');

        $pdf->SetFont($font2, 'B', 10);
        $pdf->Cell(0, 6, "Numéro version : {$dto->numeroVersion}", 0, 1, 'R');

        $pdf->SetFont($font2, 'B', 12);
        $pdf->Cell(63, 10, 'Opération à faire sur le devis : ', 0, 0, 'L');
        $pdf->SetFont($font2, '', 10);
        $y = $pdf->GetY();
        $pdf->setAbsY($y + 3);
        $pdf->MultiCell(0, 10, TableauEnStringService::orEnString($dto->tacheValidateur), 0, 'L');

        $pdf->Ln(5, true);

        $pdf->setFont($font2, 'B', 10);
        $pdf->Cell(30, 6, 'Observation', 0, 0, 'L', false, '', 0, false, 'T', 'M');
        $pdf->setFont($font2, '', 10);
        $pdf->MultiCell(0, 100, ': ' . $dto->observation, 0, '', 0, 0, '', '', true);

        $pdf->Output($filePath, 'F');
    }
}
