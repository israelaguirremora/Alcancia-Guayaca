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
- Tu usuario puede usar `sudo`. En este servidor **no** está en el grupo `docker`: `./prod` usa
  `sudo docker` (ver «Docker con o sin sudo» abajo).
- Acceso SSH a GitHub con el alias de host `github-alcancia` en `~/.ssh/config`.
- Pi-hole ocupa los puertos 53, 80 y 443 del servidor. La app usa el **8080**, atado solo a la IP de la red local.

### Docker con o sin sudo

`./prod` elige solo cómo llamar a Docker, en este orden, y lo usa en todo el comando:

1. **Con el grupo `docker`** (`groups` lo muestra): `docker` directo, sin `sudo` y sin contraseña.
   Se activa con `sudo usermod -aG docker $USER` y volviendo a entrar. Ojo: el grupo `docker`
   equivale a tener root.
2. **Sin el grupo, con la credencial de sudo guardada** (o sin contraseña en sudoers):
   `sudo -n docker`. Nunca pregunta: si la credencial caduca a mitad de la ejecución (en
   Ubuntu, unos 15 minutos sin usar `sudo`), la llamada siguiente falla en lugar de preguntar.
3. **Sin el grupo y sin credencial guardada, con terminal:** `sudo docker`. Pide la contraseña
   al empezar y puede volver a pedirla **a mitad de la ejecución** si la credencial caduca
   durante un paso largo (por ejemplo, una construcción sin caché). Sin terminal (un script)
   no se puede pedir y `./prod` se niega con «no se puede hablar con Docker».

En el servidor real se usa el modo 2 o el 3. Para no tener una pregunta de contraseña a mitad
del despliegue, ejecuta `sudo -v` justo antes (`sudo -v && ./prod deploy`): así se usa el modo
2. Cuando `deploy` se relanza tras un `git pull` con commits nuevos (sección 3), el script
nuevo vuelve a elegir y, con la contraseña ya dada, queda en el modo 2. Los límites de tiempo
de los pasos con la base también corren bajo ese mismo `sudo`
(sección 5). Los comandos `docker …` que esta guía pide escribir a mano (secciones 4, 8 y 9)
llevan `sudo` delante si tu usuario no está en el grupo `docker`.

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
   (sin `CHANGE_ME`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` con `base64:` y
   32 bytes) y al menos 2 GB libres.
2. `git pull --ff-only` (nunca hace commit ni push). Si falla, cancela sin tocar nada. Si
   trajo commits nuevos, `deploy` se relanza con el `./prod` recién descargado (opción
   interna `--sin-pull`): ese repite las comprobaciones del paso 1 y hace el resto una sola
   vez, así que los pasos 3 a 6 siempre corren con el código nuevo.
3. Construye las imágenes con el nuevo sha y recuerda el anterior en `.deploy-state`.
4. Cuenta las tablas de la base (límite de 30 s): con tablas hace un respaldo `predeploy`
   (si falla, cancela sin cambiar nada); con cero no respalda (primer despliegue); si no
   puede comprobarlo, cancela antes del modo mantenimiento («no se pudo comprobar si la
   base tiene datos; no se despliega») y sugiere `./prod status`.
5. Modo mantenimiento, arranca la versión nueva, `migrate --force`, sale de mantenimiento.
6. Comprueba `/up` e imprime el sha desplegado.

Si una migración falla, la app queda en mantenimiento y el script explica qué hacer.
Las migraciones nunca se revierten solas.

Opción interna o avanzada: `./prod deploy --sin-pull` despliega el código ya descargado, sin
hacer `git pull`. Es la que usa el relanzamiento del paso 2; igual comprueba la rama, los
archivos modificados, `.env.prod` y el espacio libre.

Si `deploy` se niega porque hay archivos versionados modificados, lista los archivos y no
toca nada. En el servidor no se edita código; si fue un **arreglo de emergencia**:

```bash
git diff HEAD > ~/arreglo-servidor.patch   # 1. guarda el arreglo (también lo agregado con git add)
# 2. cópialo al PC de desarrollo (scp), aplícalo (git apply) y haz commit y push ESE MISMO DÍA
git checkout HEAD -- <archivo>             # 3. descártalo en el servidor (vuelve a como está en HEAD)
./prod deploy                              # 4. vuelve a desplegar (ya con el arreglo desde git)
```

`git diff HEAD` y `git checkout HEAD -- <archivo>` cubren también los cambios agregados con
`git add`; `git checkout -- <archivo>` sin `HEAD` restauraría desde el índice y los dejaría.
Úsalo solo con los archivos versionados que lista `deploy`.

Nada se guarda ni se descarta de forma automática.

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

Límites aceptados hoy:

- Los respaldos no están cifrados y están en el mismo disco del servidor: si el disco muere,
  se pierden. Copiarlos a otro equipo de vez en cuando es responsabilidad tuya.
- El timer semanal no avisa si falla. Los lunes revisa que haya un `weekly` nuevo y que el
  servicio terminara bien:
  `ls -1t ~/backups/alcancia-guayaca | head` y
  `journalctl -u alcancia-guayaca-backup.service -n 30 --no-pager`.
- El timer no verifica los respaldos: ejecuta `./prod verify-backup` de vez en cuando.

Límites de tiempo: el conteo de tablas del despliegue se corta a los 30 s; `pg_dump`, la
comprobación con `pg_restore --list` y los pasos de `verify-backup` que usan la base, a los
10 minutos (cada espera de la base desechable, a los 30 s). Al cortarse, el mensaje dice qué
paso fue y se mata con SIGKILL todo el árbol del cliente de Docker (también bajo `sudo`). Un
`pg_dump` cortado borra su archivo temporal y el respaldo falla. El servicio de systemd tiene
`TimeoutStartSec=30min`. Si actualizas `docker/prod/systemd/`, vuelve a ejecutar
`./prod install-timer` (instala las unidades y hace `daemon-reload`).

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

### Probar los límites de tiempo

Simula un paso colgado: un `sleep 59` en el contenedor `db` con un límite corto.

```bash
time ./prod test-timeout 5       # debe cortarse a los ~5 s y decir «No quedó ningún proceso…»
ps -ef | grep -E '[d]ocker(-compose| compose)'   # no debe aparecer ningún «exec -T db sleep 59»
```

El `sleep` dentro del contenedor sigue hasta terminar (menos de un minuto); lo que se mata es
el cliente de Docker en el servidor.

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
| `no se puede hablar con Docker` | Docker no está en marcha, o el usuario no está en el grupo `docker` y no hay terminal para pedir la contraseña de `sudo` | `sudo systemctl status docker`; ejecutar `./prod` en una sesión SSH interactiva o antes `sudo -v`; o entrar al grupo (sección 1) |
| `sudo: a password is required` a mitad de un comando | Sin el grupo `docker`, la credencial de `sudo` caducó durante un paso largo (modo 2 de la sección 1) | `sudo -v` y repetir el comando; si fue en `deploy`, revisar `./prod status` antes |
| `deploy` dice que hay `CHANGE_ME` | `.env.prod` incompleto | Completar `.env.prod` |
| `deploy` se niega por archivos modificados | Se editó un archivo versionado en el servidor | Seguir los pasos que imprime (sección 3): `git diff HEAD > ~/arreglo-servidor.patch`, commit en el PC de desarrollo, `git checkout HEAD -- <archivo>` |
| `no se pudo comprobar si la base tiene datos` | `db` no responde, o el cliente de Docker se colgó (límite de 30 s) | `./prod status` y `./prod logs db`; ver sección 11 |
| `se agotó el tiempo límite (…) en el paso «…»` | Un paso con la base se colgó o tardó demasiado | Ver sección 11; repetir con `</dev/null` |
| Error al publicar el puerto 8080 | Otro programa usa el puerto o la IP de `APP_BIND_ADDR` no es del servidor | `sudo ss -tlnp \| grep 8080`; revisar la IP con `ip -4 addr`; cambiar `APP_PORT` y `APP_URL` si hace falta |
| `web no quedó sano` | La app no arranca (clave vacía, error de PHP) | `./prod logs app` y `./prod logs web` |
| `APP_KEY está vacío` | Falta la clave | `./prod keygen` y pegarla en `.env.prod` |
| `APP_KEY no empieza con «base64:»` o `no es válida` | Clave escrita a mano o incompleta (la app daría HTTP 500: «Unsupported cipher or incorrect key length») | `./prod keygen` y pegar la línea completa |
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

## 11. `docker compose exec` se cuelga con `sudo`

Visto en el servidor (Docker Engine con el plugin compose, `./prod` usando `sudo docker compose`
porque el usuario no está en el grupo `docker`). Mismo comando
(`exec -T db sh -c 'psql … -tAc "select 1"'`):

| stdin | stdout | Resultado |
|---|---|---|
| cerrado | terminal | bien |
| terminal | terminal | bien |
| cerrado | capturado (`$(…)`) | bien |
| terminal | capturado (`$(…)`) | **se cuelga** |
| terminal | a un archivo | **se cuelga** |

Dentro del contenedor el comando ya terminó; es el cliente el que no vuelve. El cliente colgado
ignora SIGTERM (`sudo timeout 20 …` no lo corta) y solo muere con SIGKILL (el `docker compose` y
el hijo `docker-compose` del plugin). Excepción sin explicar del todo: `exec -T app php artisan
down >/dev/null 2>&1` (stdin terminal, stdout a `/dev/null`) no se colgó; la regla podría ser más
estrecha que la tabla. Con systemd (sin terminal, sin `sudo`) el respaldo semanal funciona.

Qué hace `./prod`: cada llamada a Docker que no lee stdin lleva `</dev/null`; las que leen un
archivo (`restore`, `pg_restore --list`) lo conservan, y las interactivas (`psql`, `shell`,
`artisan`, `usuario:crear`) usan la terminal. Además, los pasos con la base tienen límite de
tiempo (sección 5). Si un comando de `./prod` se cuelga de todos modos, córtalo y repítelo con
stdin cerrado, por ejemplo `./prod backup manual </dev/null`.
