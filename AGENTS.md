
# AGENTS.md

## Project
Gym management system - Multi-branch web application.

## Backend
- Laravel 12
- PHP 8.2+
- MariaDB
- REST API
- Laravel Sanctum

## Architecture
- Modular monolith.
- Domain-oriented organization under app/Domains.
- Controllers must remain thin.
- Business logic belongs in Services.
- Form Requests handle input validation.
- API Resources standardize JSON responses.
- Policies handle authorization.

## Database
- Use Laravel migrations.
- Use foreign keys and indexes.
- Use transactions for critical business operations.
- Use decimal columns for monetary values.
- Store customer photos as file paths.
- Use timestamps consistently.

## Multi-branch
- Branch access must be authorized.
- Every branch-specific operation must validate branch permissions.
- Attendance must record the branch where it occurred.
- Never trust branch_id received from the frontend without authorization.

## Attendance
- Validate customer membership status.
- Validate membership expiration.
- Validate available sessions when applicable.
- Prevent duplicate attendance operations.
- Record attendance and session consumption atomically.

## Development Rules
- Implement one module at a time.
- Do not create unnecessary dependencies.
- Do not modify unrelated files.
- Write tests for business rules.
- Run tests before declaring a task complete.
- Explain modified files and implementation decisions.
- Do not invent requirements.
- Ask for clarification when a business rule is ambiguous.


## Capas del Sistema

### 1. Controllers
- **Inyección de Dependencias**: Inyectar los Services directamente en los métodos del controlador, **NO** utilizar el método `__construct`.
- **Validación**: Utilizar `FormRequest` personalizados (`app/Http/Requests`) para validar las peticiones.
- **Logging**: Registrar el inicio de cada petición con `Log::info("API: [Acción]", [...])` incluyendo el usuario y parámetros relevantes.
- **Manejo de Errores**: Usar bloques `try-catch`. En el `catch`, registrar el error con `Log::error` y retornar una respuesta de error estandarizada.
- **Respuestas (API Resources)**: Utilizar `Resources` o `ResourceCollections` para transformar los modelos en respuestas JSON.


### 2. Services
- **Responsabilidad Única**: Cada Service debe manejar un dominio específico de la lógica de negocio.
- **Inyección de Dependencias**: Al igual que en controllers, inyectar otros Services necesarios en los métodos específicos. No usar `__construct`.
- **Logging**: Registrar hitos importantes en la ejecución de la lógica con `Log::info`.
- **Excepciones**: Lanzar excepciones (`throw new \Exception(...)`) con mensajes claros que el Controller pueda capturar y mostrar.

---

## Formatos Estándar

### Respuestas JSON
Todas las respuestas de la API deben seguir este formato básico:

**Éxito:**
```json
{
    "res": true,
    "message": "Mensaje opcional",
    "data": { ... }
}
```

**Error:**
```json
{
    "res": false,
    "message": "Descripción detallada del error"
}
```

### Logging
- **Inicio de proceso**: `Log::info("API: [Nombre de la Acción]", ['usuario' => Auth::user()?->email, 'params' => $request->all()]);`
- **Error**: `Log::error("API: Error en [Nombre]", ['mensaje' => $e->getMessage(), 'usuario' => Auth::user()?->email]);`

---

## Convenciones de Código

- **Eager Loading**: En los Services, usar `with()` para evitar el problema de N+1, seleccionando solo las columnas necesarias para optimizar el rendimiento.
- **Validaciones**: Siempre usar `$request->validated()` para obtener los datos validados en los Controllers.
- **Constructores**: Evitar el uso de `__construct` en Controllers y Services para facilitar la inyección dinámica de Laravel en los métodos.
- **Resources**: Siempre retornar datos a través de `App\Http\Resources`.
- **Carbon**: Usar `Carbon\Carbon` para todo manejo de fechas, evitar `date()`/`strtotime()`.
- **`fresh()` post-transacción**: Retornar `$model->fresh()` después de `DB::transaction` para asegurar datos actualizados.
- **`app()` en Services**: Para llamadas cross-service dentro de transacciones, usar `app(Service::class)->method()`. En Controllers siempre usar inyección por método.