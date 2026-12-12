<?php
// ============================================================
//  ML Sheet Detector — Club Náutico Poseidón
//  Detecta automáticamente qué hoja de Excel corresponde
//  al módulo en el que se está importando.
//  Usa reconocimiento de patrones sobre los encabezados.
// ============================================================

class MLSheetDetector {

    // Patrones conocidos para cada tipo de hoja
    // Cada patrón tiene palabras clave y un peso
    private static $patrones = [
        'productos' => [
            'keywords' => ['codigo','código','producto','nombre','categoría','categoria','unidad','item'],
            'required' => ['codigo|código|item', 'nombre|producto'],
            'exclude'  => ['stock','cantidad','ingreso','salida','fecha'],
        ],
        'inventario_inicial' => [
            'keywords' => ['stock','inventario','inicial','cantidad','codigo','código','nombre','fecha'],
            'required' => ['stock|cantidad', 'codigo|código|nombre'],
            'exclude'  => ['ingreso','salida','total'],
        ],
        'ingresos' => [
            'keywords' => ['ingreso','entrada','fecha','cantidad','codigo','código','nombre'],
            'required' => ['fecha', 'cantidad|ingreso'],
            'exclude'  => ['salida','stock inicial'],
        ],
        'salidas' => [
            'keywords' => ['salida','egreso','fecha','cantidad','codigo','código','nombre','pedido'],
            'required' => ['fecha', 'cantidad|salida|pedido'],
            'exclude'  => ['ingreso','stock inicial'],
        ],
    ];

    /**
     * Analiza todas las hojas de un Spreadsheet y detecta
     * cuál es la más apropiada para el módulo indicado.
     *
     * @param \PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet
     * @param string $modulo  productos|inventario_inicial|ingresos|salidas
     * @return array ['sheet' => SheetObject, 'nombre' => string, 'confianza' => float, 'razon' => string]
     */
    public static function detectar($spreadsheet, string $modulo): array {
        $sheetNames = $spreadsheet->getSheetNames();
        $scores     = [];

        foreach ($sheetNames as $idx => $nombre) {
            $sheet = $spreadsheet->getSheet($idx);

            // Score 1: nombre de la hoja
            $nombreScore = self::scoreNombre($nombre, $modulo);

            // Score 2: análisis de encabezados (primeras 5 filas)
            $headerScore = self::scoreHeaders($sheet, $modulo);

            // Score 3: análisis de contenido (primeras 20 filas de datos)
            $contentScore = self::scoreContent($sheet, $modulo);

            $totalScore = ($nombreScore * 0.4) + ($headerScore * 0.4) + ($contentScore * 0.2);

            $scores[$nombre] = [
                'idx'          => $idx,
                'nombre'       => $nombre,
                'score'        => $totalScore,
                'nombreScore'  => $nombreScore,
                'headerScore'  => $headerScore,
                'contentScore' => $contentScore,
            ];
        }

        // Sort by score descending
        uasort($scores, fn($a,$b) => $b['score'] <=> $a['score']);
        $best = array_values($scores)[0];

        $confianza = min(100, round($best['score'] * 100));
        $razon = self::generarRazon($best, $modulo);

        return [
            'sheet'      => $spreadsheet->getSheet($best['idx']),
            'nombre'     => $best['nombre'],
            'confianza'  => $confianza,
            'razon'      => $razon,
            'todos'      => $scores,
        ];
    }

    /**
     * Puntúa el nombre de la hoja comparándolo con el módulo
     */
    private static function scoreNombre(string $nombre, string $modulo): float {
        $n = strtolower(trim($nombre));
        $n = self::normalizar($n);

        $mapas = [
            'productos'           => ['producto','products','catalogo','catálogo','items','articulos','artículos'],
            'inventario_inicial'  => ['inventario','inicial','stock','inv inicial','inv. inicial','inventario inicial'],
            'ingresos'            => ['ingreso','ingresos','entrada','entradas','compras','input'],
            'salidas'             => ['salida','salidas','egreso','egresos','salida de productos','output'],
        ];

        $keywords = $mapas[$modulo] ?? [];
        foreach ($keywords as $kw) {
            if (str_contains($n, $kw)) return 1.0;
        }

        // Partial match
        foreach ($keywords as $kw) {
            similar_text($n, $kw, $pct);
            if ($pct > 70) return 0.7;
        }

        return 0.0;
    }

    /**
     * Analiza los encabezados de la hoja
     */
    private static function scoreHeaders($sheet, string $modulo): float {
        $patrones   = self::$patrones[$modulo];
        $foundKeys  = [];
        $score      = 0.0;

        // Read first 5 rows to find headers
        for ($row = 1; $row <= 5; $row++) {
            for ($col = 1; $col <= 12; $col++) {
                $val = $sheet->getCellByColumnAndRow($col, $row)->getValue();
                if ($val === null || $val === '') continue;
                $val = strtolower(trim((string)$val));
                $val = self::normalizar($val);
                $foundKeys[] = $val;
            }
        }

        $foundStr = implode(' ', $foundKeys);

        // Check keywords
        $keywordHits = 0;
        foreach ($patrones['keywords'] as $kw) {
            if (str_contains($foundStr, $kw)) $keywordHits++;
        }
        $score += ($keywordHits / count($patrones['keywords'])) * 0.6;

        // Check required patterns (OR groups)
        $requiredMet = 0;
        foreach ($patrones['required'] as $req) {
            $options = explode('|', $req);
            foreach ($options as $opt) {
                if (str_contains($foundStr, $opt)) { $requiredMet++; break; }
            }
        }
        $score += ($requiredMet / count($patrones['required'])) * 0.4;

        // Penalty for excluded words
        foreach ($patrones['exclude'] as $ex) {
            if (str_contains($foundStr, $ex)) $score *= 0.7;
        }

        return min(1.0, $score);
    }

    /**
     * Analiza el contenido para detectar patrones de datos
     */
    private static function scoreContent($sheet, string $modulo): float {
        $score      = 0.0;
        $dataRows   = 0;
        $validRows  = 0;

        for ($row = 3; $row <= 25; $row++) {
            $rowData = [];
            for ($col = 1; $col <= 10; $col++) {
                $val = $sheet->getCellByColumnAndRow($col, $row)->getValue();
                if ($val !== null && trim((string)$val) !== '') {
                    $rowData[] = $val;
                }
            }
            if (empty($rowData)) continue;
            $dataRows++;

            // Check if row looks like expected data for this module
            if ($modulo === 'productos') {
                // Has text in nombre-like column and string code
                if (count($rowData) >= 2) $validRows++;
            } elseif ($modulo === 'inventario_inicial') {
                // Has a date-like value and a number
                $hasDate = false; $hasNum = false;
                foreach ($rowData as $v) {
                    if ($v instanceof \DateTime || $v instanceof \PhpOffice\PhpSpreadsheet\Shared\Date) $hasDate = true;
                    if (is_numeric($v)) $hasNum = true;
                }
                if ($hasDate && $hasNum) $validRows++;
            } elseif (in_array($modulo, ['ingresos','salidas'])) {
                $hasDate = false; $hasNum = false;
                foreach ($rowData as $v) {
                    if ($v instanceof \DateTime) $hasDate = true;
                    if (is_numeric($v) && $v > 0) $hasNum = true;
                }
                if ($hasDate && $hasNum) $validRows++;
            }
        }

        if ($dataRows > 0) {
            $score = $validRows / $dataRows;
        }

        return min(1.0, $score);
    }

    private static function normalizar(string $s): string {
        $map = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u'];
        return strtr($s, $map);
    }

    private static function generarRazon(array $best, string $modulo): string {
        $conf = round($best['score'] * 100);
        $nombre = $best['nombre'];
        if ($conf >= 80) return "Hoja \"$nombre\" detectada con alta confianza ($conf%) para importar $modulo.";
        if ($conf >= 50) return "Hoja \"$nombre\" detectada con confianza media ($conf%). Verifica que los datos sean correctos.";
        return "Hoja \"$nombre\" seleccionada con baja confianza ($conf%). Considera revisar el formato del archivo.";
    }
}
