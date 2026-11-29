# Alcancía Guayaca: reglas de trabajo

## Proyecto
App personal de control de finanzas, de un solo usuario y uso interno. Stack: Laravel 13, Inertia, React, TypeScript, PostgreSQL, nginx y PHP-FPM en contenedores. Desarrollo en un PC con Podman rootless; producción en un servidor Ubuntu con Docker. Repositorio remoto: `origin` en GitHub (privado). Los push los hace el usuario.

## Decisiones acordadas (restricciones del proyecto)
- El dinero se guarda como entero en centavos (bigint). Nunca float.
- El periodo financiero es el mes calendario.
- Los ingresos tienen una ventana esperada y una fecha y monto reales confirmados por el usuario.
- Las reglas personales (días de corte, topes, orden de pago) son datos editables, no constantes en el código.
- Cada cambio de fecha de corte guarda desde cuándo rige: desde el mes siguiente.
- El repositorio es privado y no contiene datos reales (montos, bancos, cuentas) ni en seeders ni en git.
- Los archivos .env nunca se versionan.
- TypeScript sin endurecer la configuración por defecto al inicio.

## Reglas de metodología
1. Git: PROHIBIDO `git stash`, `git rebase` y `git push`. Solo se permite `git commit`, con commits separados por tema y staging selectivo (solo los archivos del tema). Tampoco se usan comandos destructivos: `reset --hard`, `clean -f`, `checkout --`, `restore` para descartar cambios, `commit --amend`, `branch -D` ni opciones de fuerza. No se modifican remotos ni ramas.
2. Bugs: PROHIBIDO corregir por cuenta propia bugs o errores ajenos al alcance del prompt en curso (incluye trabajo entregado en prompts anteriores). Primero se reportan y se espera decisión. Los fallos del código que se construye en el prompt actual sí se corrigen, para cumplir sus criterios, y se reportan en el resumen final.
3. Alcance: apegarse siempre al prompt enviado. No añadir funcionalidades, dependencias ni cambios no pedidos. Si algo es ambiguo o falta información, detenerse y preguntar.
4. Pruebas: evitar pruebas innecesarias o no solicitadas. Ejecutar solo las verificaciones que el prompt lista.
5. Reporte final obligatorio, con tres listas: lo que se cumplió, lo que no se cumplió y las verificaciones que no se pudieron hacer (con el motivo).
6. Entorno: no instalar nada en el host sin pedirlo. PHP, Composer y Node se ejecutan solo dentro de contenedores.
7. CHANGELOG: al final de cada prompt se actualiza `CHANGELOG.md` en un commit propio.

## Idioma
Código, comentarios y mensajes de commit en inglés. Interfaz de usuario, `CLAUDE.md` y `CHANGELOG.md` en español.

## Entorno
Todo se opera con el script `./dev`. SELinux está en Enforcing: el código se monta con `:Z` solo en la carpeta del proyecto. Los contenedores de PHP y Node corren con el UID/GID del usuario (keep-id). PostgreSQL nunca publica puertos al host.

- `./dev` exporta OOM_SCORE_ADJ para que `podman exec` funcione: el contenedor debe tener un oom_score_adj >= al de la sesión. No reintroducir `run --rm` para shell, artisan ni psql sin consultarlo.
