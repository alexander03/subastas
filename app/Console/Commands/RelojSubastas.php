<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Descuenta un segundo a las subastas en curso, cada segundo. Para dejarlo
 * corriendo con supervisor. No usar a la vez que otro cron de los contadores.
 */
class RelojSubastas extends Command
{
    protected $signature = 'proceso:reloj {--segundos=0 : Cuántos segundos correr (0: sin límite)}';

    protected $description = 'Ejecuta los contadores de subasta cada segundo';

    public function handle()
    {
        $limite = (int) $this->option('segundos');
        for ($n = 0; $limite === 0 || $n < $limite; $n++) {
            $inicio = microtime(true);
            try {
                $this->call('proceso:contador');
                $this->call('proceso:contadormanual');
            } catch (\Throwable $e) {
                report($e);
            }
            usleep((int) max(0, (1 - (microtime(true) - $inicio)) * 1000000));
        }

        return Command::SUCCESS;
    }
}
