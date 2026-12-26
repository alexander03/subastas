# Guía para pasar el servidor a Docker

Procedimiento para migrar la instalación actual a contenedores y activar el despliegue automático. La receta se ha probado en una PC, **todavía no en un servidor**, por lo que se debe aplicar primero en desarrollo.

## Condiciones previas

- [ ] Todos los cambios pendientes están integrados en `main` mediante PR.
- [ ] No hay validaciones desactivadas para pruebas.
- [ ] No hay ninguna subasta próxima.
- [ ] En el servidor no se ejecutan `migrate:fresh`, `migrate:refresh`, `db:seed` ni `docker/probar.sh`.

## 1. Revisar (solo consulta)

Se ejecuta en la carpeta actual del proyecto:

```bash
pwd; git status -sb; git log --oneline -1
docker --version; docker compose version
mysql --version
sudo ss -ltnp | grep -E ':(80|443|3306|8090)\b'
grep -rn "subastas" /etc/apache2/sites-enabled/
crontab -l; sudo supervisorctl status
php artisan migrate:status | tail -8
```

Los cambios hechos a mano en el servidor que muestre `git status` se deben guardar antes de continuar.

## 2. Respaldar

```bash
mysqldump -u USUARIO -p --single-transaction BASE > ~/subastas_$(date +%F_%H%M).sql
tar czf ~/subastas_archivos_$(date +%F).tar.gz .env storage public/media
```

## 3. Preparar una carpeta nueva

La instalación actual no se modifica, para poder volver atrás.

1. Instalar Docker, si falta, y agregar el usuario de despliegue al grupo `docker`.
2. Clonar `main` en una carpeta nueva.
3. Copiar en ella `.env`, `storage/` y `public/media/` de la carpeta actual.
4. Asignar los permisos: `sudo chown -R 33:33 storage public/media`

## 4. MySQL

El contenedor se conecta por red, por lo que MySQL debe aceptar esa conexión. **El MySQL es compartido: reiniciarlo afecta a los demás proyectos.**

- En su configuración: `bind-address = 127.0.0.1,172.17.0.1` (MySQL 8.0.13 o superior; la IP se confirma con `ip addr show docker0`).
- Usuario para las redes de Docker:

```sql
CREATE USER 'USUARIO'@'172.%' IDENTIFIED BY 'CLAVE';
GRANT ALL PRIVILEGES ON BASE.* TO 'USUARIO'@'172.%';
```

- El puerto 3306 no debe quedar abierto a internet. Si hay firewall, se permiten solo las redes de Docker.

## 5. Probar la app sin encender el reloj

```bash
docker compose up -d --build app
curl -i http://127.0.0.1:8090/api/instrucciones
docker compose run --rm app php artisan migrate:status
```

## 6. Migrar la base

La migración de permisos, si está pendiente:

- agrega `es_administrador` y `es_registro` a `tipousuarios`;
- crea las opciones de permisos y se las da al administrador;
- **quita al tipo de registro (normalmente el 2) sus accesos de gestión.** Se debe verificar que nadie del personal sea de ese tipo.

```bash
docker compose run --rm app php artisan migrate --force
```

## 7. Cambiar Apache

Guardar una copia del sitio actual, ejecutar `sudo a2enmod proxy proxy_http headers` y agregar:

```apache
ProxyPass        /subastas-backend/public/ http://127.0.0.1:8090/
ProxyPassReverse /subastas-backend/public/ http://127.0.0.1:8090/
```

`sudo apache2ctl configtest && sudo systemctl reload apache2`

Comprobar que `manual_url` en `/api/instrucciones` conserve `/subastas-backend/public`, que las imágenes carguen y que el login funcione. **Si el prefijo se pierde, volver atrás y reportarlo:** falta ajustar el código.

Copiar de nuevo `storage/` y `public/media/`, por si se subieron archivos mientras tanto.

## 8. Encender reloj y cron

Primero se debe **apagar** el `proceso:reloj` / `proceso:contador` antiguo (supervisor y cron) y el `schedule:run`.

El reloj inicia las electrónicas que estén en horario y cierra las que quedaron en `E`. Se revisan antes con:

```sql
SELECT id, proceso_id, bid_id FROM biens WHERE situacion='E' AND deleted_at IS NULL;
```

```bash
docker compose up -d
docker compose ps
docker compose logs reloj cron --tail 20
```

## 9. Despliegue automático

En GitHub → Settings → Secrets and variables → Actions:

- Secretos: `SSH_HOST`, `SSH_USER`, `SSH_KEY` (una llave solo para despliegues).
- Variables: `CARPETA` (la carpeta nueva) y `DESPLIEGUE_ACTIVO` = `true`.

El servidor debe poder hacer `git pull` sin solicitar clave. Desde entonces, cada merge a `main` corre las pruebas y despliega. Las migraciones solo se ejecutan al lanzar **Desplegar** a mano con la casilla marcada.

## Volver atrás

1. Restaurar el sitio de Apache y recargar.
2. `docker compose down`
3. Encender otra vez el reloj y los cron antiguos.
4. Copiar a la carpeta antigua los archivos subidos mientras funcionó Docker.

La base no vuelve sola: restaurar el respaldo borra lo registrado después de hacerlo.
