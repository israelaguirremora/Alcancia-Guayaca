# Changelog

Bitácora de cambios y funcionalidades de Alcancía Guayaca. Formato basado en Keep a Changelog. Cada entrada lleva la fecha del sistema (YYYY-MM-DD).

## Sin publicar

### Añadido
- 2026-11-28: Archivos de metodología del repositorio: `.gitignore`, `CLAUDE.md` y este `CHANGELOG.md`.
- 2026-11-28: Entorno de desarrollo con Podman rootless (`compose.dev.yaml`, `docker/` y script `./dev`): nginx (1.30), PHP 8.4 FPM con Composer, PostgreSQL 18 con volumen con nombre y sin puertos publicados, y Node 26 (LTS activa) para Vite. Los contenedores de PHP y Node corren con el UID/GID del usuario (keep-id). Puertos solo en 127.0.0.1: 8080 (nginx) y 5173 (Vite).
- 2026-11-28: Credenciales de base de datos en un único `.env` en la raíz (no versionado), con plantilla `.env.example`. Compose las inyecta en Laravel.
- 2026-11-28: Proyecto Laravel 13 en `src/` con el starter kit oficial de React (Inertia, TypeScript), autenticación integrada de Laravel (Fortify), Pest y npm. Nombre de la app: "Alcancía Guayaca".

### Cambiado
- 2026-11-28: El contenedor de Vite incluye PHP (se construye sobre la imagen `app`), porque el plugin Wayfinder del starter kit ejecuta `php artisan wayfinder:generate`.
- 2026-11-28: Registro de usuarios desactivado: se quitó la característica de registro de Fortify, la página de registro y sus enlaces en las pantallas de bienvenida e inicio de sesión.
- 2026-11-28: Los cuatro servicios de compose tienen `oom_score_adj` (por defecto 200; `./dev` exporta `OOM_SCORE_ADJ` como el mayor entre el valor de la sesión y 200), lo que permite `podman exec`. `./dev shell`, `./dev artisan` y `./dev psql` vuelven a usar `podman exec` sobre el contenedor en ejecución, en lugar de contenedores efímeros (`run --rm`). Si el servicio no está levantado, indican ejecutar `./dev up`.

### Corregido
### Problemas conocidos
- 2026-11-28: En este equipo, `podman exec` falla en los contenedores creados por `podman compose` (`crun: write to /proc/self/oom_score_adj: Permission denied`). Por eso `./dev shell`, `./dev artisan` y `./dev psql` usan contenedores efímeros (`run --rm`) en lugar de `exec`.
