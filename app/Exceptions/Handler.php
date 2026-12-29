<?php

namespace App\Exceptions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    // La API responde los errores en JSON aunque el cliente no envíe "Accept"
    public function render($request, Throwable $e)
    {
        if ($request->is('api/*')) {
            $request->headers->set('Accept', 'application/json');
        }

        return parent::render($request, $e);
    }

    // Nunca se devuelve la clase, el archivo ni la traza, aunque APP_DEBUG esté activo:
    // el detalle de los errores queda en el log
    protected function convertExceptionToArray(Throwable $e)
    {
        return ['status' => false, 'message' => $this->mensaje($e)];
    }

    private function mensaje(Throwable $e): string
    {
        if (!$this->isHttpException($e)) {
            return 'Ocurrió un error en el servidor. Inténtelo de nuevo.';
        }

        // Estos traen un mensaje del framework, en inglés y con nombres internos
        if ($e->getPrevious() instanceof ModelNotFoundException) {
            return 'El registro solicitado no existe.';
        }
        $porCodigo = [
            405 => 'Método no permitido para esta ruta.',
            413 => 'El archivo o los datos enviados son demasiado grandes.',
            429 => 'Demasiados intentos. Espere un momento y vuelva a intentar.',
        ];
        if (isset($porCodigo[$e->getStatusCode()])) {
            return $porCodigo[$e->getStatusCode()];
        }

        // El resto es el texto de abort(); si no tiene, o es el del framework, uno propio
        if (!in_array($e->getMessage(), ['', 'This action is unauthorized.'], true)) {
            return $e->getMessage();
        }

        return [
            403 => 'No tiene permiso para realizar esta acción.',
            404 => 'La ruta solicitada no existe.',
        ][$e->getStatusCode()] ?? 'No se pudo completar la solicitud.';
    }

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
