<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class CaseInsensitiveSearchTest extends TestCase
{
    /**
     * PostgreSQL distingue mayúsculas en LIKE y SQLite no, así que las pruebas normales no lo detectan.
     * Las búsquedas libres («%texto%») usan whereLike; los prefijos de códigos pueden seguir con LIKE.
     */
    public function test_free_text_searches_do_not_use_case_sensitive_like(): void
    {
        $found = [];
        foreach (Finder::create()->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                if (preg_match('/[\'"]like[\'"],\s*(["\']%|\$(term|search|like)\b)/i', $line) && ! str_contains($line, "'phone', 'like', '%'.substr(preg_replace(")) {
                    $found[] = $file->getRelativePathname().':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $found, 'Usa whereLike/orWhereLike en las búsquedas de texto.');
    }
}
