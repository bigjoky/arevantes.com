<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicSiteAppearanceTest extends TestCase
{
    use RefreshDatabase;

    /** El tema va en el HTML para que la web no aparezca un instante en claro. */
    #[DataProvider('publicPages')]
    public function test_public_pages_apply_the_saved_theme_before_loading(string $path): void
    {
        $this->withUnencryptedCookie('appearance', 'dark')->get($path)->assertOk()
            ->assertSee('class="dark"', false);
        $this->withUnencryptedCookie('appearance', 'light')->get($path)->assertOk()
            ->assertDontSee('class="dark"', false)->assertSee("const appearance = 'light'", false);
    }

    public static function publicPages(): array
    {
        return [['/'], ['/servicios'], ['/contacto'], ['/privacidad']];
    }
}
