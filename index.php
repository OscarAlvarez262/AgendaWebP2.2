<?php

// Guardia: sin sesión no se entra (y de aquí salen $usuarioId y $usuarioNombre)
require __DIR__ . '/partes/sesion.php';

// Limpia un texto antes de mostrarlo (evita XSS)
function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

// '2026-10-08'  →  '08/10/2026'
function formatearFecha(string $fecha): string
{
    return date('d/m/Y', strtotime($fecha));
}

// Devuelve el HTML de la tarjeta de un evento
function mostrarEvento(array $ev): string
{
    $html  = '<article class="card">';
    $html .= '<div class="card__top">';
    $html .= '<span class="card__badge">' . e($ev['categoria']) . '</span>';

    if (!empty($ev['prioridad'])) {
        $prioridad = $ev['prioridad'];
        $html .= '<span class="prioridad prioridad--' . e($prioridad) . '">'
                . e(ucfirst($prioridad)) . '</span>';
    }

    $html .= '</div>';
    $html .= '<h2 class="card__title">' . e($ev['titulo']) . '</h2>';

    $cuando = formatearFecha($ev['fecha']);
    if (!empty($ev['hora'])) {
        $cuando .= ' · ' . substr($ev['hora'], 0, 5);
    }
    $html .= '<p class="card__meta"><time datetime="' . e($ev['fecha']) . '">'
           . e($cuando) . '</time></p>';

    if (!empty($ev['descripcion'])) {
        $html .= '<p class="card__text">' . nl2br(e($ev['descripcion'])) . '</p>';
    }

    $id = (int) $ev['id'];
    $html .= '<div class="card__actions">'
           . '<a href="editar.php?id=' . $id . '" class="btn-secondary btn-sm">Editar</a>'
           . '<form method="post" action="borrar.php" class="form-inline"'
           . ' onsubmit="return confirm(\'¿Borrar este evento? No se puede deshacer.\')">'
           . '<input type="hidden" name="id" value="' . $id . '">'
           . '<button type="submit" class="btn-danger btn-sm">Borrar</button>'
           . '</form></div>';

    return $html . '</article>';
}

require __DIR__ . '/partes/base_datos.php';

// --- Búsqueda (P9): texto + categoría, siempre solo mis eventos ---
$q = mb_substr(trim($_GET['q'] ?? ''), 0, 60);        // texto, máximo 60 caracteres
$categoriaId = (int) ($_GET['categoria'] ?? 0);        // 0 = todas

// Las categorías del filtro (también sirven para validar el id recibido)
$categorias = $mysqli->query('SELECT id, nombre FROM categorias ORDER BY nombre')->fetch_all(MYSQLI_ASSOC);
$idsValidos = array_map('intval', array_column($categorias, 'id'));
if (!in_array($categoriaId, $idsValidos, true)) {
    $categoriaId = 0;                                   // una categoría inventada = todas
}
$buscando = ($q !== '' || $categoriaId !== 0);

$condiciones = ['e.usuario_id = ?'];                    // SIEMPRE: solo mis eventos (P8)
$tipos       = 'i';
$valores     = [$usuarioId];

if ($q !== '') {
    // % y _ son comodines de LIKE: se escapan para buscarlos como texto normal
    $patron = '%' . addcslashes($q, '%_\\') . '%';
    $condiciones[] = '(e.titulo LIKE ? OR e.descripcion LIKE ?)';
    $tipos      .= 'ss';
    $valores[]   = $patron;
    $valores[]   = $patron;
}
if ($categoriaId !== 0) {
    $condiciones[] = 'e.categoria_id = ?';
    $tipos      .= 'i';
    $valores[]   = $categoriaId;
}

// implode une NUESTRAS piezas fijas; los datos del usuario solo viajan por los ?
$sql = 'SELECT e.id, e.titulo, e.fecha, e.hora, e.prioridad, e.descripcion,
               c.nombre AS categoria
          FROM eventos e
          JOIN categorias c ON c.id = e.categoria_id
         WHERE ' . implode(' AND ', $condiciones) . '
         ORDER BY e.fecha, e.hora';
$stmt = $mysqli->prepare($sql);
$stmt->bind_param($tipos, ...$valores);                 // ... reparte el arreglo en argumentos
$stmt->execute();
$eventos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Resumen por categoría: LEFT JOIN trae también las que no tienen
// eventos, y en ese caso COUNT(e.id) sale con 0.
// Ojo: el filtro del usuario va en el ON, no en un WHERE; si fuera
// WHERE, las categorías sin eventos tuyos desaparecerían del resumen.
$stmt = $mysqli->prepare(
    'SELECT c.nombre, COUNT(e.id) AS total
       FROM categorias c
       LEFT JOIN eventos e ON e.categoria_id = c.id AND e.usuario_id = ?
      GROUP BY c.id, c.nombre
      ORDER BY c.nombre'
);

$stmt->bind_param('i', $usuarioId);
$stmt->execute();
$resumen = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/estilos.css">
    <title>AgendaWeb - Mis eventos</title>
</head>
<body class="layout">

    <header class="site-header">
        <div class="contenedor site-header__inner">
            <a href="index.php" class="logo">
                Agenda<span>Web</span>
            </a>

            <nav class="nav">
                <a href="index.php" class="nav__link is-active">
                    Mis eventos
                </a>
                <a href="explorar.php" class="nav__link">
                    Explorar
                </a>
                <a href="registrar.php" class="nav__link">
                    Nuevo evento
                </a>
                <span class="nav__link">
                    Hola, <?= e($usuarioNombre) ?>
                </span>
                <a href="logout.php" class="nav__link">
                    Salir
                </a>
            </nav>
        </div>
    </header>

    <main class="contenedor">

        <?php if (($_GET['ok'] ?? '') === '1'): ?>
            <div class="alert alert--ok" role="status">
                Evento guardado correctamente.
            </div>
        <?php endif; ?>

        <?php if (($_GET['editado'] ?? '') === '1'): ?>
            <div class="alert alert--ok" role="status">
                Evento actualizado correctamente.
            </div>
        <?php endif; ?>

        <?php if (($_GET['borrado'] ?? '') === '1'): ?>
            <div class="alert alert--ok" role="status">
                Evento borrado correctamente.
            </div>
        <?php endif; ?>

        <?php if (($_GET['error'] ?? '') === '1'): ?>
            <div class="alert alert--error" role="alert">
                Ese evento no existe (quizá ya fue borrado).
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['importado'])): ?>
            <div class="alert alert--ok" role="status">
                Respaldo JSON importado: <?= (int) $_GET['importado'] ?> evento<?= (int) $_GET['importado'] === 1 ? '' : 's' ?> cargado<?= (int) $_GET['importado'] === 1 ? '' : 's' ?>.
                <?php if (isset($_GET['import_omitidos'])): ?>
                    (<?= (int) $_GET['import_omitidos'] ?> omitido<?= (int) $_GET['import_omitidos'] === 1 ? '' : 's' ?> por formato/categoría.)
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['import_error'])): ?>
            <div class="alert alert--error" role="alert">
                <?php
                $errImport = (string) $_GET['import_error'];
                $msgsImport = [
                    'archivo' => 'Selecciona un archivo JSON válido para importar.',
                    'vacio'   => 'El archivo está vacío. Tus eventos no cambiaron.',
                    'json'    => 'El archivo no contiene JSON válido. Tus eventos no cambiaron.',
                    'formato' => 'El JSON no tiene el formato esperado de eventos. Tus eventos no cambiaron.',
                    'db'      => 'No se pudo importar el respaldo por un error del servidor. Intenta de nuevo.',
                ];
                echo e($msgsImport[$errImport] ?? 'No se pudo importar el archivo. Tus eventos no cambiaron.');
                ?>
            </div>
        <?php endif; ?>

        <div class="page__header">
            <div>
                <h1 class="page__title">Mis eventos</h1>
                <p class="page__subtitle">
                    <?php if ($buscando): ?>
                        <?= count($eventos) ?> resultado<?= count($eventos) === 1 ? '' : 's' ?><?= $q !== '' ? ' para «' . e($q) . '»' : '' ?>
                    <?php else: ?>
                        <?= count($eventos) ?> eventos registrados
                    <?php endif; ?>
                </p>
            </div>

            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <a href="exportar_json.php" class="btn-secondary">Exportar JSON</a>

                <form action="importar_json.php" method="post" enctype="multipart/form-data" style="margin:0;">
                    <label class="btn-secondary" style="cursor:pointer;margin:0;">
                        Importar JSON
                        <input type="file" name="archivo" accept=".json,application/json" hidden
                               onchange="if(this.value){if(confirm('Esto reemplazará todos tus eventos actuales por los del archivo JSON. ¿Deseas continuar?')){this.form.submit();} this.value='';}">
                    </label>
                </form>

                <a href="registrar.php" class="btn-primary">+ Nuevo evento</a>
            </div>
        </div>

        <p class="resumen">
            <?php foreach ($resumen as $r): ?>
                <span class="card__badge">
                    <?= e($r['nombre']) ?> · <?= (int) $r['total'] ?>
                </span>
            <?php endforeach; ?>
        </p>

        <form class="buscador" method="get" action="index.php" role="search">
            <input class="form-input" type="search" name="q" value="<?= e($q) ?>" maxlength="60"
                   placeholder="Buscar en título o descripción…" aria-label="Buscar eventos">
            <select class="form-select" name="categoria" aria-label="Filtrar por categoría">
                <option value="0">Todas las categorías</option>
                <?php foreach ($categorias as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $categoriaId === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-primary">Buscar</button>
            <?php if ($buscando): ?>
                <a href="index.php" class="btn-secondary">Limpiar</a>
            <?php endif; ?>
        </form>

        <?php if (empty($eventos) && $buscando): ?>

            <div class="empty-state">
                <p>Sin resultados para tu búsqueda.</p>
                <a href="index.php" class="btn-secondary">Ver todos mis eventos</a>
            </div>

        <?php elseif (empty($eventos)): ?>

            <div class="empty-state">
                <p>Aún no tienes eventos registrados.</p>
                <a href="registrar.php" class="btn-primary">
                    Registrar el primero
                </a>
            </div>

        <?php else: ?>

            <section class="card-list" aria-label="Lista de eventos">
                <?php foreach ($eventos as $ev): ?>
                    <?= mostrarEvento($ev) ?>
                <?php endforeach; ?>
            </section>

        <?php endif; ?>

    </main>

    <footer class="site-footer">
        <div class="contenedor">
            AgendaWeb · Oscar Álvarez · 2026
        </div>
    </footer>

</body>
</html>