#!/bin/sh
# Copia la base de desarrollo (ya migrada) a <base>_test, que usan los tests.
set -e
cd "$(dirname "$0")/.."
valor() { grep "^$1=" .env | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
base=$(valor DB_DATABASE)
export MYSQL_PWD="$(valor DB_PASSWORD)"
conexion="-h$(valor DB_HOST) -P$(valor DB_PORT) -u$(valor DB_USERNAME)"
mysql $conexion -e "drop database if exists ${base}_test; create database ${base}_test"
mysqldump $conexion --single-transaction "$base" | mysql $conexion "${base}_test"
echo "Lista: ${base}_test"
