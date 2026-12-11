<?php
require_once __DIR__ . '/../../../../util/Seguridad/verificar.php';
require_once __DIR__ . '/../util/db.php';
require_once __DIR__ . '/../util/vigencia_accesos.php';
require_once __DIR__ . '/../util/listado_accesos.php';
require_once __DIR__ . '/../../../../util/Seguridad/modulos.php';
requerirSesion();
$empresaOpenDoors = empresaOpenDoors();

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$embed = isset($_GET['embed']);
$eliminar = ($_GET['modo'] ?? '') === 'eliminar';
$titulo = $eliminar ? 'Eliminar accesos' : 'Habilitar/Deshabilitar accesos';
$idEmpresa = (int) $empresaOpenDoors['id_empresa'];
$eliminado = $eliminar && !empty($_SESSION['acceso_ocultado'][$idEmpresa]);
if ($eliminado) {
    unset($_SESSION['acceso_ocultado'][$idEmpresa]);
}
$accesos = [];
$error = '';
$resultado = ['total' => 0, 'pagina' => 1, 'paginas' => 1];
try {
    $filtros = parametrosListadoAccesos($_GET);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    exit($e->getMessage());
}

// Solo accesos de la empresa de la cuenta con sesión iniciada
try {
    $resultado = consultarListadoAccesos(getOpenDoorsPDO(), $idEmpresa, $empresaOpenDoors['nombre_empresa'], $filtros, false);
    $accesos = $resultado['accesos'];
} catch (PDOException | LogicException $e) {
    error_log('Error en busquedaAccesoRevocar: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar los accesos.';
}

$si = fn($v) => $v ? 'Sí' : 'No';
$retorno = array_filter($filtros, static fn(string $valor): bool => $valor !== '');
$hayFiltros = array_filter($retorno, static fn(string $valor, string $clave): bool => $clave !== 'pagina', ARRAY_FILTER_USE_BOTH);
$retorno['pagina'] = (string) $resultado['pagina'];
$parametrosLista = $retorno;
if ($eliminar) $parametrosLista['modo'] = 'eliminar';
if ($embed) $parametrosLista['embed'] = '1';
if (isset($_GET['empresa'])) $parametrosLista['empresa'] = (string) $idEmpresa;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($titulo) ?> | Administrar Alojamiento</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; background: <?= $embed ? '#fff' : '#f2f5f7' ?>; color: #1b2a35; padding: 24px; }
        .panel { max-width: 1200px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { font-size: 1.4rem; margin-bottom: 18px; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 8px; }
        .filtros label { display: block; font-size: .8rem; color: #6b7a86; margin-bottom: 4px; }
        .filtros input, .filtros select { width: 100%; padding: 9px 10px; border: 1px solid #cfd8de; border-radius: 8px; font: inherit; background: #fff; }
        .filtros input:focus, .filtros select:focus { outline: 2px solid #3a8fb7; border-color: transparent; }
        .contador { font-size: .85rem; color: #6b7a86; margin: 10px 0 14px; }
        .tabla { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #e1e8ec; white-space: nowrap; }
        th { color: #6b7a86; font-weight: 600; background: #f7f9fa; }
        .btn-fila { display: inline-block; padding: 5px 12px; border-radius: 6px; color: #fff; text-decoration: none; font-weight: 600; font-size: .85rem; }
        .btn-fila.revocar { background: #b3261e; }
        .btn-fila.conceder { background: #25a244; }
        .vacio { text-align: center; color: #6b7a86; padding: 20px 0; }
        .exito { background: #e6f4ea; color: #1e7e34; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; }
        .si { color: #1e8e3e; font-weight: 700; }
        .no { color: #c0392b; font-weight: 700; }
        .paginacion { display: flex; gap: 12px; align-items: center; margin-top: 16px; }
        .paginacion a, .buscar { padding: 8px 14px; background: #3a8fb7; color: #fff; border: 0; border-radius: 6px; text-decoration: none; cursor: pointer; }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
    <section class="panel">
        <h1><?= $h($titulo) ?></h1>
        <?php if ($eliminado): ?><p class="exito" role="status">El acceso se eliminó de la lista.</p><?php endif; ?>

        <?php if ($error): ?>
            <p class="vacio"><?= $h($error) ?></p>
        <?php else: ?>
            <form method="get">
            <?php if ($eliminar): ?><input type="hidden" name="modo" value="eliminar"><?php endif; ?>
            <?php if ($embed): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <?php if (isset($_GET['empresa'])): ?><input type="hidden" name="empresa" value="<?= $idEmpresa ?>"><?php endif; ?>
            <div class="filtros">
                <div><label for="f-id">ID acceso</label><input type="search" id="f-id" name="f_id" value="<?= $h($filtros['f_id']) ?>" autocomplete="off"></div>
                <div><label for="f-desde">Activo desde (a partir de)</label><input type="date" id="f-desde" name="f_desde" value="<?= $h($filtros['f_desde']) ?>"></div>
                <div><label for="f-hasta">Activo hasta (hasta)</label><input type="date" id="f-hasta" name="f_hasta" value="<?= $h($filtros['f_hasta']) ?>"></div>
                <div><label for="f-local">Local</label><input type="search" id="f-local" name="f_local" value="<?= $h($filtros['f_local']) ?>" autocomplete="off"></div>
                <div><label for="f-empresa">Empresa</label><input type="search" id="f-empresa" name="f_empresa" value="<?= $h($filtros['f_empresa']) ?>" autocomplete="off"></div>
                <div><label for="f-ejecutado">Ejecutado</label>
                    <select id="f-ejecutado" name="f_ejecutado"><option value="">Todos</option><?php foreach (['Sí', 'No'] as $opcion): ?><option<?= $filtros['f_ejecutado'] === $opcion ? ' selected' : '' ?>><?= $opcion ?></option><?php endforeach; ?></select></div>
                <div><label for="f-habilitado">Habilitado</label>
                    <select id="f-habilitado" name="f_habilitado"><option value="">Todos</option><?php foreach (['Sí', 'No'] as $opcion): ?><option<?= $filtros['f_habilitado'] === $opcion ? ' selected' : '' ?>><?= $opcion ?></option><?php endforeach; ?></select></div>
                <div><label for="f-enrango">¿Se puede usar?</label>
                    <select id="f-enrango" name="f_enrango"><option value="">Todos</option><?php foreach (['Sí', 'No'] as $opcion): ?><option<?= $filtros['f_enrango'] === $opcion ? ' selected' : '' ?>><?= $opcion ?></option><?php endforeach; ?></select></div>
            </div>
            <button type="submit" class="buscar">Buscar</button>
            </form>
            <p class="contador" id="contador" aria-live="polite"><?= $resultado['total'] ?> acceso(s) encontrado(s)</p>
            <?php if (!$accesos): ?><p class="vacio" id="sinResultados"><?= $hayFiltros ? 'Ningún acceso coincide con los filtros.' : 'Tu empresa no tiene accesos registrados.' ?></p><?php else: ?>
            <div class="tabla">
                <table>
                    <thead>
                        <tr><th>ID</th><th>Activo desde</th><th>Activo hasta</th><th>Local</th><th>Empresa</th><th>Ejecutado</th><th>Habilitado</th><th>¿Se puede usar?</th><th>Acción</th></tr>
                    </thead>
                    <tbody id="cuerpo">
                        <?php foreach ($accesos as $a): $zona = $a['zonaHoraria']; ?>
                            <tr data-desde="<?= $h(mostrarFechaAcceso($a['activo_desde'], $zona, 'Y-m-d')) ?>" data-hasta="<?= $h(mostrarFechaAcceso($a['activo_hasta'], $zona, 'Y-m-d')) ?>">
                                <td><?= (int) $a['id_acceso'] ?></td>
                                <td><?= $h(mostrarFechaAcceso($a['activo_desde'], $zona, 'd/m/Y H:i | \U\T\C P')) ?></td>
                                <td><?= $h(mostrarFechaAcceso($a['activo_hasta'], $zona, 'd/m/Y H:i | \U\T\C P')) ?></td>
                                <td><?= $h($a['nombre_local']) ?></td>
                                <td><?= $h($a['nombre_empresa']) ?></td>
                                <td><?= $si($a['ejecutado']) ?></td>
                                <td><?= $si($a['habilitado']) ?></td>
                                <td class="<?= $a['en_rango'] ? 'si' : 'no' ?>"><?= $si($a['en_rango']) ?></td>
                                <td><a class="btn-fila <?= $eliminar || $a['habilitado'] ? 'revocar' : 'conceder' ?>" href="<?= $h(urlListadoAccesos(urlEmpresaOpenDoors('revocarAcceso?id=' . (int) $a['id_acceso'] . ($eliminar ? '&modo=eliminar' : '&origen=busqueda') . ($embed ? '&embed=1' : ''), $idEmpresa), $retorno)) ?>"><?= $eliminar ? 'Eliminar' : ($a['habilitado'] ? 'Deshabilitar' : 'Habilitar') ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <?php if ($resultado['paginas'] > 1): ?>
            <nav class="paginacion" aria-label="Páginas de accesos">
                <?php if ($resultado['pagina'] > 1): ?><a href="<?= $h(urlListadoAccesos('busquedaAccesoRevocar', array_merge($parametrosLista, ['pagina' => $resultado['pagina'] - 1]))) ?>">Anterior</a><?php endif; ?>
                <span>Página <?= $resultado['pagina'] ?> de <?= $resultado['paginas'] ?></span>
                <?php if ($resultado['pagina'] < $resultado['paginas']): ?><a href="<?= $h(urlListadoAccesos('busquedaAccesoRevocar', array_merge($parametrosLista, ['pagina' => $resultado['pagina'] + 1]))) ?>">Siguiente</a><?php endif; ?>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</body>
</html>
