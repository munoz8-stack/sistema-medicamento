<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exporta un reporte (estructura de ReporteService) a PDF (DomPDF) o Excel (PhpSpreadsheet).
 */
class ExportService
{
    public function nombreArchivo(array $r, string $ext): string
    {
        return 'reporte_'.$r['tipo'].'_'.now()->format('Ymd_His').'.'.$ext;
    }

    public function pdf(array $r, string $usuario)
    {
        $orientacion = count($r['columnas']) > 6 ? 'landscape' : 'portrait';

        return Pdf::loadView('reportes.pdf', ['r' => $r, 'usuario' => $usuario])
            ->setPaper('a4', $orientacion)
            ->download($this->nombreArchivo($r, 'pdf'));
    }

    public function excel(array $r, string $usuario): StreamedResponse
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle(mb_substr($r['titulo'], 0, 31));
        $cols = array_keys($r['columnas']);
        $ultimaCol = Coordinate::stringFromColumnIndex(count($cols));

        $encabezado = [
            [$r['establecimiento']],
            [$r['area']],
            [mb_strtoupper($r['titulo'])],
            [$r['subtitulo'] ?? ''],
            ['Fecha del reporte: '.$r['fecha']->format('d/m/Y H:i').'   ·   Responsable del inventario: '.($r['responsable'] ?? '—').'   ·   Generado por: '.$usuario],
        ];
        foreach ($encabezado as $i => $linea) {
            $hoja->setCellValue('A'.($i + 1), $linea[0]);
            $hoja->mergeCells("A".($i + 1).":{$ultimaCol}".($i + 1));
        }
        $hoja->getStyle('A1:A3')->getFont()->setBold(true);
        $hoja->getStyle('A1')->getFont()->setSize(14);

        $filaTitulos = 7;
        foreach ($cols as $i => $c) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$filaTitulos, $r['columnas'][$c]);
        }
        $rango = "A{$filaTitulos}:{$ultimaCol}{$filaTitulos}";
        $hoja->getStyle($rango)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0B5CAD');

        $n = $filaTitulos + 1;
        foreach ($r['filas'] as $fila) {
            foreach ($cols as $i => $c) {
                $celda = Coordinate::stringFromColumnIndex($i + 1).$n;
                $valor = $fila[$c] ?? '';
                if ($c === 'codigo') {
                    $hoja->setCellValueExplicit($celda, (string) $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $hoja->setCellValue($celda, $valor);
                }
            }
            $n++;
        }
        if (! empty($r['totales'])) {
            $hoja->setCellValue("A{$n}", 'TOTAL');
            foreach ($cols as $i => $c) {
                if (array_key_exists($c, $r['totales'])) {
                    $hoja->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$n, $r['totales'][$c]);
                }
            }
            $hoja->getStyle("A{$n}:{$ultimaCol}{$n}")->getFont()->setBold(true);
        }
        foreach (range(1, count($cols)) as $i) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $hoja->freezePane('A'.($filaTitulos + 1));

        return new StreamedResponse(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$this->nombreArchivo($r, 'xlsx').'"',
            'Cache-Control' => 'max-age=0',
        ]);
    }
}
