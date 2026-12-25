<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MoraAiMessage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MoraAiExportController extends Controller
{
    protected function resolveAuthorizedMessage(int $messageId): MoraAiMessage
    {
        $msg = MoraAiMessage::with('conversation.user')->findOrFail($messageId);
        $user = Auth::user();
        abort_unless($user && $user->isAdmin(), 403);

        $isOwner = (int) ($msg->conversation?->user_id) === (int) $user->id;
        $isExecutive = $user->hasRole(['admin', 'super_admin', 'director']);
        abort_unless($isOwner || $isExecutive, 403, 'Anda tidak memiliki akses ke dokumen ini.');

        return $msg;
    }

    public function exportPdf(int $messageId)
    {
        $msg = $this->resolveAuthorizedMessage($messageId);
        $htmlContent = Str::markdown((string) $msg->content, [
            'html_input'         => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $title = $msg->conversation?->title ?: 'Dokumen MORA AI';

        $pdf = Pdf::loadView('admin.mora-ai.export-pdf', [
            'title'       => $title,
            'htmlContent' => $htmlContent,
            'generatedAt' => now(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y H:i') . ' WIB',
            'authorName'  => Auth::user()?->name ?? 'Tim M2B',
        ])->setPaper('a4', 'portrait')
          ->setOptions(['dpi' => 150, 'defaultFont' => 'DejaVu Sans']);

        $slug = Str::slug(Str::limit($title, 40, '')) ?: 'mora-ai';
        return $pdf->download("M2B_{$slug}_{$msg->id}.pdf");
    }

    public function exportWord(int $messageId)
    {
        $msg = $this->resolveAuthorizedMessage($messageId);
        $htmlContent = Str::markdown((string) $msg->content, [
            'html_input'         => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $title = $msg->conversation?->title ?: 'Dokumen MORA AI';
        $generatedAt = now(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y H:i') . ' WIB';
        $authorName = Auth::user()?->name ?? 'Tim M2B';

        $docHtml = view('admin.mora-ai.export-pdf', [
            'title'       => $title,
            'htmlContent' => $htmlContent,
            'generatedAt' => $generatedAt,
            'authorName'  => $authorName,
            'isWord'      => true,
        ])->render();

        $slug = Str::slug(Str::limit($title, 40, '')) ?: 'mora-ai';
        return response($docHtml, 200, [
            'Content-Type'        => 'application/msword; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"M2B_{$slug}_{$msg->id}.doc\"",
        ]);
    }

    public function exportExcel(int $messageId)
    {
        $msg = $this->resolveAuthorizedMessage($messageId);
        $title = $msg->conversation?->title ?: 'Data MORA AI';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('MORA AI Export');

        // Header perusahaan
        $sheet->setCellValue('A1', 'PT. MORA MULTI BERKAH (M2B LOGISTICS)');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', $title);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);
        $sheet->setCellValue('A3', 'Dibuat via MORA AI · ' . now(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y H:i') . ' WIB');
        $sheet->getStyle('A3')->getFont()->setSize(9)->getColor()->setRGB('64748B');

        $tables = $this->extractMarkdownTables((string) $msg->content);
        $rowIdx = 5;
        $maxCols = 1;

        if (!empty($tables)) {
            foreach ($tables as $tableRows) {
                foreach ($tableRows as $tIdx => $cells) {
                    $colCount = count($cells);
                    if ($colCount > $maxCols) {
                        $maxCols = $colCount;
                    }
                    foreach ($cells as $cIdx => $val) {
                        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx + 1);
                        $sheet->setCellValue("{$colLetter}{$rowIdx}", trim(strip_tags(Str::markdown($val))));
                    }
                    $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);
                    if ($tIdx === 0) {
                        $sheet->getStyle("A{$rowIdx}:{$lastCol}{$rowIdx}")->applyFromArray([
                            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F2C59']],
                            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                        ]);
                    } else {
                        $sheet->getStyle("A{$rowIdx}:{$lastCol}{$rowIdx}")->applyFromArray([
                            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                        ]);
                    }
                    $rowIdx++;
                }
                $rowIdx++; // spasi antar tabel
            }
        } else {
            // Fallback: ekspor baris terstruktur
            $sheet->setCellValue("A{$rowIdx}", 'No');
            $sheet->setCellValue("B{$rowIdx}", 'Uraian / Konten');
            $sheet->getStyle("A{$rowIdx}:B{$rowIdx}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F2C59']],
            ]);
            $rowIdx++;
            $maxCols = 2;

            $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $msg->content) ?: [])));
            foreach ($lines as $i => $line) {
                $clean = preg_replace('/^[\-\*\d\.\)\s]+/', '', $line);
                $clean = str_replace(['**', '__', '`'], '', (string) $clean);
                $sheet->setCellValue("A{$rowIdx}", $i + 1);
                $sheet->setCellValue("B{$rowIdx}", $clean);
                $rowIdx++;
            }
        }

        for ($c = 1; $c <= $maxCols; $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $slug = Str::slug(Str::limit($title, 40, '')) ?: 'mora-ai';
        $filename = "M2B_{$slug}_{$msg->id}.xlsx";
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Ekstrak tabel Markdown (| col1 | col2 |) menjadi array baris & sel.
     */
    protected function extractMarkdownTables(string $markdown): array
    {
        $lines = preg_split('/\r?\n/', $markdown) ?: [];
        $tables = [];
        $current = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, '|') && str_ends_with($trimmed, '|')) {
                // Lewati baris separator |---|---|
                if (preg_match('/^\|[\s\-\:\|]+\|$/', $trimmed)) {
                    continue;
                }
                $inner = trim($trimmed, '|');
                $cells = array_map('trim', explode('|', $inner));
                $current[] = $cells;
            } else {
                if (count($current) >= 2) {
                    $tables[] = $current;
                }
                $current = [];
            }
        }

        if (count($current) >= 2) {
            $tables[] = $current;
        }

        return $tables;
    }
}
