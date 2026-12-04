# Despliegue en producción

Guía para instalar, actualizar y respaldar Alcancía Guayaca en el servidor de casa
(Ubuntu Server 26.04 LTS, Docker Engine con el plugin compose, solo red local, HTTP).
Todo se hace con el script `./prod` desde la carpeta del repositorio en el servidor.

Marcadores que debes reemplazar por tus valores (nunca los escribas en un archivo versionado):

| Marcador | Qué es |
|---|---|
| `CHANGE_ME_SERVER_LAN_IP` | IP del servidor en la red local (por ejemplo, la que muestra `ip -4 addr`) |
| `CHANGE_ME_GITHUB_OWNER` | Usuario u organización de GitHub dueña del repositorio |
| `CHANGE_ME_USER` | Tu usuario en el servidor |

## 1. Requisitos (ya hechos)

- Ubuntu Server 26.04 LTS con Docker Engine y el plugin compose del repositorio oficial de Docker.
- Tu usuario está en el grupo `docker` (`groups` lo muestra; si no: `sudo usermod -aG docker $USER` y vuelve a entrar).
- Acceso SSH a GitHub con el alias de host `github-alcancia` en `~/.ssh/config`.
- Pi-hole ocupa los puertos 53, 80 y 443 del servidor. La app usa el **8080**, atado solo a la IP de la red local.

Qué queda corriendo: tres contenedores (`web` con nginx, `app` con PHP-FPM, `db` con PostgreSQL 18),
con límites de memoria de 128 MB, 768 MB y 1.5 GB. No hay programador de tareas, ni cola, ni correo.

## 2. Primera instalación

```bash
mkdir -p ~/Projects
cd ~/Projects
git clone git@github-alcancia:CHANGE_ME_GITHUB_OWNER/alcancia-guayaca.git
cd alcancia-guayaca
```

Crea el archivo de entorno (el único archivo que se edita en el servidor; git lo ignora):

```bash
cp .env.prod.example .env.prod
chmod 600 .env.prod
openssl rand -hex 24          # copia el resultado en DB_PASSWORD
ip -4 addr show               # busca la IP de la red local
nano .env.prod
```

En `.env.prod` completa:

- `DB_PASSWORD`: el valor de `openssl rand -hex 24`.
- `APP_BIND_ADDR`: la IP de la red local del servidor (nunca `0.0.0.0`).
- `APP_URL`: `http://CHANGE_ME_SERVER_LAN_IP:8080` con esa misma IP.
- `BACKUP_DIR`: déjalo vacío para usar `$HOME/backups/alcancia-guayaca`, o pon una ruta absoluta.

Construye las imágenes y genera la clave de la app:

```bash
./prod build
./prod keygen                 # imprime base64:...; cópialo en APP_KEY de .env.prod
nano .env.prod
```

Primer despliegue (la base está vacía: no hay respaldo previo; crea las tablas):

```bash
./prod deploy
```

Al final dice `Desplegado: <sha>`. Abre `http://CHANGE_ME_SERVER_LAN_IP:8080` desde otro equipo de la red.

Crea el primer usuario (desde una terminal SSH: pide la contraseña sin mostrarla):

```bash
./prod artisan usuario:crear "Nombre Apellido" correo@example.com
```

Si alguien olvida su contraseña, se le da una clave temporal (se muestra una sola vez y
deberá cambiarla al entrar):

```bash
./prod artisan usuario:restablecer-clave correo@example.com
```

Instala el respaldo semanal (domingo 03:30, hora del servidor):

```bash
./prod install-timer --dry-run   # muestra lo que va a escribir
./prod install-timer             # pregunta s/N e instala con sudo
systemctl list-timers alcancia-guayaca-backup.timer
```

**Antes de cargar datos reales**, prueba que un respaldo se puede restaurar:

```bash
./prod backup
./prod verify-backup
```

`verify-backup` restaura el respaldo en una base desechable (sin puertos ni red), valida las
restricciones, muestra filas por tabla y borra la base desechable. La base real no se toca.

## 3. Actualizar

En el PC de desarrollo se hace commit y push. En el servidor:

```bash
cd ~/Projects/alcancia-guayaca
./prod deploy
```

`deploy` hace, en orden:

1. Comprueba: rama `main`, ningún archivo versionado modificado, `.env.prod` completo
   (sin `CHANGE_ME`, `APP_ENV=production`, `APP_DEBUG=false`) y al menos 2 GB libres.
2. `git pull --ff-only` (nunca hace commit ni push).
3. Construye las imágenes con el nuevo sha y recuerda el anterior en `.deploy-state`.
4. Si la base tiene tablas, hace un respaldo `predeploy`; si falla, cancela sin cambiar nada.
5. Modo mantenimiento, arranca la versión nueva, `migrate --force`, sale de mantenimiento.
6. Comprueba `/up` e imprime el sha desplegado.

Si una migración falla, la app queda en mantenimiento y el script explica qué hacer.
Las migraciones nunca se revierten solas.

Si `deploy` se niega porque hay archivos versionados modificados: en el servidor no se edita
código. Guarda una copia fuera del repositorio si te sirve, descarta el cambio con
`git restore <archivo>` y haz el cambio en el PC de desarrollo.

## 4. Volver a la versión anterior

```bash
./prod rollback           # a la versión anterior registrada en .deploy-state
./prod rollback 1a2b3c4   # a las imágenes de un sha concreto (deben existir)
./prod status             # versión que corre y código en disco
```

`rollback` solo cambia las imágenes (el código). **No revierte migraciones.** Si la versión
nueva cambió el esquema o los datos, se deshace con `./prod restore` y el respaldo `predeploy`
de ese despliegue (su nombre lleva el sha de la versión que corría antes).

Las imágenes viejas no se borran solas. Para liberar disco, borra a mano las de shas viejos
(nunca la del sha actual ni la del anterior):

```bash
docker image ls alcancia-guayaca-app
docker image rm alcancia-guayaca-app:<sha-viejo> alcancia-guayaca-web:<sha-viejo>
```

## 5. Respaldos, restauración y verificación

Los respaldos están en `BACKUP_DIR` (por defecto `~/backups/alcancia-guayaca`, permisos `700`;
archivos `600`). Cada respaldo son dos archivos con el mismo nombre:

- `alcancia-<tipo>-<fecha UTC>-<sha>.dump`: `pg_dump` en formato custom.
- `alcancia-<tipo>-<fecha UTC>-<sha>.env`: copia de `.env.prod` (la `APP_KEY` y la clave de la base viven ahí).

| Tipo | Cuándo | Se conservan |
|---|---|---|
| `weekly` | timer de systemd, domingo 03:30 | los últimos 8 |
| `predeploy` | antes de cada `deploy` con datos y antes de cada `restore` | los últimos 8 |
| `manual` | `./prod backup` | todos (nunca se borran solos) |

Los respaldos no están cifrados y están en el mismo servidor: si el disco muere, se pierden.
Copiarlos a otro equipo de vez en cuando es responsabilidad tuya.

```bash
./prod backup                       # respaldo manual
./prod backup --dry-run             # muestra qué semanales/previos viejos se borrarían; no respalda
./prod verify-backup                # prueba el respaldo más nuevo en una base desechable
./prod verify-backup <archivo.dump> # prueba uno concreto
ls -1t ~/backups/alcancia-guayaca   # lista, el más nuevo primero
```

Restaurar (reemplaza la base real por completo):

```bash
./prod restore ~/backups/alcancia-guayaca/alcancia-manual-<fecha>-<sha>.dump
```

Pide escribir `RESTAURAR`, hace antes un respaldo de seguridad `predeploy`, detiene `web` y `app`,
restaura y vuelve a arrancar. Si el respaldo es de otra versión del código, el script lo avisa:
vuelve a esa versión con `./prod rollback <sha>` o despliega para migrar.

Si alguna vez se pierde `.env.prod`, se recupera del `.env` que acompaña al respaldo.

## 6. Lo que NUNCA se hace

- `docker compose down -v`, `docker volume rm` ni `docker system prune --volumes`: borran la base de datos. (`./prod down` nunca borra volúmenes y se niega si le pasas opciones.)
- Editar archivos versionados en el servidor (el único que se edita es `.env.prod`).
- Hacer commit o push desde el servidor.
- Subir `.env.prod` o un respaldo a git.
- Abrir o redirigir un puerto en el router, o exponer la app a internet. Sin VPN o túnel, y sin
  reconsiderar el doble factor, la app es solo para la red local.
- Poner `APP_BIND_ADDR=0.0.0.0` o `APP_DEBUG=true`.
- `migrate:rollback`, `migrate:fresh` o `db:wipe` contra la base de producción.

## 7. Activar HTTPS más adelante

Hoy la app usa HTTP en la red local: la cookie de sesión no lleva `Secure` y no hay HSTS.
Para pasar a HTTPS (en el mismo puerto 8080):

1. Consigue un certificado para la IP o el nombre del servidor (por ejemplo, de una CA propia
   instalada en tus equipos) como `fullchain.pem` y `privkey.pem`.
2. Cópialos al volumen `web-certs` (montado de solo lectura en nginx; nginx corre con el uid 101):

   ```bash
   docker run --rm \
     -v alcancia-guayaca-prod_web-certs:/certs \
     -v "$HOME/certs-alcancia:/src:ro" \
     docker.io/library/alpine:3 sh -c '
       cp /src/fullchain.pem /src/privkey.pem /certs/ &&
       chown 0:101 /certs/fullchain.pem /certs/privkey.pem &&
       chmod 644 /certs/fullchain.pem && chmod 640 /certs/privkey.pem'
   ```

3. En el PC de desarrollo, en `docker/prod/default.conf`: cambia `listen 8080 default_server;`
   por las líneas del bloque HTTPS comentado al final del archivo (`listen 8080 ssl …`,
   `ssl_certificate…`, `error_page 497 …`). Commit y push.
4. En el servidor, en `.env.prod`, cambia dos variables:
   `APP_URL=https://CHANGE_ME_SERVER_LAN_IP:8080` y `SESSION_SECURE_COOKIE=true`.
5. `./prod deploy`.
6. Solo cuando HTTPS funcione en todos tus equipos, activa la línea de HSTS del bloque (los
   navegadores la recuerdan un año).

## 8. Problemas frecuentes

| Síntoma | Causa probable | Qué hacer |
|---|---|---|
| `no se puede hablar con Docker` | El usuario no está en el grupo `docker` | `sudo usermod -aG docker $USER`, cerrar sesión y volver a entrar |
| `deploy` dice que hay `CHANGE_ME` | `.env.prod` incompleto | Completar `.env.prod` |
| `deploy` se niega por archivos modificados | Se editó un archivo versionado en el servidor | `git status`; copiar lo que sirva fuera; `git restore <archivo>` |
| Error al publicar el puerto 8080 | Otro programa usa el puerto o la IP de `APP_BIND_ADDR` no es del servidor | `sudo ss -tlnp \| grep 8080`; revisar la IP con `ip -4 addr`; cambiar `APP_PORT` y `APP_URL` si hace falta |
| `web no quedó sano` | La app no arranca (clave vacía, error de PHP) | `./prod logs app` y `./prod logs web` |
| `APP_KEY está vacío` | Falta la clave | `./prod keygen` y pegarla en `.env.prod` |
| Página «503 Service Unavailable» que no se va | La app quedó en mantenimiento (migración fallida o despliegue cortado) | Revisar `./prod logs app`; cuando esté bien: `./prod artisan up` |
| «419 Page Expired» al entrar | Se entra por una URL distinta de `APP_URL`, o la sesión caducó | Entrar por la URL de `APP_URL` y recargar |
| «429 Too Many Requests» al entrar | Límite de nginx: 10 intentos de inicio de sesión por minuto por IP | Esperar un minuto |
| Error 500 | Excepción de la app | `./prod logs app` (registra desde nivel `warning`) |
| `usuario:crear` dice que necesita una terminal | Se ejecutó sin terminal (por ejemplo, desde un script) | Ejecutarlo en una sesión SSH interactiva |
| `pg_restore terminó con errores` en `verify-backup` | Respaldo dañado o incompleto | Hacer otro con `./prod backup` y verificarlo; no confiar en el dañado |
| Poco espacio libre | Imágenes viejas o respaldos manuales | `df -h`, `docker system df`; borrar imágenes de shas viejos (sección 4) |

## 9. Puertos, memoria y disco

```bash
sudo ss -tlnp | grep -E ':(53|80|443|8080)\b'   # Pi-hole en 53/80/443, la app solo en IP:8080
./prod status                                    # contenedores y versión desplegada
docker stats --no-stream                         # memoria de cada contenedor frente a su límite
free -h                                          # memoria del servidor
df -h / ~/backups                                # disco del sistema y de los respaldos
docker system df                                 # espacio de imágenes, contenedores y volúmenes
./prod logs web                                  # registros (Ctrl+C para salir); también app o db
```

Los registros de cada contenedor rotan solos (3 archivos de 10 MB).

## 10. Cómo se verificó

Los archivos se probaron en el PC de desarrollo con **Podman** (no con Docker): construcción de
las imágenes, dos despliegues seguidos, rollback, respaldos, verificación y restauración, todo
contra una pila desechable. Docker Engine en el servidor puede comportarse distinto en detalles
(por ejemplo, la rotación de registros y la IP de origen que ve nginx); si algo falla en el
primer despliegue, revisa `./prod logs` y la tabla de problemas.
