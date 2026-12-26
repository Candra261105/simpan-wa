<?php

namespace Tests\Feature;

use App\Services\TemplateService;
use Tests\TestCase;

class TemplateServiceTest extends TestCase
{
    public function test_render_replaces_variables(): void
    {
        $service = app(TemplateService::class);

        $rendered = $service->render(
            'Halo {{nama}}, data {{ wilayah }} tersedia.',
            ['nama' => 'Budi', 'wilayah' => 'Bangka']
        );

        $this->assertSame('Halo Budi, data Bangka tersedia.', $rendered);
    }

    public function test_render_leaves_unknown_variables_untouched(): void
    {
        $service = app(TemplateService::class);

        $rendered = $service->render('Halo {{nama}} dari {{wilayah}}', ['nama' => 'Budi']);

        $this->assertSame('Halo Budi dari {{wilayah}}', $rendered);
    }

    public function test_extract_variables_returns_unique_names(): void
    {
        $service = app(TemplateService::class);

        $this->assertSame(
            ['nama', 'wilayah'],
            $service->extractVariables('Halo {{nama}} di {{ wilayah }} — {{nama}}')
        );
    }
}
