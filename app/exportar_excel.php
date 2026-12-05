<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/storage.php';

requireLogin();

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Cache-Control: max-age=0');
header('Pragma: public');

function xmlEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function formatFechaHora(?string $value): array
{
    $raw = trim((string) $value);

    if ($raw === '') {
        return ['' , ''];
    }

    try {
        $dateTime = new DateTime($raw);
        return [$dateTime->format('d/m/Y'), $dateTime->format('H:i:s')];
    } catch (Exception $exception) {
        $parts = explode(' ', $raw, 2);
        return [$parts[0] ?? '', $parts[1] ?? ''];
    }
}

$marcaciones = loadMarcaciones();
$dniFilter = preg_replace('/\D+/', '', trim($_GET['dni'] ?? ''));
$desde = trim((string) ($_GET['desde'] ?? ''));
$hasta = trim((string) ($_GET['hasta'] ?? ''));

$today = date('Y-m-d');
$startDate = $today;
$endDate = $today;

if ($desde !== '') {
    $parsedDesde = DateTime::createFromFormat('Y-m-d', $desde);
    if ($parsedDesde !== false) {
        $startDate = $parsedDesde->format('Y-m-d');
    }
}

if ($hasta !== '') {
    $parsedHasta = DateTime::createFromFormat('Y-m-d', $hasta);
    if ($parsedHasta !== false) {
        $endDate = $parsedHasta->format('Y-m-d');
    }
}

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$rangeLabel = $startDate === $endDate
    ? $startDate
    : $startDate . ' al ' . $endDate;

$daysOfWeek = [
    'Monday' => 'Lunes',
    'Tuesday' => 'Martes',
    'Wednesday' => 'Miércoles',
    'Thursday' => 'Jueves',
    'Friday' => 'Viernes',
    'Saturday' => 'Sábado',
    'Sunday' => 'Domingo',
];

$rows = [];
foreach (array_reverse($marcaciones) as $row) {
    $fecha = trim((string) ($row['fecha'] ?? ''));
    if ($fecha === '') {
        $fechaHora = trim((string) ($row['fecha_hora'] ?? ''));
        if ($fechaHora !== '') {
            try {
                $dateTime = new DateTime($fechaHora);
                $fecha = $dateTime->format('Y-m-d');
            } catch (Exception $exception) {
                continue;
            }
        }
    }

    if ($fecha === '' || $fecha < $startDate || $fecha > $endDate) {
        continue;
    }

    $dni = trim((string) ($row['dni'] ?? ''));
    if ($dniFilter !== '' && $dni !== $dniFilter) {
        continue;
    }

    $rows[] = $row;
}

$horaLimite = '08:10:00';
$groupedData = [];
foreach ($rows as $row) {
    $dni = trim((string) ($row['dni'] ?? ''));
    $tipo = strtolower(trim((string) ($row['tipo'] ?? '')));
    $fecha = trim((string) ($row['fecha'] ?? ''));
    $fechaHora = trim((string) ($row['fecha_hora'] ?? ''));
    if ($dni === '' || $fecha === '' || $fechaHora === '') {
        continue;
    }

    $key = $dni . '|' . $fecha;
    if (!isset($groupedData[$key])) {
        try {
            $dateTime = new DateTime($fecha);
            $dayName = $daysOfWeek[$dateTime->format('l')] ?? $dateTime->format('l');
        } catch (Exception $exception) {
            $dayName = '';
        }

        $groupedData[$key] = [
            'dni' => $dni,
            'nombres' => trim((string) ($row['nombres'] ?? '')),
            'fecha' => $fecha,
            'dia' => $dayName,
            'entrada' => '',
            'entrada_full' => '',
            'salida' => '',
            'salida_full' => '',
            'origen' => '',
            'estado' => '',
        ];
    }

    if ($tipo === 'entrada') {
        if ($groupedData[$key]['entrada_full'] === '' || $fechaHora > $groupedData[$key]['entrada_full']) {
            $groupedData[$key]['entrada_full'] = $fechaHora;
            $groupedData[$key]['entrada'] = substr($fechaHora, 11, 8);
            if ($groupedData[$key]['origen'] === '') {
                $groupedData[$key]['origen'] = trim((string) ($row['origen'] ?? ''));
            }
        }
    } elseif ($tipo === 'salida') {
        if ($groupedData[$key]['salida_full'] === '' || $fechaHora > $groupedData[$key]['salida_full']) {
            $groupedData[$key]['salida_full'] = $fechaHora;
            $groupedData[$key]['salida'] = substr($fechaHora, 11, 8);
            if ($groupedData[$key]['origen'] === '') {
                $groupedData[$key]['origen'] = trim((string) ($row['origen'] ?? ''));
            }
        }
    }
}

foreach ($groupedData as &$group) {
    if ($group['entrada_full'] !== '') {
        $horaMarcacion = substr($group['entrada_full'], 11, 8);
        $group['estado'] = ($horaMarcacion !== '' && $horaMarcacion <= $horaLimite) ? 'Puntual' : 'Tardanza';
    }
}
unset($group);

$rows = array_values($groupedData);

$fileName = 'reporte_asistencia_' . ($dniFilter !== '' ? $dniFilter . '_' : '') . str_replace('-', '', $startDate);
if ($startDate !== $endDate) {
    $fileName .= '_' . str_replace('-', '', $endDate);
}
$fileName .= '.xls';
header('Content-Disposition: attachment; filename="' . $fileName . '"');

// Generar Excel simple (XML Spreadsheet 2003, compatible con Excel)
echo "<?xml version=\"1.0\"?>\n";
echo "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:o=\"urn:schemas-microsoft-com:office:office\" xmlns:x=\"urn:schemas-microsoft-com:office:excel\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n";
echo "<Styles>
<Style ss:ID=\"title\"><Font ss:Bold=\"1\" ss:Size=\"14\"/><Alignment ss:Horizontal=\"Center\"/><Interior ss:Color=\"#EAF3FF\" ss:Pattern=\"Solid\"/></Style>
<Style ss:ID=\"header\"><Font ss:Bold=\"1\" ss:Color=\"#FFFFFF\"/><Interior ss:Color=\"#1A7EC6\" ss:Pattern=\"Solid\"/><Alignment ss:Horizontal=\"Center\"/></Style>
<Style ss:ID=\"cell\"><Alignment ss:Vertical=\"Center\"/></Style>
<Style ss:ID=\"center\"><Alignment ss:Horizontal=\"Center\" ss:Vertical=\"Center\"/></Style>
</Styles>\n";
echo "<Worksheet ss:Name=\"Asistencias\"><Table>\n";
echo "<Column ss:Width=\"45\"/><Column ss:Width=\"95\"/><Column ss:Width=\"220\"/><Column ss:Width=\"90\"/><Column ss:Width=\"90\"/><Column ss:Width=\"120\"/><Column ss:Width=\"90\"/><Column ss:Width=\"120\"/><Column ss:Width=\"120\"/>\n";
echo "<Row><Cell ss:MergeAcross=\"8\" ss:StyleID=\"title\"><Data ss:Type=\"String\">Reporte de Asistencia</Data></Cell></Row>\n";
echo "<Row><Cell ss:MergeAcross=\"8\"><Data ss:Type=\"String\">Fecha del reporte: " . xmlEscape($rangeLabel) . "</Data></Cell></Row>\n";
echo "<Row>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">#</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">DNI</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">Nombres</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">Fecha</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">Día</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">Entrada</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">Estado</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">Salida</Data></Cell>";
echo "<Cell ss:StyleID=\"header\"><Data ss:Type=\"String\">Origen</Data></Cell>";
echo "</Row>\n";

$counter = 1;
foreach ($rows as $row) {
    echo "<Row>";
    echo "<Cell ss:StyleID=\"center\"><Data ss:Type=\"Number\">" . (int) $counter . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"cell\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['dni'] ?? '')) . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"cell\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['nombres'] ?? '')) . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"center\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['fecha'] ?? '')) . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"center\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['dia'] ?? '')) . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"center\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['entrada'] ?? '')) . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"center\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['estado'] ?? '')) . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"center\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['salida'] ?? '')) . "</Data></Cell>";
    echo "<Cell ss:StyleID=\"cell\"><Data ss:Type=\"String\">" . xmlEscape((string) ($row['origen'] ?? '')) . "</Data></Cell>";
    echo "</Row>\n";
    $counter++;
}
echo "</Table></Worksheet></Workbook>\n";
