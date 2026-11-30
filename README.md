# AgendaWeb

AgendaWeb es una agenda personal web para registrar, consultar, editar y eliminar eventos propios. Está pensada para estudiantes o usuarios que necesitan organizar actividades por fecha, categoría y prioridad, con acceso privado mediante cuenta.

## Tecnologías

- PHP 7.4+ (mysqli, sesiones, prepared statements)
- MySQL / MariaDB
- HTML, CSS y JavaScript (fetch/AJAX en `explorar.php`)
- Desplegada en DomCloud

## Funcionalidades

- Registro, inicio y cierre de sesión.
- CRUD de eventos por usuario (cada cuenta solo ve y modifica sus propios eventos).
- Búsqueda por texto y categoría en `index.php`.
- API JSON en `api.php` para consultar eventos de la sesión actual.
- Vista `explorar.php` que consume `api.php` con `fetch`, filtra en vivo y maneja errores.
- Versión estática generada con AI Studio en `agenda-ia/` (localStorage).

## Cómo correrla

1. **Crear la base de datos** con el script SQL:
   ```sql
   CREATE DATABASE agenda CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   Luego importa `db.sql` en esa base (phpMyAdmin, Workbench o CLI).

2. **Configurar `conexion.php`** (no se versiona). Copia `conexion.ejemplo.php` como `conexion.php` y ajusta las credenciales locales, o usa las variables de entorno `MARIADB_HOST`, `MARIADB_USER`, `MARIADB_PASS`, `MARIADB_NAME` en el servidor.

3. **Abrir la URL pública** o levantar un servidor local:
   ```bash
   php -S localhost:8000
   ```
   Después entra a `http://localhost:8000/registro.php` para crear la primera cuenta.

## URL en vivo

- App: https://oscar-alvarez-agendaweb.domcloud.dev/
- API: https://oscar-alvarez-agendaweb.domcloud.dev/api.php
- Explorar (AJAX): https://oscar-alvarez-agendaweb.domcloud.dev/explorar.php
- Agenda IA (P12): https://oscar-alvarez-agendaweb.domcloud.dev/agenda-ia/
