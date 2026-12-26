# Guía para pasar el servidor a Docker

Procedimiento para migrar la instalación actual a contenedores y activar el despliegue automático. La receta se ha probado en una PC, **todavía no en un servidor**, por lo que se debe aplicar primero en desarrollo.

## Condiciones previas

- [ ] Todos los cambios pendientes están integrados en `main` mediante PR.
- [ ] No hay validaciones desactivadas para pruebas.
- [ ] No hay ninguna subasta próxima.
- [ ] En el servidor no se ejecutan `migrate:fresh`, `migrate:refresh`, `db:seed` ni `docker/probar.sh`.

## 0. Variables

No hay que completar nada: se toman solas del `.env`. El bloque se pega **desde la carpeta actual del proyecto**, y se repite si se abre otra terminal.

```bash
export VIEJA=$(pwd)
export NUEVA=/opt/subastas-docker
valor() { grep "^$1=" $VIEJA/.env | cut -d= -f2- | tr -d "\"'\r"; }
export BASE=$(valor DB_DATABASE)
export USUARIO=$(valor DB_USERNAME)
export SITIO=$(grep -rl subastas /etc/apache2/sites-enabled/ | head -1)
echo "carpeta=$VIEJA base=$BASE usuario=$USUARIO sitio=$SITIO"
```

**Si algún valor sale vacío, detenerse y consultar.** Si el vacío es `sitio`, `sudo apache2ctl -S` lista los sitios; se elige el del dominio y se define con `export SITIO=/etc/apache2/sites-enabled/ARCHIVO`.

## 1. Revisar (solo consulta)

```bash
cd $VIEJA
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
cd $VIEJA
mysqldump -u $USUARIO -p --single-transaction $BASE > ~/subastas_$(date +%F_%H%M).sql
sudo tar czf ~/subastas_archivos_$(date +%F).tar.gz .env storage public/media
sudo cp $SITIO ~/apache_subastas.conf.bak
ls -lh ~/subastas_* ~/apache_subastas.conf.bak
```

## 3. Preparar una carpeta nueva

La instalación actual no se modifica, para poder volver atrás.

```bash
# Docker (solo si falta)
sudo apt update && sudo apt install -y docker.io docker-compose-v2
sudo usermod -aG docker $USER && newgrp docker   # newgrp abre otra terminal: definir otra vez las variables

# Código y archivos
sudo mkdir -p $NUEVA && sudo chown $USER: $NUEVA
git clone https://github.com/alexander03/subastas.git $NUEVA
cp $VIEJA/.env $NUEVA/.env
sudo rsync -a $VIEJA/storage/ $NUEVA/storage/
sudo rsync -a $VIEJA/public/media/ $NUEVA/public/media/
cd $NUEVA && sudo chown -R 33:33 storage public/media
```

## 4. MySQL

El contenedor se conecta por red, por lo que MySQL debe aceptar esa conexión. **El MySQL es compartido: reiniciarlo afecta a los demás proyectos.** Requiere MySQL 8.0.13 o superior.

```bash
ip -4 addr show docker0                      # normalmente 172.17.0.1
grep -rn "bind-address" /etc/mysql/          # valor actual
sudo cp /etc/mysql/mysql.conf.d/mysqld.cnf ~/mysqld.cnf.bak
sudo sed -i 's/^bind-address.*/bind-address = 127.0.0.1,172.17.0.1/' /etc/mysql/mysql.conf.d/mysqld.cnf
sudo systemctl restart mysql && sudo ss -ltnp | grep 3306
```

Usuario para las redes de Docker, con la misma clave del `.env`:

```bash
sudo mysql -e "CREATE USER '$USUARIO'@'172.%' IDENTIFIED BY '$(valor DB_PASSWORD)';
GRANT ALL PRIVILEGES ON \`$BASE\`.* TO '$USUARIO'@'172.%';"
```

El puerto 3306 no debe quedar abierto a internet. Con `ufw` activo:

```bash
sudo ufw allow from 172.16.0.0/12 to any port 3306
```

## 5. Probar la app sin encender el reloj

```bash
cd $NUEVA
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
cd $NUEVA
docker compose run --rm app php artisan migrate --force
```

## 7. Cambiar Apache

```bash
sudo a2enmod proxy proxy_http headers
sudo nano $SITIO
```

Dentro del `<VirtualHost>`:

```apache
ProxyPass        /subastas-backend/public/ http://127.0.0.1:8090/
ProxyPassReverse /subastas-backend/public/ http://127.0.0.1:8090/
```

```bash
sudo apache2ctl configtest && sudo systemctl reload apache2
curl -s https://develop.garzasoft.com/subastas-backend/public/api/instrucciones | head -c 200; echo
```

`manual_url` debe conservar `/subastas-backend/public`, las imágenes deben cargar y el login debe funcionar. **Si el prefijo se pierde, volver atrás y reportarlo:** falta ajustar el código.

Copiar de nuevo los archivos, por si se subieron mientras tanto:

```bash
sudo rsync -a $VIEJA/storage/ $NUEVA/storage/
sudo rsync -a $VIEJA/public/media/ $NUEVA/public/media/
cd $NUEVA && sudo chown -R 33:33 storage public/media
```

## 8. Encender reloj y cron

Primero se debe **apagar** el contador antiguo y el `schedule:run` **de este proyecto**.

**El crontab es compartido con los demás proyectos.** Solo se comentan las líneas cuya ruta sea la de este (`$VIEJA`); las demás no se tocan y nunca se usa `crontab -r`.

```bash
crontab -l > ~/crontab.bak               # copia de todo el crontab
crontab -l | grep -F "$VIEJA"            # las líneas de este proyecto
sudo crontab -l | grep -F "$VIEJA"       # por si están en el de root
```

```bash
sudo supervisorctl stop subastas-reloj   # nombre según `supervisorctl status`
sudo supervisorctl status
crontab -e                               # comentar solo las líneas de este proyecto
```

Para que supervisor no lo levante al reiniciar, se comenta también su archivo en `/etc/supervisor/conf.d/` y se ejecuta `sudo supervisorctl reread && sudo supervisorctl update`.

El reloj inicia las electrónicas que estén en horario y cierra las que quedaron en `E`. Se revisan antes:

```bash
sudo mysql $BASE -e "SELECT id, proceso_id, bid_id FROM biens WHERE situacion='E' AND deleted_at IS NULL;"
```

```bash
cd $NUEVA
docker compose up -d
docker compose ps
docker compose logs reloj cron --tail 20
```

## 9. Despliegue automático

Llave solo para despliegues, en el servidor:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/despliegue -N "" -C despliegue
cat ~/.ssh/despliegue.pub >> ~/.ssh/authorized_keys
```

En una PC con `gh` y permisos sobre el repositorio, con la llave privada copiada como `despliegue`:

```bash
gh secret set SSH_HOST -R alexander03/subastas        # pide el valor
gh secret set SSH_USER -R alexander03/subastas
gh secret set SSH_KEY  -R alexander03/subastas < despliegue
gh variable set CARPETA -R alexander03/subastas --body /opt/subastas-docker
gh variable set DESPLIEGUE_ACTIVO -R alexander03/subastas --body true
rm despliegue
```

El servidor debe poder hacer `git pull` sin solicitar clave. Desde entonces, cada merge a `main` despliega, sin correr pruebas (los cambios solo de documentación no despliegan). Las migraciones solo se ejecutan al lanzar **Desplegar** a mano con la casilla marcada:

```bash
gh workflow run desplegar.yml -R alexander03/subastas -f migrar=true
```

## Volver atrás

```bash
sudo cp ~/apache_subastas.conf.bak $SITIO && sudo systemctl reload apache2
cd $NUEVA && docker compose down
sudo rsync -a $NUEVA/storage/ $VIEJA/storage/
sudo rsync -a $NUEVA/public/media/ $VIEJA/public/media/
sudo supervisorctl start subastas-reloj
crontab -e                               # descomentar las líneas de este proyecto
```

Si el despliegue automático ya estaba activo: `gh variable set DESPLIEGUE_ACTIVO -R alexander03/subastas --body false`.

La base no vuelve sola: restaurar el respaldo borra lo registrado después de hacerlo.
