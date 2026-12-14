<?php
require_once __DIR__ . '/gp_document.php';
// Separate Composer installation outside the document root. Leave mail dependencies untouched.
function gpPdfReady(): bool
{
    return is_readable(dirname(__DIR__, 2) . '/tmth-rx-pdf/vendor/autoload.php');
}

function gpPrescriptionPdf(array $record, int $id): string
{
    $root = dirname(__DIR__, 2) . '/tmth-rx-pdf';
    require_once $root . '/vendor/autoload.php';
    $pdf = new \Mpdf\Mpdf([
        'tempDir' => $root . '/cache',
        'format' => 'A4',
        'default_font' => 'dejavusans',
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
        'margin_top' => 23,
        'margin_bottom' => 24,
    ]);
    $type = isset($record['institution']) ? 'Recommendation letter' : 'Prescription';
    $pdf->SetTitle('TMTH ' . $type);
    $pdf->SetHTMLFooter('<div style="color:#47606a;font-size:9pt">TMTH &nbsp; · &nbsp; ' . $type . ' &nbsp; · &nbsp; ' . $id . ' &nbsp; · &nbsp; {PAGENO} / {nbpg}</div>');
    $pdf->WriteHTML(gpDocument($record, $id));
    $bytes = $pdf->Output('', 'S');
    if (!str_starts_with($bytes, '%PDF-')) {
        throw new RuntimeException('PDF generation failed');
    }
    return $bytes;
}
