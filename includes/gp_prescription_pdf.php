<?php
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
    $pdf->SetTitle('TMTH prescription');
    $pdf->SetHTMLHeader('<div style="color:#116657;font-size:11pt">TRUE MAN TRUE HELP &nbsp; / &nbsp; General Practice</div>');
    $pdf->SetHTMLFooter('<div style="color:#47606a;font-size:9pt">Confidential &nbsp; · &nbsp; TMTH RX-' . $id . ' &nbsp; · &nbsp; {PAGENO} / {nbpg}</div>');
    $html = '<h1 style="color:#134455">Prescription</h1>';
    foreach (['patient_name'=>'Patient', 'birth_date'=>'Date of birth', 'doctor_name'=>'Prescriber',
              'registration_number'=>'Registration', 'created_at'=>'Issued', 'follow_up'=>'Follow-up'] as $key=>$label) {
        if (($record[$key] ?? '') !== '') {
            $html .= '<div style="line-height:1.6"><b>' . $label . '</b> &nbsp; ' . programEscape((string) $record[$key]) . '</div>';
        }
    }
    $html .= '<h2 style="color:#116657;border-bottom:1px solid #b3d7cc">Medication instructions</h2>';
    $html .= '<div style="line-height:1.55">' . nl2br(programEscape($record['prescription']), false) . '</div>';
    $pdf->WriteHTML($html);
    $bytes = $pdf->Output('', 'S');
    if (!str_starts_with($bytes, '%PDF-')) {
        throw new RuntimeException('PDF generation failed');
    }
    return $bytes;
}
