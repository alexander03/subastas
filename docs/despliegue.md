# Despliegue

1. `composer install --no-dev`
2. `php artisan migrate` (sin ella no hay administradores y el registro falla; retira al tipo de registro sus accesos de gestión).
3. Variables en `.env`: `APP_NAME`, `APP_URL`, `MAIL_*`, `CONTACT_MAIL_TO` y, si hace falta, `SUBASTA_*` (ver `config/subasta.php`).
4. `php artisan config:cache` después de cambiar el `.env`.
5. Cron para los avisos diarios: `* * * * * php /ruta/artisan schedule:run`
6. Contadores de subasta, con supervisor (antes, quitar cualquier cron que ya ejecute `proceso:contador`, o descontarán el doble):

```ini
[program:subastas-reloj]
command=php /ruta/artisan proceso:reloj
autostart=true
autorestart=true
numprocs=1
```

7. Probar un envío con el SMTP real.

## Tests

`sh tests/crear_base_test.sh` y luego `./vendor/bin/phpunit`.
