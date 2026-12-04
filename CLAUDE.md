# Alcancía Guayaca: reglas de trabajo

## Proyecto
App de control de finanzas personales, multiusuario (cada usuario ve solo sus datos) y de uso interno. Stack: Laravel 13, Inertia, React, TypeScript, PostgreSQL, nginx y PHP-FPM en contenedores. Desarrollo en un PC con Podman rootless; producción en un servidor Ubuntu con Docker. Repositorio remoto: `origin` en GitHub (privado). Los push los hace el usuario.

## Decisiones acordadas (restricciones del proyecto)
- El dinero se guarda como entero en centavos (bigint). Nunca float.
- El periodo financiero es el mes calendario.
- Los ingresos tienen una ventana esperada y una fecha y monto reales confirmados por el usuario.
- Las reglas personales (días de corte, topes, orden de pago) son datos editables, no constantes en el código.
- Cada cambio de fecha de corte guarda desde cuándo rige: desde el mes siguiente.
- El repositorio es privado y no contiene datos reales (montos, bancos, cuentas) ni en seeders ni en git.
- Los archivos .env nunca se versionan.
- TypeScript sin endurecer la configuración por defecto al inicio.
- Tarjeta de crédito: es una cuenta cuyo saldo es la deuda. Una compra con tarjeta es un gasto en la fecha de la compra (con categoría y naturaleza) y aumenta la deuda; no mueve cuentas bancarias. El pago de la tarjeta es una transferencia que reduce la deuda y NO es un gasto. No hay transferencias desde tarjetas. Se permite pagar de más (deuda negativa = saldo a favor).
- **Saldos:** las cuentas que no son tarjeta ni Corriente (Efectivo, Ahorros, Inversión, Otro) no pueden quedar con saldo negativo por una operación; se comprueba contra el saldo de hoy en crear, editar y dar de baja. Corriente admite sobregiro. Una operación que no empeora una cuenta ya negativa se permite.
- **Nombres únicos:** cuentas por (usuario, tipo, nombre normalizado) entre activas; categorías por (usuario, tipo, padre, nombre normalizado) entre activas; las archivadas no cuentan; un padre nulo cuenta como igual. Nombre normalizado: sin espacios al inicio y al final y en minúsculas (`lower(btrim(name))`, índices parciales `accounts_user_type_name_active_unique` y `categories_user_kind_parent_name_active_unique`).
- **Reembolsos:** tipo propio `refund` ligado a un gasto (`refund_of_id`, clave foránea compuesta con `user_id`). Aumenta el saldo de la cuenta de destino (en una tarjeta baja la deuda); puede ir a cualquier cuenta activa, por defecto la del gasto. No hereda copia de categoría ni naturaleza: se derivan del gasto. Parciales hasta completar el monto del gasto; no exceden lo reembolsable ni son anteriores al gasto. No se puede dar de baja un gasto con reembolsos activos, ni bajar su monto por debajo de lo reembolsado, ni moverlo después de su primer reembolso. En el panel el reembolso reduce el gasto del mes ORIGINAL del gasto; en Movimientos aparece en el mes en que ocurrió. Nunca cuenta como ingreso.
- **Restablecer contraseña:** inhabilitado por la bandera `PASSWORD_RESET_ENABLED` (por defecto falso): las rutas dan 404. El código se conserva. La clave se restablece con `usuario:restablecer-clave`.
- **Categorías:** se pueden borrar de verdad; borrar un padre borra sus hijas; con movimientos activos hay tres salidas (archivar, reasignar, dejar sin categoría). Las subcategorías van en un desplegable por tarjeta.
- **Datos de prueba:** `demo:sembrar {correo}`, solo en local: aditivo, idempotente por usuario y con nombres inventados «Demo …».
- **Ingresos a tarjeta:** una tarjeta no es una cuenta: un ingreso suma a una cuenta, nunca a una tarjeta (aunque la tarjeta se pague desde esa cuenta). El bloqueo vive solo en el FormRequest; `TransactionService` lo acepta (hay un test que lo usa para un reembolso).
- **Pagos programados:** plantilla (qué se espera, cada cuánto, duración, monto fijo o rango, fecha límite o ventana) y ocurrencia calculada, no guardada; solo se guarda al pagar, omitir o ajustar. El pago se vincula a UN movimiento (`transaction_id`); si el movimiento se da de baja, la ocurrencia vuelve a pendiente. Tipos: gasto, ingreso y aporte (transferencia a una cuenta de Inversión). `kind`, `recurrence` y `starts_on` no se editan; cambios en la plantilla solo rigen hacia adelante. Duración: permanente o cantidad + días/meses/años (se incluyen las ocurrencias cuya fecha límite cae antes de inicio + duración). El monto fuera de rango es un aviso, nunca un bloqueo.
- **Diferidos con tarjeta:** no se modelan como plantilla; una compra a cuotas con tarjeta se registra como una compra. Un cargo recurrente fijo a tarjeta (por ejemplo un seguro mensual) sí puede ser plantilla de gasto.
- **Saldo inicial:** no puede ser negativo salvo en Corriente y tarjetas (la deuda de una tarjeta se guarda como saldo negativo).
- **Tarjetas:** el saldo inicial se elige como «Con deuda» o «Con saldo a favor», con monto siempre positivo. La deuda se guarda como saldo negativo.
- **Autenticación:** registro cerrado, sin doble factor, sin verificación de correo, sin llaves de acceso, sin eliminar cuenta, sin «Recordarme». El enlace de recuperar contraseña lleva a «Servicio no disponible». Sesión: 120 minutos de inactividad y termina al cerrar el navegador. Idioma de la interfaz `es`.
- **Pago fijo:** el monto va bloqueado; «Pagué otro monto» lo desbloquea. El veredicto se calcula igual en el servidor.
- **Entradas numéricas:** los campos de dinero y de enteros son de texto con `inputmode`, con filtrado de teclas y pegado (dinero: dígitos y un separador decimal, máximo 2 decimales; enteros: solo dígitos). El servidor es la validación real. El saldo inicial admite `-` solo si el tipo de cuenta lo permite.
- **Avisos de pagos programados:** cada plantilla de gasto o aporte tiene `alert_days_before` (0–30, por defecto 3); la alerta del panel aparece desde esa distancia a la fecha límite y también si venció. Ingresos: solo «sin confirmar».
- **Panel General:** fila 1 fija con tres gráficos (gastos, ingresos, ahorro/inversiones); fila 2 con Alertas y Pagos próximos con altura máxima y desplazamiento interno. Las cuadrículas llenan el ancho de forma proporcional y las tarjetas no se estiran por sus vecinas (`items-start` en listas de tarjetas). Esto reemplaza en el panel la cuadrícula anterior con `auto-fill` y ancho mínimo.
- Los saldos se calculan siempre (saldo inicial + movimientos) y nunca se guardan. Convención de signo: ingresos, transferencias entrantes y reembolsos suman; gastos y transferencias salientes restan. El saldo inicial de una tarjeta es su deuda inicial y se guarda en negativo.
- Una transferencia son dos filas enlazadas por transfer_id; se editan y se dan de baja juntas.
- Bajas: los movimientos usan borrado lógico; las cuentas usan archived_at. Las categorías se archivan o se borran de verdad (ver **Categorías**); fuera de eso no hay borrado físico en el dominio.
- Las fechas son columnas date sin hora, en la zona America/Guayaquil. No se registran movimientos con fecha futura.
- Montos: clase Money sobre enteros (centavos), sin float. Entrada: punto o coma como separador decimal, hasta 2 decimales, sin separador de miles. Presentación: siempre 2 decimales con el formato 1,234.56 (locale en-US fijo) mediante una única función de formato.
- Moneda única: USD.
- Corte y límite de pago de cada tarjeta se guardan como historial (card_billing_rules) con vigencia desde el día 1 del mes siguiente. Un día 31 en un mes corto se ajusta al último día del mes.
- **Catálogo:** cada usuario recibe su copia del catálogo de categorías (genérico, no personal) al crearse (`DefaultCatalogService`, idempotente por nombre). Los nombres de cuentas y categorías son únicos por usuario (ver **Nombres únicos**). No se siembra nada sin dueño.
- **Multiusuario:** cada fila de dominio pertenece a un usuario (`user_id`). Aislamiento en dos capas: (1) alcance por usuario que falla cerrado (`App\Ownership`), enlace de rutas con 404 y validación de ids por usuario en los FormRequests (`OwnedRecord`); (2) claves foráneas compuestas `(id, user_id)` en la base. Nunca se crean ni se leen filas sin dueño. La omisión del alcance (`acrossAllUsers()`) solo en comandos y pruebas; el contexto explícito es `Owner::actAs($usuario, fn)`.
- **Administración:** no hay rol de administrador ni panel; los usuarios se crean con `usuario:crear` y las contraseñas se restablecen con `usuario:restablecer-clave` (clave temporal impresa una vez, con cambio obligatorio en el primer ingreso). Quien opera el servidor ve todos los datos.
- La interfaz está en español (`APP_LOCALE=es`), incluidas las pantallas del kit que se usan (login, confirmación de contraseña, Ajustes). Las páginas de Fortify para restablecer la contraseña siguen en inglés, no se enlazan y están inhabilitadas (ver **Restablecer contraseña**).
- Interfaz: navegación mediante una barra lateral fija a la izquierda (contraíble a iconos, con el estado conservado entre recargas) y el nombre de la app arriba; en pantallas estrechas pasa a un cajón que se abre con el botón "Menú". Accesibilidad obligatoria: aria, Esc en el cajón, foco visible y gestionado, contraste AA, objetivos táctiles de al menos 44 px y respeto a prefers-reduced-motion. Superficies sólidas, sin glassmorphism. El contenido usa todo el ancho disponible (el tope, si existe, es una sola variable CSS).
- Tema: claro y oscuro sincronizados con el navegador (por defecto "sistema"; sin preferencia, claro). Paleta basada en GitHub Primer: acento azul (botones primarios), verde para ingresos y lo positivo, rojo para gastos, deuda y acciones destructivas, amarillo para avisos. Definida solo mediante variables CSS semánticas en un único lugar. Sin morado ni tonos pastel. El significado nunca depende solo del color.
- El servidor envía los montos y las fechas ya formateados; el frontend no formatea ni interpreta dinero. Los campos de monto son texto y se validan en el servidor con Money.
- URLs en español (/cuentas, /categorias), nombres de ruta y código en inglés.
- Sin dependencias nuevas sin acordarlo; ante un componente faltante, usar elementos nativos o componentes simples propios.
- Las acciones destructivas (archivar) piden confirmación y explican su efecto.
- **Migraciones:** toda migración nueva lleva una fecha mayor que la de la última existente. Las migraciones que ya corrieron nunca se renombran.
- **Pruebas de aislamiento:** antes de comparar a dos usuarios, la prueba comprueba que AMBOS tienen datos del tipo que se evalúa. Una prueba cuyo escenario queda vacío no prueba nada.
- **Producción:** se despliega con `./prod` y `compose.prod.yaml`; el servidor solo hace `git pull --ff-only`, nunca hace commit ni push, y `./prod deploy` se niega si hay archivos versionados modificados. El único archivo que se edita en el servidor es `.env.prod` (no versionado). Solo `web` publica un puerto, atado a `APP_BIND_ADDR`. La base de datos no publica puertos. Nunca `down -v`. Las migraciones se ejecutan solo desde `deploy`, con respaldo previo, y nunca se revierten automáticamente.
- **Respaldos:** semanales (timer de systemd), antes de cada despliegue y manuales; se conservan los últimos 8 semanales y 8 previos; los manuales no se borran. Incluyen una copia de `.env.prod`. Sin cifrar y en el mismo servidor (riesgo aceptado por el usuario). Probar la restauración con `./prod verify-backup` antes de cargar datos reales.
- **HTTP:** el despliegue es HTTP en red local (decisión del usuario). Cookies sin `Secure`, sin HSTS. Para HTTPS hay un bloque deshabilitado en nginx y la guía explica cómo activarlo. No exponer la app a internet sin VPN o túnel y sin reconsiderar el doble factor.
- **Datos reales:** ningún dato real (IP, claves, nombres) en git; todo en `.env.prod`.

## Arquitectura del frontend
- **Navegación:** la única navegación es la barra lateral actual. Los componentes antiguos del kit (`app-shell`, `app-sidebar`, `nav-*`, etc.) se eliminaron en el 2B.2a: no recrearlos ni reutilizar sus nombres. El control de contraer/expandir vive en la cabecera de la barra (a la derecha del logo si está expandida; bajo el icono si está contraída), nunca en el pie.
- **Movimientos:** el registro rápido es un modal global (botón en la cabecera). Tipos: gasto, ingreso, transferencia y reembolso (pestaña propia; se edita con el gasto fijo); el tipo no se edita. Ingresos y salidas de transferencia no admiten tarjetas; el pago de tarjeta es una transferencia hacia ella. La naturaleza es obligatoria en el formulario de gastos. La fecha de hoy la entrega el servidor (`FinanceClock`).
- **Gráficos:** `recharts` solo para gráficos. El frontend recibe cifras numéricas únicamente para la geometría; todo texto de dinero viene formateado del servidor. Colores de series en tokens `--role-chart-*` de la paleta de visualización de datos de Primer (sin rojo, verde, morado ni amarillo), planos en barras y leyenda, con borde del color de la superficie y tabla de datos equivalente. Animaciones desactivadas con `prefers-reduced-motion`.
- **Selector de cuentas:** componente propio con buscador (patrón combobox); no usar `ui/select` para eso.
- **Botón "Nuevo movimiento":** solo en General y Movimientos (cada página lo activa con `showNewMovement` en su `.layout`).

## Reglas de metodología
1. Git: PROHIBIDO `git stash`, `git rebase` y `git push`. Solo se permite `git commit`, con commits separados por tema y staging selectivo (solo los archivos del tema). Tampoco se usan comandos destructivos: `reset --hard`, `clean -f`, `checkout --`, `restore` para descartar cambios, `commit --amend`, `branch -D` ni opciones de fuerza. No se modifican remotos ni ramas.
2. Bugs: PROHIBIDO corregir por cuenta propia bugs o errores ajenos al alcance del prompt en curso (incluye trabajo entregado en prompts anteriores). Primero se reportan y se espera decisión. Los fallos del código que se construye en el prompt actual sí se corrigen, para cumplir sus criterios, y se reportan en el resumen final.
3. Alcance: apegarse siempre al prompt enviado. No añadir funcionalidades, dependencias ni cambios no pedidos. Si algo es ambiguo o falta información, detenerse y preguntar.
4. Pruebas: evitar pruebas innecesarias o no solicitadas. Ejecutar solo las verificaciones que el prompt lista.
5. **Verificación final:** la suite completa, `vp check`, `vp lint` y el build se corren una vez, después de la última modificación de código.
6. Reporte final obligatorio, con tres listas: lo que se cumplió, lo que no se cumplió y las verificaciones que no se pudieron hacer (con el motivo).
7. Entorno: no instalar nada en el host sin pedirlo. PHP, Composer y Node se ejecutan solo dentro de contenedores.
8. CHANGELOG: al final de cada prompt se actualiza `CHANGELOG.md` en un commit propio.
9. **Memoria:** no guardar información del proyecto en memorias ni en archivos fuera del repositorio. Lo que valga la pena conservar va en `CLAUDE.md` o en `CHANGELOG.md`.

## Idioma
Código y comentarios en inglés. Mensajes de commit en español (pedido explícito del usuario). Interfaz de usuario, `CLAUDE.md` y `CHANGELOG.md` en español.

## Entorno
Todo se opera con el script `./dev`. SELinux está en Enforcing: el código se monta con `:Z` solo en la carpeta del proyecto. Los contenedores de PHP y Node corren con el UID/GID del usuario (keep-id). PostgreSQL nunca publica puertos al host.

- `./dev` exporta OOM_SCORE_ADJ para que `podman exec` funcione: el contenedor debe tener un oom_score_adj >= al de la sesión. No reintroducir `run --rm` para shell, artisan ni psql sin consultarlo.
- Las pruebas usan SIEMPRE la base alcancia_guayaca_test. Nunca ejecutar pruebas, migrate:fresh, migrate:rollback ni db:wipe contra la base de desarrollo. La base de pruebas se crea una vez con: ./dev psql -d postgres -c "CREATE DATABASE alcancia_guayaca_test;"
