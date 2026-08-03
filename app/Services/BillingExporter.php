<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Renders the billing report as a real .xlsx workbook.
 *
 * Two sheets on purpose: the detail is what you audit a single service against,
 * and the per-employee summary is what you actually read. Putting both in one
 * sheet forces the reader to scroll past hundreds of rows to reach the totals.
 *
 * Rows come from BillingReport, never from a query of its own, so the download
 * always matches the screen it was requested from.
 */
class BillingExporter
{
    private const CURRENCY_FORMAT = '#,##0.00';

    private const HEADER_FILL = 'FF1F2937';

    public function __construct(
        private BillingReport $report
    ) {}

    public function download(int $year, int $month, ?int $employeeId = null, ?string $employeeName = null): StreamedResponse
    {
        $rows = $this->report->rows($year, $month, $employeeId);
        $summary = $this->report->summary($rows);

        $spreadsheet = new Spreadsheet;
        $this->buildDetailSheet($spreadsheet, $rows, $summary['totals'], $year, $month);
        $this->buildSummarySheet($spreadsheet, $summary);
        $spreadsheet->setActiveSheetIndex(0);

        $filename = $this->filename($year, $month, $employeeName);

        return new StreamedResponse(function () use ($spreadsheet) {
            // php://output so the workbook is never written to disk — nothing to
            // clean up, and no temp file holding salon revenue.
            (new Xlsx($spreadsheet))->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private function buildDetailSheet(Spreadsheet $spreadsheet, Collection $rows, array $totals, int $year, int $month): void
    {
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Facturación');

        $headers = [
            'Empleado', 'Fecha', 'Cliente', 'Servicio',
            'Precio', 'Adicionales', 'Descuentos', 'Facturado',
            '% Comisión', 'Comisión', 'Liquidado',
        ];

        $sheet->fromArray($headers, null, 'A1');
        $this->styleHeaderRow($sheet, 'A1:K1');

        $rowNumber = 2;

        foreach ($rows as $row) {
            $sheet->fromArray([
                $row['employee'],
                $row['date'] ? Carbon::parse($row['date'])->format('d/m/Y') : '',
                $row['client'],
                $row['service'],
                $row['final_price'],
                $row['additives'],
                $row['discounts'],
                $row['invoiced'],
                $row['commission_rate'] / 100,
                $row['commission'],
                $row['settled'] ? 'Sí' : 'No',
            ], null, 'A'.$rowNumber);

            $rowNumber++;
        }

        $lastDataRow = $rowNumber - 1;

        if ($rows->isNotEmpty()) {
            $sheet->getStyle("E2:H{$lastDataRow}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            $sheet->getStyle("J2:J{$lastDataRow}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            $sheet->getStyle("I2:I{$lastDataRow}")->getNumberFormat()->setFormatCode('0%');
        }

        // TOTAL row. Written as a real SUM formula, not a precomputed literal, so
        // the number stays right if someone filters or deletes rows in Excel.
        $totalRow = $lastDataRow + 1;
        $sheet->setCellValue("A{$totalRow}", 'TOTAL');
        $sheet->setCellValue("D{$totalRow}", $totals['count'].' servicio(s)');

        if ($rows->isNotEmpty()) {
            $sheet->setCellValue("H{$totalRow}", "=SUM(H2:H{$lastDataRow})");
            $sheet->setCellValue("J{$totalRow}", "=SUM(J2:J{$lastDataRow})");
        } else {
            $sheet->setCellValue("H{$totalRow}", 0);
            $sheet->setCellValue("J{$totalRow}", 0);
        }

        $sheet->getStyle("A{$totalRow}:K{$totalRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$totalRow}:K{$totalRow}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("H{$totalRow}:J{$totalRow}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

        $period = Carbon::create($year, $month, 1)->locale('es')->isoFormat('MMMM YYYY');
        $sheet->setCellValue('A'.($totalRow + 2), 'Periodo: '.$period);
        $sheet->setCellValue('A'.($totalRow + 3), 'Solo atenciones cerradas o pagadas. Las canceladas no se incluyen.');

        $this->autoSize($sheet, 'A', 'K');
        $sheet->freezePane('A2');
    }

    private function buildSummarySheet(Spreadsheet $spreadsheet, array $summary): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Resumen por empleado');

        $sheet->fromArray(['Empleado', 'Servicios', 'Facturado', 'Comisión'], null, 'A1');
        $this->styleHeaderRow($sheet, 'A1:D1');

        $rowNumber = 2;

        foreach ($summary['per_employee'] as $entry) {
            $sheet->fromArray([
                $entry['employee'],
                $entry['count'],
                $entry['invoiced'],
                $entry['commission'],
            ], null, 'A'.$rowNumber);

            $rowNumber++;
        }

        $lastDataRow = $rowNumber - 1;

        if ($summary['per_employee'] !== []) {
            $sheet->getStyle("C2:D{$lastDataRow}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
        }

        $totalRow = $lastDataRow + 1;
        $sheet->setCellValue("A{$totalRow}", 'TOTAL');
        $sheet->setCellValue("B{$totalRow}", $summary['totals']['count']);
        $sheet->setCellValue("C{$totalRow}", $summary['totals']['invoiced']);
        $sheet->setCellValue("D{$totalRow}", $summary['totals']['commission']);

        $sheet->getStyle("A{$totalRow}:D{$totalRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$totalRow}:D{$totalRow}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("C{$totalRow}:D{$totalRow}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);

        $this->autoSize($sheet, 'A', 'D');
    }

    private function styleHeaderRow($sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::HEADER_FILL);
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    private function autoSize($sheet, string $from, string $to): void
    {
        foreach (range($from, $to) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
    }

    private function filename(int $year, int $month, ?string $employeeName): string
    {
        $parts = ['facturacion', sprintf('%04d-%02d', $year, $month)];

        if ($employeeName) {
            // Str::slug, not iconv('ASCII//TRANSLIT'): iconv's transliteration is
            // platform dependent and renders "Gómez" as "G'omez" on Windows,
            // leaking a quote into a Content-Disposition header. Str::slug is
            // deterministic everywhere and already filesystem safe.
            $parts[] = Str::slug($employeeName);
        }

        return implode('_', $parts).'.xlsx';
    }
}
