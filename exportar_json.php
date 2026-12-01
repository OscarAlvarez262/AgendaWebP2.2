<?php

require __DIR__ . '/partes/sesion.php';
require __DIR__ . '/partes/base_datos.php';

try {
    $stmt = $mysqli->prepare(
        'SELECT e.titulo, e.fecha, e.hora, c.nombre AS categoria, e.prioridad, e.descripcion, e.creado_en
           FROM eventos e
           JOIN categorias c ON c.id = e.categoria_id
          WHERE e.usuario_id = ?
          ORDER BY e.fecha DESC, e.hora IS NULL, e.hora, e.titulo'
    );
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $res = $stmt->get_result();
    $eventos = $res->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log('AgendaWeb exportar JSON: ' . $e->getMessage());
    $mysqli->close();
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudieron exportar los eventos.';
    exit;
}

$mysqli->close();

$exportar = [];
foreach ($eventos as $ev) {
    $exportar[] = [
        'titulo'      => $ev['titulo'],
        'fecha'       => $ev['fecha'],
        'hora'        => $ev['hora'] !== null && $ev['hora'] !== '' ? substr((string) $ev['hora'], 0, 5) : null,
        'categoria'   => $ev['categoria'],
        'prioridad'   => $ev['prioridad'],
        'descripcion' => $ev['descripcion'] !== '' ? $ev['descripcion'] : null,
        'creado_en'   => $ev['creado_en'],
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="agendaweb-eventos.json"');
echo json_encode($exportar, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
exit;
