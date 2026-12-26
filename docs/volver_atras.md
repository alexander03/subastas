# Volver atrás: de Docker a la instalación anterior

Deshace los pasos de [guia_servidor.md](guia_servidor.md). Requiere la carpeta anterior intacta y los respaldos del paso 2 de la guía.

## 1. Variables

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

## 2. Restaurar la instalación anterior

```bash
sudo cp ~/apache_subastas.conf.bak $SITIO && sudo systemctl reload apache2
cd $NUEVA && docker compose down
sudo rsync -a $NUEVA/storage/ $VIEJA/storage/
sudo rsync -a $NUEVA/public/media/ $VIEJA/public/media/
sudo supervisorctl start subastas-reloj
crontab -e                               # descomentar las líneas de este proyecto
```

Si el despliegue automático ya estaba activo, se apaga:

```bash
gh variable set DESPLIEGUE_ACTIVO -R alexander03/subastas --body false
```

## 3. Comprobar

```bash
curl -s https://develop.garzasoft.com/subastas-backend/public/api/instrucciones | head -c 200; echo
sudo supervisorctl status
crontab -l | grep -F "$VIEJA"
```

## La base de datos

No vuelve sola: conserva las migraciones aplicadas. Restaurar el respaldo del paso 2 de la guía **borra lo registrado después de hacerlo** (inscripciones, pujas y usuarios), por lo que solo se hace si es imprescindible.
