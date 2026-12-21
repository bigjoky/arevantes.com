<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Store\StoreSetting;
use App\Services\Store\StoreCatalog;
use App\Services\Store\Storefront;
use Illuminate\Http\Response;

/** Mapa del sitio de la tienda: catálogo, fichas publicadas y textos legales. */
class SitemapController extends Controller
{
    public function __invoke(StoreCatalog $catalog, Storefront $storefront): Response
    {
        $body = collect(self::urls($catalog, $storefront))->map(fn (array $url) => '<url><loc>'.htmlspecialchars($url['loc'], ENT_XML1).'</loc>'
            .($url['lastmod'] ? '<lastmod>'.$url['lastmod'].'</lastmod>' : '').'</url>')->implode("\n");

        return response("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n".$body."\n</urlset>\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Direcciones públicas de la tienda. El mapa de la web principal las incluye
     * cuando la tienda va en el mismo dominio.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    public static function urls(StoreCatalog $catalog, Storefront $storefront): array
    {
        $settings = StoreSetting::read();
        $urls = [['loc' => $storefront->url(), 'lastmod' => null]];
        $catalog->visible()->orderBy('lunar_product_id')->get(['lunar_product_id', 'updated_at'])
            ->each(function ($link) use (&$urls, $storefront): void {
                $urls[] = ['loc' => $storefront->url('productos/'.$link->lunar_product_id), 'lastmod' => $link->updated_at?->toDateString()];
            });
        if ($settings->hasTerms()) {
            $urls[] = ['loc' => $storefront->url('condiciones'), 'lastmod' => $settings->terms_updated_at?->toDateString()];
        }
        if ($settings->hasWithdrawal()) {
            $urls[] = ['loc' => $storefront->url('desistimiento'), 'lastmod' => $settings->withdrawal_updated_at?->toDateString()];
        }

        return $urls;
    }
}
