<?php

namespace App\Http\Controllers;

use App\Models\OperationalDocument;
use App\Models\OperationalDocumentSnapshot;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class OperationalDocumentPdfController extends Controller
{
    public function admin(Request $request, OperationalDocument $document): Response
    {
        abort_unless($request->user()?->can('update', $document), 403);

        return $this->download($document);
    }

    public function snapshot(OperationalDocumentSnapshot $snapshot): Response
    {
        return $this->download($snapshot);
    }

    private function download(OperationalDocument|OperationalDocumentSnapshot $document): Response
    {
        $content = strip_tags(Str::sanitizeHtml($document->content), '<h2><h3><h4><p><strong><em><b><i><ul><ol><li><a><br><blockquote>');

        $pdf = Pdf::loadView('pdf.operational-document', ['document' => $document, 'content' => $content])
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false])
            ->setPaper('a4');
        $pdf->render();
        $renderer = $pdf->getDomPDF();
        $renderer->getCanvas()->page_text(514, 809, '{PAGE_NUM} / {PAGE_COUNT}',
            $renderer->getFontMetrics()->getFont('DejaVu Sans'), 8, [.27, .35, .37]);

        return $pdf->download("{$document->slug}-{$document->language}-".Str::slug($document->version).'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }
}
