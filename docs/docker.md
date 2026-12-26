# Docker y despliegue automático

## Trabajar en tu máquina

Solo hace falta Docker. No se instala PHP ni MySQL.

```sh
cp .env.example .env
export UID_LOCAL=$(id -u) GID_LOCAL=$(id -g)
docker compose -f docker-compose.dev.yml up -d --build      # http://localhost:8000
docker compose -f docker-compose.dev.yml exec app php artisan key:generate
docker compose -f docker-compose.dev.yml exec app php artisan migrate --seed
docker compose -f docker-compose.dev.yml --profile reloj up -d   # contadores de subasta
sh docker/probar.sh                                         # pruebas
```

Si cambia `composer.lock`: `docker compose -f docker-compose.dev.yml down`, borrar el volumen `*_vendor` y volver a levantar con `--build`.

## Flujo de trabajo

Rama desde `main`, PR y merge. Las pruebas **no corren solas**: antes del merge se ejecutan con `sh docker/probar.sh` o desde Actions → Pruebas. Para obligarlo, proteger `main` en GitHub (Settings → Branches).

## Servidor (todavía sin probar)

El despliegue automático está **apagado**. Antes de activarlo:

1. Instalar Docker y clonar el repositorio en una carpeta, con su `.env`, `storage/` y `public/media/` actuales.
2. MySQL: debe escuchar en la red de Docker y aceptar al usuario desde ella. `DB_HOST` lo fija `docker-compose.yml`.
3. Apache como proxy (`a2enmod proxy proxy_http headers`), y comprobar que las URL generadas conservan el prefijo:

```apache
ProxyPass        /subastas-backend/public/ http://127.0.0.1:8090/
ProxyPassReverse /subastas-backend/public/ http://127.0.0.1:8090/
```

4. Quitar el `proceso:reloj` de supervisor y los cron anteriores: si no, los contadores descuentan doble.
5. En GitHub (Settings → Secrets and variables → Actions):
   - Secretos: `SSH_HOST`, `SSH_USER`, `SSH_KEY`.
   - Variables: `CARPETA` (ruta del clon) y `DESPLIEGUE_ACTIVO=true`.

Las migraciones no corren solas: respaldar la base y lanzar **Desplegar** a mano marcando *Ejecutar migraciones*.

## Probar la receta del servidor en tu PC

Usa el MySQL de la PC (por su socket, sin cambiar su configuración) y una copia de la base, con los correos desactivados.

```sh
mysql -uroot -p -e "create database db_subastas_docker"
mysqldump -uroot -p --single-transaction db_subastas | mysql -uroot -p db_subastas_docker
export UID_LOCAL=$(id -u) GID_LOCAL=$(id -g)
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d --build   # http://localhost:8090
docker compose -f docker-compose.yml -f docker-compose.local.yml down            # apagar
```

En el servidor la conexión es por red (`host.docker.internal`); eso no se prueba así.
