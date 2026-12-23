<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Arr;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class MobileOpenApiDocumentTest extends TestCase
{
    /** Una coma sin comillas dentro de { } crea claves sin valor y rompe el generador de la app. */
    public function test_document_has_no_empty_keys_nor_broken_references(): void
    {
        $document = Yaml::parseFile(base_path('docs/api/mobile-v1.openapi.yaml'));
        $empty = $missing = [];
        $walk = function (array $node, string $path) use (&$walk, &$empty, &$missing, $document): void {
            foreach ($node as $key => $value) {
                if ($value === null && is_string($key)) {
                    $empty[] = $path.' > '.$key;
                }
                if ($key === '$ref' && ! Arr::has($document, str_replace('/', '.', substr($value, 2)))) {
                    $missing[] = $value;
                }
                if (is_array($value)) {
                    $walk($value, $path.' > '.$key);
                }
            }
        };
        $walk($document, 'openapi');
        $this->assertSame([], $empty);
        $this->assertSame([], $missing);
    }
}
