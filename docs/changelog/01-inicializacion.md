# Changelog

## 01 — Inicialización del backend (2026-10-31)

### Realizado

- Verificado: Laravel 12.70.2, PHP 8.3.32, Composer 2.4.1.
- Sanctum ^4.0 y Spatie Permission ^6.x instalados con configs y migraciones publicadas.
- `User` cableado con `HasApiTokens` y `HasRoles`.
- Estructura de dominios creada: `app/Domains/{AccessControl,Branches,Customers,Memberships,Attendance,Promotions,Reports}` con capas Controllers/Services/Models/Requests/Resources/Policies.
- Namespace `App\Domains\` registrado en `composer.json`.
- Convención de rutas versionadas: `routes/api.php` monta `routes/v1.php` bajo `/api/v1`.
- Documentación inicial en `docs/`.
- `AGENTS.md` actualizado a Laravel 12 / PHP 8.2+.

### Pendiente (manejado por el usuario)

- Conexión MariaDB en `.env` y base de datos `gym_system`.
- Habilitar extensión `pdo_mysql` en `php.ini`.
- Ejecutar `php artisan migrate` sobre la BD local.

### No realizado (reglas de la tarea)

- Sin módulos funcionales, migraciones de negocio ni lógica de negocio.
