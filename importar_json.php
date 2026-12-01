<?php

require __DIR__ . '/partes/sesion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

require __DIR__ . '/partes/base_datos.php';

function redir_import(string $params): void {
    header('Location: index.php?' . $params);
    exit;
}

if (!isset($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
    $mysqli->close();
    redir_import('import_error=archivo');
}

$archivo = $_FILES['archivo'];
if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $mysqli->close();
    redir_import('import_error=archivo');
}

$contenido = file_get_contents($archivo['tmp_name']);
if ($contenido === false || trim($contenido) === '') {
    $mysqli->close();
    redir_import('import_error=vacio');
}

$datos = json_decode($contenido, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($datos)) {
    $mysqli->close();
    redir_import('import_error=json');
}

// Debe ser un arreglo de objetos (lista de eventos)
if (array_keys($datos) !== range(0, count($datos) - 1)) {
    // permitir arreglo asociativo único? no; exigir lista
    // pero si es lista vacía, es válido
    if (!empty($datos)) {
        $mysqli->close();
        redir_import('import_error=formato');
    }
}

$catsRes = $mysqli->query('SELECT id, nombre FROM categorias ORDER BY nombre');
$categorias = $catsRes->fetch_all(MYSQLI_ASSOC);
$catsRes->free();
$catMap = [];
foreach ($categorias as $c) {
    $catMap[mb_strtolower(trim($c['nombre']))] = (int) $c['id'];
}

$prioridades = ['baja', 'media', 'alta'];
$eventos = [];
$erroresFormato = 0;

foreach ($datos as $item) {
    if (!is_array($item)) {
        $erroresFormato++;
        continue;
    }

    $titulo = trim((string) ($item['titulo'] ?? ''));
    $fechaRaw = trim((string) ($item['fecha'] ?? ''));
    $horaRaw = $item['hora'] ?? null;
    $categoriaRaw = trim((string) ($item['categoria'] ?? ''));
    $prioridadRaw = mb_strtolower(trim((string) ($item['prioridad'] ?? 'media')));
    $descripcion = trim((string) ($item['descripcion'] ?? ''));

    if ($titulo === '' || mb_strlen($titulo) > 120) {
        $erroresFormato++;
        continue;
    }

    $fechaObj = DateTime::createFromFormat('Y-m-d', $fechaRaw);
    $avisosFecha = DateTime::getLastErrors();
    if (
        $fechaObj === false
        || (is_array($avisosFecha) && $avisosFecha['warning_count'] > 0)
        || $fechaObj->format('Y-m-d') !== $fechaRaw
    ) {
        $erroresFormato++;
        continue;
    }

    $hora = '';
    if ($horaRaw !== null && $horaRaw !== '') {
        $horaRaw = trim((string) $horaRaw);
        if (preg_match('/^(\d{2}):(\d{2})$/', $horaRaw, $m)) {
            $hh = (int) $m[1];
            $mm = (int) $m[2];
            if ($hh < 0 || $hh > 23 || $mm < 0 || $mm > 59) {
                $erroresFormato++;
                continue;
            }
            $hora = sprintf('%02d:%02d', $hh, $mm);
        } else {
            $erroresFormato++;
            continue;
        }
    }

    $catId = $catMap[mb_strtolower($categoriaRaw)] ?? 0;
    if ($catId <= 0) {
        $erroresFormato++;
        continue;
    }

    if (!in_array($prioridadRaw, $prioridades, true)) {
        $prioridadRaw = 'media';
    }

    if (mb_strlen($descripcion) > 500) {
        $descripcion = mb_substr($descripcion, 0, 500);
    }

    $eventos[] = [
        'titulo' => $titulo,
        'fecha' => $fechaRaw,
        'hora' => $hora,
        'categoria_id' => $catId,
        'prioridad' => $prioridadRaw,
        'descripcion' => $descripcion,
    ];
}

if (!empty($datos) && empty($eventos)) {
    $mysqli->close();
    redir_import('import_error=formato');
}

try {
    $mysqli->begin_transaction();

    $del = $mysqli->prepare('DELETE FROM eventos WHERE usuario_id = ?');
    $del->bind_param('i', $usuarioId);
    $del->execute();
    $del->close();

    if (!empty($eventos)) {
        $ins = $mysqli->prepare(
            'INSERT INTO eventos (usuario_id, titulo, fecha, hora, categoria_id, prioridad, descripcion)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($eventos as $ev) {
            $uid = $usuarioId;
            $titulo = $ev['titulo'];
            $fecha = $ev['fecha'];
            $hora = $ev['hora'];
            $catId = $ev['categoria_id'];
            $prioridad = $ev['prioridad'];
            $descripcion = $ev['descripcion'];
            $ins->bind_param('isssiss', $uid, $titulo, $fecha, $hora, $catId, $prioridad, $descripcion);
            $ins->execute();
        }
        $ins->close();
    }

    $mysqli->commit();
} catch (mysqli_sql_exception $e) {
    $mysqli->rollback();
    error_log('AgendaWeb importar JSON: ' . $e->getMessage());
    $mysqli->close();
    redir_import('import_error=db');
}

$mysqli->close();
$total = count($eventos);
redir_import('importado=' . $total . ($erroresFormato > 0 ? '&import_omitidos=' . $erroresFormato : ''));
