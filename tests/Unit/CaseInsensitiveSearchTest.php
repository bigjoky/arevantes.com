<?php

namespace Tests\Unit;

use App\Support\SearchText;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class CaseInsensitiveSearchTest extends TestCase
{
    public function test_text_is_folded_without_case_or_accents(): void
    {
        $this->assertSame('instalaciones nunez cordoba', SearchText::fold('Instalaciones NÚÑEZ Córdoba'));
        $this->assertNull(SearchText::fold(null));
        $this->assertTrue(SearchText::contains('Módulo fotovoltaico', 'MODULO'));
        $this->assertSame('%50!%!_a!!%', SearchText::pattern('50%_Á!'));
    }

    /**
     * PostgreSQL distingue mayúsculas y tildes en LIKE y las pruebas normales, en SQLite, no lo detectan.
     * Las búsquedas escritas por personas usan whereSearch; los prefijos de códigos pueden seguir con LIKE.
     */
    public function test_free_text_searches_use_where_search(): void
    {
        $found = [];
        foreach (Finder::create()->files()->in(dirname(__DIR__, 2).'/app')->name('*.php')->notName('SearchText.php') as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                $freeText = preg_match('/[\'"]like[\'"],\s*(["\']%|\$(term|search|like)\b)|hereLike\(|\blike \?/i', $line);
                // Teléfono: solo compara dígitos. Avisos: texto interno.
                $allowed = str_contains($line, "'%'.substr(preg_replace(") || str_contains($line, "'%'.substr(json_encode(");
                if ($freeText && ! $allowed) {
                    $found[] = $file->getRelativePathname().':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $found, 'Usa whereSearch/orWhereSearch en las búsquedas de texto.');
    }
}
