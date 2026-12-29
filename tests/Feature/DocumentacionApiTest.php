<?php

namespace Tests\Feature;

use Dedoc\Scramble\Generator;
use Tests\TestCase;

class DocumentacionApiTest extends TestCase
{
    public function test_la_documentacion_pide_token_y_muestra_el_body_del_proceso(): void
    {
        $doc = json_decode(json_encode(app(Generator::class)()), true);

        $this->assertSame('bearer', $doc['components']['securitySchemes']['http']['scheme'] ?? null);
        $this->assertNotEmpty($doc['security'] ?? null);
        $this->assertArrayHasKey('multipart/form-data', $doc['paths']['/proceso/store2']['post']['requestBody']['content']);
        $this->assertSame('alex_3849@hotmail.com', $doc['paths']['/login']['post']['requestBody']['content']['application/json']['schema']['properties']['email']['example'] ?? null);
    }
}
