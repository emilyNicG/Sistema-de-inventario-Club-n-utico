<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$autoload = __DIR__ . '/../../vendor/autoload.php';
if (!file_exists($autoload)) { die('Composer no instalado'); }
require $autoload;

$spread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sh = $spread->getActiveSheet();
$sh->setTitle('Productos');

// Header
$sh->setCellValue('A1','Categoría');
$sh->setCellValue('B1','Código');
$sh->setCellValue('C1','Nombre del Producto');
$sh->setCellValue('D1','Unidad de Medida');
$sh->setCellValue('E1','Stock Mínimo');
$sh->setCellValue('F1','Stock Máximo');

$sh->getStyle('A1:F1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
$sh->getStyle('A1:F1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('0f2a4a');

// Example rows
$examples = [
    ['Limpieza','B220','BOLSAS BASURA DE 220L','Und',50,500],
    ['Ferretería','768','CINTA DE EMBALAJE 2" TRANSPARENTE','Und',10,100],
    ['Eléctrico','GY02699','ENCHUFE MENNEKE AEREO 2X32A','Und',5,50],
    ['Jardinería','JARD108','ABAMEX 1.8 EC X 1LITRO','Frasco',2,20],
    ['Mecánico','MEC-001','ACEITE MOTOR 15W40 X 1GALON','Glns',10,100],
];
foreach ($examples as $i => $row) {
    $r = $i + 2;
    $sh->setCellValue("A{$r}",$row[0]);
    $sh->setCellValue("B{$r}",$row[1]);
    $sh->setCellValue("C{$r}",$row[2]);
    $sh->setCellValue("D{$r}",$row[3]);
    $sh->setCellValue("E{$r}",$row[4]);
    $sh->setCellValue("F{$r}",$row[5]);
}

foreach (['A'=>20,'B'=>22,'C'=>55,'D'=>15,'E'=>14,'F'=>14] as $col=>$w)
    $sh->getColumnDimension($col)->setWidth($w);

ob_end_clean();
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Plantilla_Productos_CNP.xlsx"');
(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spread))->save('php://output');
exit;
