<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';

requireLogin();

$error = '';
$rows = [];

$hoy = date('Y-m-d');
$totalRecords = 0;
$filteredRecords = 0;

$marcaciones = loadMarcaciones();
$totalRecords = count($marcaciones);

$weekStart = date('Y-m-d', strtotime('monday this week', strtotime($hoy)));
$weekEnd = date('Y-m-d', strtotime('friday this week', strtotime($hoy)));

foreach (array_reverse($marcaciones) as $row) {
    if (strpos((string) $row['fecha_hora'], $hoy) === 0) {
        $rows[] = $row;
        $filteredRecords++;
    }
}

$horaLimite = '08:10:00';
$groupedData = [];
foreach ($rows as $row) {
    $dni = trim((string) ($row['dni'] ?? ''));
    $tipo = strtolower(trim((string) ($row['tipo'] ?? '')));
    $fechaHora = trim((string) ($row['fecha_hora'] ?? ''));
    if ($dni === '' || $fechaHora === '') {
        continue;
    }

    if (!isset($groupedData[$dni])) {
        $groupedData[$dni] = [
            'dni' => $dni,
            'nombres' => trim((string) ($row['nombres'] ?? '')),
            'entrada' => '',
            'entrada_full' => '',
            'salida' => '',
            'salida_full' => '',
            'origen' => '',
            'estado' => '',
        ];
    }

    if ($tipo === 'entrada') {
        if ($groupedData[$dni]['entrada_full'] === '' || $fechaHora > $groupedData[$dni]['entrada_full']) {
            $groupedData[$dni]['entrada_full'] = $fechaHora;
            $groupedData[$dni]['entrada'] = substr($fechaHora, 11, 8);
            if ($groupedData[$dni]['origen'] === '') {
                $groupedData[$dni]['origen'] = trim((string) ($row['origen'] ?? ''));
            }
        }
    } elseif ($tipo === 'salida') {
        if ($groupedData[$dni]['salida_full'] === '' || $fechaHora > $groupedData[$dni]['salida_full']) {
            $groupedData[$dni]['salida_full'] = $fechaHora;
            $groupedData[$dni]['salida'] = substr($fechaHora, 11, 8);
            if ($groupedData[$dni]['origen'] === '') {
                $groupedData[$dni]['origen'] = trim((string) ($row['origen'] ?? ''));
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

$groupedRows = array_values($groupedData);

require_once __DIR__ . '/includes/header.php';

function reporteOrigen(string $origen): string
{
    $o = strtoupper($origen);
    if (strpos($o, 'EMERGENCIA') !== false) {
        return 'PIN de emergencia';
    }
    if (strpos($o, 'QR') !== false) {
        return 'QR + PIN';
    }
    return $origen !== '' ? $origen : '—';
}

ui_inicio([
    'titulo'   => 'Reporte del día',
    'activa'   => 'reporte',
    'migas'    => [['Inicio', 'index.php'], ['Reporte del día', null]],
    'acciones' => '<a class="btn btn-exito" href="exportar_excel.php" aria-label="Descargar en Excel">' . ui_icono('hoja') . '<span class="btn-texto">Descargar en Excel</span></a>',
]);
?>
            <div class="encabezado">
                <div>
                    <h1>Reporte de asistencia de hoy</h1>
                    <p class="fecha">Fecha: <?php echo date('d/m/Y'); ?> · actualizado a las <?php echo date('H:i:s'); ?> <span style="color:var(--texto-4)">· Total: <?php echo $totalRecords; ?> | Filtradas: <?php echo $filteredRecords; ?></span></p>
                </div>
                <div class="encabezado-acciones">
                    <a class="btn btn-secundario" href="reporte_hoy.php"><?= ui_icono('reloj', 'icono-sm') ?>Actualizar</a>
                </div>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error err" role="alert"><?= ui_icono('alerta') ?><span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php elseif (count($rows) === 0): ?>
                <div class="tarjeta">
                    <div class="vacio empty">
                        <span class="vacio-icono"><?= ui_icono('calendario', 'icono-lg') ?></span>
                        <h3>No hay marcaciones registradas hoy.</h3>
                        <p>Las entradas y salidas aparecen aquí apenas una docente marca con su QR.</p>
                        <a class="btn btn-primario" href="asistencias.php"><?= ui_icono('qr') ?>Ir a marcación por QR</a>
                    </div>
                </div>
            <?php else: ?>
                <section class="tarjeta container">
                    <div class="tarjeta-cabecera">
                        <div>
                            <h2>Detalle por docente</h2>
                            <p>Mostrando <span data-cuenta="#tablaReporte"><?= count($groupedRows) ?></span> de <?= count($groupedRows) ?></p>
                        </div>
                    </div>
                    <div class="tarjeta-cuerpo" style="padding-bottom:0">
                        <div class="filtros" style="margin-bottom:12px">
                            <div class="campo-con-icono">
                                <input class="campo" type="search" placeholder="Buscar por nombre o DNI" aria-label="Buscar en el reporte" data-filtrar="#tablaReporte" autocomplete="off">
                                <?= ui_icono('buscar') ?>
                            </div>
                            <select class="campo" aria-label="Filtrar por estado" data-filtrar-estado="#tablaReporte">
                                <option value="">Todos los estados</option>
                                <option value="Puntual">Puntual</option>
                                <option value="Tardanza">Tardanza</option>
                                <option value="sin-entrada">Sin entrada</option>
                            </select>
                        </div>
                    </div>
                    <div class="tabla-envoltura con-tarjetas">
                        <table class="tabla tabla-responsiva" id="tablaReporte">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Docente</th>
                                    <th>Entrada</th>
                                    <th>Estado</th>
                                    <th>Salida</th>
                                    <th>Origen</th>
                                    <th><span class="solo-lectores">Descargar</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($groupedRows as $index => $row): ?>
                                    <tr data-buscar="<?php echo htmlspecialchars($row['nombres'] . ' ' . $row['dni'], ENT_QUOTES, 'UTF-8'); ?>" data-estado="<?php echo htmlspecialchars($row['estado'] !== '' ? $row['estado'] : 'sin-entrada', ENT_QUOTES, 'UTF-8'); ?>">
                                        <td class="celda-oculta-movil"><span class="numero"><?php echo $index + 1; ?></span></td>
                                        <td class="celda-principal">
                                            <div class="persona">
                                                <?= ui_avatar((string) $row['nombres']) ?>
                                                <div class="persona-texto">
                                                    <span class="persona-nombre"><?php echo htmlspecialchars($row['nombres'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <span class="persona-dato">DNI <?php echo htmlspecialchars($row['dni'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Entrada"><?php echo $row['entrada'] !== '' ? '<span class="hora entrada">' . htmlspecialchars($row['entrada'], ENT_QUOTES, 'UTF-8') . '</span>' : '<span class="hora-vacia">—</span>'; ?></td>
                                        <td data-label="Estado"><?php echo $row['estado'] === 'Tardanza' ? '<span class="badge badge-aviso tardanza">Tardanza</span>' : ($row['estado'] === 'Puntual' ? '<span class="badge badge-exito puntual">Puntual</span>' : '<span class="badge badge-neutro">Sin entrada</span>'); ?></td>
                                        <td data-label="Salida"><?php echo $row['salida'] !== '' ? '<span class="hora salida">' . htmlspecialchars($row['salida'], ENT_QUOTES, 'UTF-8') . '</span>' : '<span class="hora-vacia">—</span>'; ?></td>
                                        <td data-label="Origen"><span class="persona-dato"><?php echo htmlspecialchars(reporteOrigen($row['origen']), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td class="celda-acciones">
                                            <a href="exportar_excel.php?dni=<?php echo urlencode($row['dni']); ?>&desde=<?php echo urlencode($weekStart); ?>&hasta=<?php echo urlencode($weekEnd); ?>" class="btn-icono exito btn-row-download" aria-label="Descargar reporte semanal de <?php echo htmlspecialchars($row['nombres'], ENT_QUOTES, 'UTF-8'); ?>" data-tip="Reporte semanal"><?= ui_icono('descargar') ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div class="vacio" data-sin-resultados="#tablaReporte" style="display:none">
                            <h3>Nada coincide con el filtro</h3>
                            <p>Prueba con otro nombre o con «Todos los estados».</p>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
<?php ui_fin(); ?>
