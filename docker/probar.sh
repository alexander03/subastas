#!/bin/sh
# Prepara la base de pruebas y corre phpunit dentro de Docker.
set -e
cd "$(dirname "$0")/.."
[ -f .env ] || cp .env.example .env
export UID_LOCAL="$(id -u)" GID_LOCAL="$(id -g)"
# Entorno aparte y puerto libre: no choca con el de desarrollo, y se borra al terminar
export APP_PORT=0
dc="docker compose -p subastas-pruebas -f docker-compose.dev.yml"
trap '$dc down -v >/dev/null 2>&1' EXIT
# En GitHub la imagen ya viene construida (CONSTRUIR=--no-build)
$dc up -d ${CONSTRUIR:---build} --wait app
# .env sin clave (instalación nueva): se usa una temporal solo para las pruebas
clave="base64:$(head -c 32 /dev/urandom | base64)"
ejecutar="$dc exec -T -u $UID_LOCAL:$GID_LOCAL -e DB_DATABASE=db_subastas_test"
grep -q '^APP_KEY=.' .env && clave="$(grep '^APP_KEY=' .env | cut -d= -f2-)"
# migrate:fresh borra las tablas de ubigeo, que no vienen de migraciones: se vuelven a cargar
$ejecutar -e APP_KEY="$clave" app php artisan migrate:fresh --force
$dc exec -T db sh -c 'mysql -psecret db_subastas_test < /ubigeo.sql'
$ejecutar -e APP_KEY="$clave" app php artisan db:seed --class=TestSeeder --force
$ejecutar -e APP_KEY="$clave" app vendor/bin/phpunit
