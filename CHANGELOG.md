# Changelog

Bitácora de cambios y funcionalidades de Alcancía Guayaca. Formato basado en Keep a Changelog. Cada entrada lleva la fecha del sistema (YYYY-MM-DD).

## Sin publicar

### Añadido
- 2026-11-28: Archivos de metodología del repositorio: `.gitignore`, `CLAUDE.md` y este `CHANGELOG.md`.
- 2026-11-28: Entorno de desarrollo con Podman rootless (`compose.dev.yaml`, `docker/` y script `./dev`): nginx (1.30), PHP 8.4 FPM con Composer, PostgreSQL 18 con volumen con nombre y sin puertos publicados, y Node 26 (LTS activa) para Vite. Los contenedores de PHP y Node corren con el UID/GID del usuario (keep-id). Puertos solo en 127.0.0.1: 8080 (nginx) y 5173 (Vite).
- 2026-11-28: Credenciales de base de datos en un único `.env` en la raíz (no versionado), con plantilla `.env.example`. Compose las inyecta en Laravel.
- 2026-11-28: Proyecto Laravel 13 en `src/` con el starter kit oficial de React (Inertia, TypeScript), autenticación integrada de Laravel (Fortify), Pest y npm. Nombre de la app: "Alcancía Guayaca".
- 2026-11-28: Base de datos de pruebas separada (`alcancia_guayaca_test`) y guarda de seguridad que aborta las pruebas, antes de migrar, si la base conectada no termina en `_test`.
- 2026-11-28: Dominio de finanzas sin interfaz (`App\Finance`): clase `Money` sobre centavos enteros (lectura estricta con punto o coma decimal y formato único 1,234.56), tipos de cuenta, tipos de categoría, tipos de movimiento y naturaleza del gasto con etiquetas en español, y una excepción de dominio con mensajes en español.
- 2026-11-28: Tablas `accounts`, `categories`, `transactions` (con borrado lógico) y `card_billing_rules`, con montos en centavos, fechas sin hora, claves foráneas restrictivas y restricciones CHECK; y sus modelos.
- 2026-11-28: Servicios de dominio: cuentas (las tarjetas guardan la deuda inicial en negativo y nunca cuentan como dinero disponible), categorías (máximo dos niveles), movimientos (ingresos, gastos y transferencias de dos filas; sin fechas futuras; sin transferencias desde tarjetas), saldos calculados y calendario de corte y pago de tarjetas con vigencia desde el mes siguiente.
- 2026-11-28: Catálogo precargado e idempotente de 13 categorías de gasto y 7 de ingreso (`DefaultCatalogSeeder`).
- 2026-11-28: Pruebas unitarias de `Money` y de la guarda, y pruebas de dominio de saldos, tarjetas, reglas de movimientos, calendario de tarjeta, zona horaria, seeder y restricciones de la base.
- 2026-11-29: Tema pastel claro y oscuro (lavanda, menta, rosa, celeste y durazno) definido con variables CSS en un solo lugar, con contraste AA en ambos modos.
- 2026-11-29: Menú flotante de cristal que se abre con el botón "Menú" (General, Cuentas y tarjetas, Categorías, Ajustes y Cerrar sesión), accesible con teclado y lector de pantalla, con fondo sólido si se reduce la transparencia o no hay desenfoque, y sin animaciones si se reduce el movimiento.
- 2026-11-29: Página General (provisional) y página "Cuentas y tarjetas" (`/cuentas`): resumen de dinero disponible y deuda de tarjetas, listado de cuentas, tarjetas y archivadas, y modales para crear, editar y archivar (con confirmación). Los cambios de corte y pago de una tarjeta se programan para el mes siguiente.
- 2026-11-29: Página "Categorías" (`/categorias`) con pestañas Gastos e Ingresos, subcategorías de un nivel, archivadas, y modales para crear, renombrar y archivar (con aviso de subcategorías).
- 2026-11-29: Validación en el servidor con mensajes en español: montos como texto validados con Money y errores de dominio mostrados como error general del formulario.
- 2026-11-29: Pruebas de controladores (acceso de invitados, cuentas, tarjetas y categorías), del formato de montos en pantalla y de la zona horaria configurada.
- 2026-11-29: Página "Movimientos" (`/movimientos`): navegación por mes (sin meses futuros), filtro por cuenta (incluye cuentas archivadas con movimientos, rotuladas "(archivada)"), tabla en escritorio y filas apiladas en móvil, montos con signo y color, edición y baja con confirmación (una transferencia se elimina completa). Una transferencia se muestra como una sola fila "Origen → Destino".
- 2026-11-29: Modal global "Nuevo movimiento" (botón en la cabecera de todas las páginas): pestañas Gasto / Ingreso / Transferencia, foco inicial en el monto, selector de cuentas propio con buscador (patrón combobox) que muestra tipo y saldo, categoría, naturaleza obligatoria en gastos, fecha de hoy entregada por el servidor y nota. Hoja inferior en móvil. El mismo modal sirve para editar (el tipo no se cambia).
- 2026-11-29: Endpoints de movimientos (`movements.index`, `movements.store`, `movements.update`, `movements.destroy`) sobre `TransactionService`, con validación en español; un ingreso no puede ir a una tarjeta (validado en el formulario).
- 2026-11-29: Panel General con datos reales: gastos de los últimos tres meses apilados por naturaleza (con serie "Sin clasificar" solo si hay datos) e ingresos por mes, con patrones de relleno, leyenda, tooltips y tabla de datos equivalente; pagos próximos de tarjetas con su deuda actual; alertas (pago dentro de los días de aviso y saldo negativo en cuentas disponibles); bloque Ahorro / inversiones.
- 2026-11-29: Tokens de color para series de gráficos (`--role-chart-*`) tomados de la paleta de visualización de datos de Primer (`@primer/primitives` 11.10.0), en claro y oscuro, sin rojo ni verde.
- 2026-11-29: Dependencia `recharts` 3.11.3 (solo para gráficos).
- 2026-11-29: Entrada "Movimientos" en la barra lateral (tras General).
- 2026-11-29: Pruebas de movimientos (listado, filtros, alta de cada tipo, rechazos, edición, baja) y del panel General (agregación, naturalezas, exclusiones, pagos próximos, alertas, ahorro).
- 2026-11-29: Regla de saldo suficiente: Efectivo, Ahorros, Inversión y Otro no pueden quedar en negativo por un gasto, una transferencia, una edición o una baja (se compara con el saldo de hoy). Corriente admite sobregiro; las tarjetas no tienen límite. Una operación que no empeora una cuenta ya negativa se permite.
- 2026-11-29: Nombre de cuenta único: el par (nombre, tipo) no se repite entre cuentas activas, sin distinguir mayúsculas ni espacios de los extremos (al crear, renombrar y desarchivar).
- 2026-11-29: Borrado de categorías (`DELETE /categorias/{id}` y resumen de solo lectura en `/categorias/{id}/borrado`): un padre se borra con sus subcategorías. Con movimientos activos hay tres salidas: archivar, reasignar a otra categoría del mismo tipo o dejar los movimientos sin categoría. Botón "Borrar" y diálogo en la página de Categorías.
- 2026-11-29: Leyenda única para todo campo de dinero: «1234,56 y 1234.56 equivalen a 1234 dólares con 56 centavos. Sin separador de miles.».
- 2026-11-29: `DemoDataSeeder` (solo entorno `local`, aditivo e idempotente, nombres «Demo …»): cinco cuentas (ahorros, corriente, efectivo, inversión y una tarjeta con corte 4, límite 19 y aviso 5), ocho categorías y tres meses de movimientos. Se ejecuta con `./dev artisan db:seed --class=DemoDataSeeder`. Para volver a una base vacía, el usuario puede borrar a mano los datos «Demo …» desde la interfaz o recrear la base: `./dev down -v` seguido de `./dev up`, `./dev artisan migrate` y `./dev artisan db:seed`. **Atención: `./dev down -v` borra TODA la base de desarrollo**, incluidos los datos creados a mano, no solo los de demostración. También borra la base de pruebas, que después se recrea con `./dev psql -d postgres -c "CREATE DATABASE alcancia_guayaca_test;"`.
- 2026-11-29: Pruebas de la regla de saldos, del nombre único de cuentas, del borrado de categorías, de pagos sin deuda y del seeder de demostración.

### Eliminado
- 2026-11-29: Componentes antiguos de navegación del kit sin uso: `app-shell`, `app-content`, `app-sidebar`, `app-sidebar-header`, `app-header`, `nav-main`, `nav-footer`, `nav-user`, `user-menu-content`, `user-info`, `breadcrumbs` y `app-logo`.
- 2026-11-29: Layouts del kit sin uso: `app-header-layout`, `app-sidebar-layout`, `auth-card-layout` y `auth-split-layout`. Se conserva `auth-simple-layout`, que usan el inicio de sesión y las demás pantallas de autenticación.

### Cambiado
- 2026-11-28: El contenedor de Vite incluye PHP (se construye sobre la imagen `app`), porque el plugin Wayfinder del starter kit ejecuta `php artisan wayfinder:generate`.
- 2026-11-28: Registro de usuarios desactivado: se quitó la característica de registro de Fortify, la página de registro y sus enlaces en las pantallas de bienvenida e inicio de sesión.
- 2026-11-28: Los cuatro servicios de compose tienen `oom_score_adj` (por defecto 200; `./dev` exporta `OOM_SCORE_ADJ` como el mayor entre el valor de la sesión y 200), lo que permite `podman exec`. `./dev shell`, `./dev artisan` y `./dev psql` vuelven a usar `podman exec` sobre el contenedor en ejecución, en lugar de contenedores efímeros (`run --rm`). Si el servicio no está levantado, indican ejecutar `./dev up`.
- 2026-11-28: Zona horaria de la aplicación: America/Guayaquil (`APP_TIMEZONE`). Las fechas guardadas antes en UTC no se modificaron.
- 2026-11-28: `DatabaseSeeder` ya no crea el usuario de prueba del kit; solo carga el catálogo de categorías.
- 2026-11-29: La barra lateral del kit se reemplazó por una cabecera mínima con el botón "Menú" y el título de la página; los Ajustes del kit funcionan dentro del nuevo diseño.
- 2026-11-29: `/` redirige al panel General si hay sesión y al inicio de sesión si no la hay; la página de bienvenida de Laravel ya no se muestra.
- 2026-11-29: Navegación con una barra lateral fija a la izquierda (la del kit), contraíble a iconos y con el estado conservado entre recargas (cookie `sidebar_state` y prop compartida `sidebarOpen`), con el icono de alcancía y el nombre "Alcancía Guayaca" arriba, y el control "Contraer menú" / "Expandir menú". En pantallas estrechas pasa a un cajón que se abre con el botón "Menú".
- 2026-11-29: El contenido usa todo el ancho disponible (tope configurable en una sola variable CSS, sin tope por defecto); cuentas, tarjetas y categorías se muestran como tarjetas en una cuadrícula responsiva.
- 2026-11-29: Nueva paleta basada en GitHub Primer (`@primer/primitives` 11.10.0, licencia MIT verificada), con tokens semánticos en claro y oscuro: acento azul para botones primarios, dinero disponible e información; verde para ingresos y lo positivo; rojo para gastos, deuda y acciones destructivas; amarillo para avisos. Se retiró la paleta pastel.
- 2026-11-29: Se retiró el menú flotante de cristal y sus estilos.
- 2026-11-29: `/dashboard` lo atiende `DashboardController` (antes era una página estática).
- 2026-11-29: El botón de contraer o expandir el menú ya no lleva `aria-expanded` (la etiqueta cambia entre "Contraer menú" y "Expandir menú"); conserva `aria-controls` porque el `Sidebar` del kit reenvía el `id`.
- 2026-11-29: Formato aplicado (sin cambios de lógica) a `finance/account-dialogs.tsx`, `finance/category-dialogs.tsx`, `finance/form-fields.tsx`, `pages/accounts/index.tsx` y `pages/categories/index.tsx`.
- 2026-11-29: Decisión revertida: los saldos negativos ya no se permiten salvo en cuentas Corriente (antes cualquier cuenta podía quedar en negativo). Pruebas del 2C ajustadas para abrir con saldo suficiente las cuentas desde las que se gasta: en `MovementsTest` (listado del mes, filtro por cuenta, transferencia como una fila, baja de transferencia) y en `DashboardDataTest` («Sin clasificar» y la cuenta «Apartada», que pasó a Corriente).
- 2026-11-29: Decisión revertida: las categorías ya se pueden borrar de verdad (antes solo se archivaban). Si se vuelve a ejecutar `DefaultCatalogSeeder`, recrea las categorías precargadas que se hayan borrado.
- 2026-11-29: Los colores de las series de gastos son planos (sin patrones de relleno) en barras y leyenda; "Imprevisto" pasó de auburn a café (`data-brown`) para evitar un tono rojizo.
- 2026-11-29: Pagos próximos: una tarjeta con deuda cero o negativa muestra «Sin pago pendiente» (y el saldo a favor, si existe) y se lista después de las que tienen deuda.
- 2026-11-29: El botón "Nuevo movimiento" solo aparece en General, Movimientos y Cuentas y tarjetas (no en Categorías ni en Ajustes).
- 2026-11-29: El control para contraer o expandir el menú pasó del pie a la cabecera de la barra lateral: con la barra expandida, botón de solo icono a la derecha de "Alcancía Guayaca"; con la barra contraída, siempre visible justo debajo del icono de la alcancía. Tiene nombre accesible ("Contraer menú" / "Expandir menú") y un tooltip con el atajo (`Ctrl+B` / `⌘B`). En el cajón móvil no aparece.

### Corregido
- 2026-11-28: `podman exec` fallaba en los contenedores creados por `podman compose` (`crun: write to /proc/self/oom_score_adj: Permission denied`) porque un proceso sin privilegios no puede bajar su `oom_score_adj` y los contenedores se creaban con un valor menor que el de la sesión. Se resolvió fijando `oom_score_adj` en los servicios de compose (`OOM_SCORE_ADJ`, exportado por `./dev`); `./dev shell`, `./dev artisan` y `./dev psql` dejaron de usar contenedores efímeros (`run --rm`) y volvieron a `podman exec`.
- 2026-11-29: Textos en inglés de los componentes del kit que usa la interfaz traducidos al español (botón de cerrar de diálogos y cajón, título oculto del cajón de navegación, control de la barra lateral y etiquetas de las notificaciones).
- 2026-11-29: Los anillos de foco de botones, campos y casillas se ven con opacidad completa y con contraste mínimo de 3:1 en claro y en oscuro.
- 2026-11-29: Los colores fijos de los componentes editados (mensaje de error de campo, texto del botón destructivo y fondo detrás de diálogos y cajón) usan los tokens semánticos.
### Problemas conocidos
- 2026-11-28: Las pantallas del kit (inicio de sesión, ajustes) siguen en inglés hasta un prompt de traducción posterior.
- 2026-11-29: Las pantallas de Ajustes siguen en inglés y con el estilo del kit hasta un prompt de traducción.
- 2026-11-29: El saldo inicial de una cuenta no se puede editar todavía.
- 2026-11-29: Quedan sin uso componentes de interfaz del kit (`components/ui/*`) que la aplicación no emplea; se revisarán después del 2C.
- 2026-11-29: Tras retirar la navegación antigua quedan sin uso los hooks `use-initials` y `use-mobile-navigation` (los hooks quedan fuera del alcance del 2B.2a).
- 2026-11-29: `vp check` informa un problema de formato previo en `pages/settings/profile.tsx`.
- 2026-11-29: El botón de contraer o expandir el menú mide 32 px en escritorio (el ancho de la barra contraída no admite 44 px).
- 2026-11-29: `TransactionService` todavía permite registrar un ingreso en una tarjeta; la regla solo se aplica en el formulario HTTP. Se decidió en el 2C (el usuario: «un ingreso suma a una cuenta, no a una tarjeta») cuando los servicios no se podían modificar; la nota se guardó primero en una memoria fuera del repositorio y en el 2C.1 se trasladó a `CLAUDE.md`.
- 2026-11-29: No hay alerta de pagos vencidos: el calendario de tarjetas solo calcula la próxima fecha límite.
- 2026-11-29: Editar un movimiento cuya cuenta está archivada muestra la cuenta, pero el servicio rechaza guardarlo mientras siga archivada.
- 2026-11-29: El botón de cerrar (X) de los diálogos y hojas del kit mide menos de 44 px; el modal de movimientos ofrece además "Cancelar" de 44 px.
- 2026-11-29: Entre series vecinas del gráfico de gastos el contraste por luminosidad es de 1.48 a 1.52:1. La paleta de Primer no permite 2:1 con tonos que cumplan 3:1 contra la superficie; las series se distinguen por el tono, el borde de la superficie, el tooltip y la tabla.
- 2026-11-29: Una cuenta que no es tarjeta todavía puede crearse con saldo inicial negativo (la regla de saldos solo rige para operaciones).
