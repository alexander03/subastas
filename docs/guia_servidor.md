# Guía para pasar el servidor a Docker

Para Alex. Esta receta se probó en una PC, **todavía no en un servidor**. Hazlo primero en desarrollo.

## Antes de empezar

- [ ] Sube lo tuyo por PR (haz `git pull` antes: `main` cambió).
- [ ] La validación que comentaste para las pruebas no debe llegar a producción.
- [ ] No lo hagas cerca de una subasta.
- [ ] Nunca en el servidor: `migrate:fresh`, `migrate:refresh`, `db:seed` ni `docker/probar.sh`.

## 1. Revisar (solo consulta)

En la carpeta actual del proyecto:

```bash
pwd; git status -sb; git log --oneline -1
docker --version; docker compose version
mysql --version
sudo ss -ltnp | grep -E ':(80|443|3306|8090)\b'
grep -rn "subastas" /etc/apache2/sites-enabled/
crontab -l; sudo supervisorctl status
php artisan migrate:status | tail -8
```

Si `git status` muestra cambios hechos a mano en el servidor, guárdalos antes de seguir.

## 2. Respaldar

```bash
mysqldump -u USUARIO -p --single-transaction BASE > ~/subastas_$(date +%F_%H%M).sql
tar czf ~/subastas_archivos_$(date +%F).tar.gz .env storage public/media
```

## 3. Preparar una carpeta nueva

La instalación actual no se toca: así se puede volver atrás.

1. Instala Docker si falta y agrega tu usuario de despliegue al grupo `docker`.
2. Clona `main` en una carpeta nueva.
3. Copia ahí `.env`, `storage/` y `public/media/` de la carpeta actual.
4. `sudo chown -R 33:33 storage public/media`

## 4. MySQL

El contenedor entra por red, así que MySQL debe aceptarlo. **El MySQL es compartido: reiniciarlo afecta a los demás proyectos.**

- En su configuración: `bind-address = 127.0.0.1,172.17.0.1` (MySQL 8.0.13 o superior; confirma la IP con `ip addr show docker0`).
- Usuario para las redes de Docker:

```sql
CREATE USER 'USUARIO'@'172.%' IDENTIFIED BY 'CLAVE';
GRANT ALL PRIVILEGES ON BASE.* TO 'USUARIO'@'172.%';
```

- El puerto 3306 no debe quedar abierto a internet. Si hay firewall, permite solo las redes de Docker.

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
- **quita al tipo de registro (normalmente el 2) sus accesos de gestión.** Revisa que nadie del personal sea de ese tipo.

```bash
docker compose run --rm app php artisan migrate --force
```

## 7. Cambiar Apache

Guarda una copia del sitio actual. Luego `sudo a2enmod proxy proxy_http headers` y:

```apache
ProxyPass        /subastas-backend/public/ http://127.0.0.1:8090/
ProxyPassReverse /subastas-backend/public/ http://127.0.0.1:8090/
```

`sudo apache2ctl configtest && sudo systemctl reload apache2`

Comprueba que `manual_url` en `/api/instrucciones` conserve `/subastas-backend/public`, que las imágenes carguen y que el login funcione. **Si el prefijo se pierde, vuelve atrás y avisa:** falta ajustar el código.

Vuelve a copiar `storage/` y `public/media/` por si se subió algo mientras tanto.

## 8. Encender reloj y cron

Primero **apaga** el `proceso:reloj` / `proceso:contador` antiguo (supervisor y cron) y el `schedule:run`.

El reloj inicia las electrónicas que estén en horario y cierra las que quedaron en `E`. Revísalas antes:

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

El servidor debe poder hacer `git pull` sin pedir clave. Desde entonces, cada merge a `main` corre las pruebas y despliega. Las migraciones solo corren si lanzas **Desplegar** a mano y marcas la casilla.

## Volver atrás

1. Restaurar el sitio de Apache y recargar.
2. `docker compose down`
3. Encender otra vez el reloj y los cron antiguos.
4. Copiar a la carpeta antigua los archivos subidos mientras funcionó Docker.

La base no vuelve sola: restaurar el respaldo borra lo registrado después de hacerlo.
