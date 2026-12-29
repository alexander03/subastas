<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // Scramble: autenticacion Bearer (Sanctum) para la documentacion de la API.
        // Solo admite una extension: otra llamada reemplazaria a esta
        Scramble::extendOpenApi(function (OpenApi $openApi) {
            $openApi->secure(SecurityScheme::http('bearer'));

            // Ejemplo del login
            foreach ($openApi->paths as $path) {
                if (trim($path->path, '/') !== 'login' || !isset($path->operations['post'])) {
                    continue;
                }

                $body = new ObjectType();
                $body->addProperty('email', (new StringType())->format('email')->example('alex_3849@hotmail.com'));
                $body->addProperty('password', new StringType());
                $body->setRequired(['email', 'password']);

                $path->operations['post']->requestBodyObject = RequestBodyObject::make()
                    ->setContent('application/json', Schema::fromType($body));
            }

            // El proceso con sus bienes y etapas se envía como multipart, con un texto JSON en "data"
            foreach ($openApi->paths as $path) {
                $ruta = trim($path->path, '/');
                if (!in_array($ruta, ['proceso/store2', 'proceso/update2'], true) || !isset($path->operations['post'])) {
                    continue;
                }

                $body = new ObjectType();
                $data = (new StringType())->setDescription('JSON como texto: {"process": {...}, "products": [{"id", "garantia"}], "stages": [{"tipo", "fechainicio", "fechafin", "situacion"}]}');
                $body->addProperty('data', $data);
                $body->addProperty('image', (new StringType())->format('binary'));
                $body->addProperty('bases', (new StringType())->format('binary'));
                $body->setRequired(['data']);
                if ($ruta === 'proceso/update2') {
                    $body->addProperty('id', new IntegerType());
                    $body->setRequired(['id', 'data']);
                }

                $path->operations['post']->requestBodyObject = RequestBodyObject::make()
                    ->setContent('multipart/form-data', Schema::fromType($body));
            }
        });

        // Scramble: quien puede ver /docs/api fuera del entorno local
        Gate::define('viewApiDocs', function ($user = null) {
            return true;
        });
    }
}
