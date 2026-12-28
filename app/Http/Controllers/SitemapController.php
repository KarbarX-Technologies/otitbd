<?php

namespace App\Http\Controllers;

use App\Models\Memorial;
use App\Support\NotableSection;
use App\Support\PublicPages;
use Illuminate\Http\Response;
use XMLWriter;

final class SitemapController
{
    // Two language URLs per page. Keep memory bounded well below the 50,000 URL limit.
    private const PER_FILE = 10000;

    public function __invoke(?int $part = null): Response
    {
        $pages = Memorial::query()->publiclyListed();
        $files = max(1, (int) ceil($pages->count() / self::PER_FILE));
        abort_if($part !== null && ($part < 1 || $part > $files), 404);

        $index = $files > 1 && $part === null;
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, $index ? 'sitemapindex' : 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        if ($index) {
            for ($i = 1; $i <= $files; $i++) {
                $xml->startElement('sitemap');
                $xml->writeElement('loc', route('sitemap.part', $i));
                $xml->endElement();
            }
        } else {
            if ($part === null || $part === 1) {
                foreach (PublicPages::DESCRIPTIONS as $route => $description) {
                    if (! config('features.family_tree') && in_array($route, ['guide.tree', 'guide.guests'], true)) {
                        continue;
                    }
                    if ($route !== 'notable.index' || NotableSection::enabled()) {
                        $this->add($xml, route($route));
                    }
                }
            }
            $slugs = $pages->orderBy('id')->forPage($part ?? 1, self::PER_FILE)->pluck('slug');
            foreach ($slugs as $slug) {
                $this->add($xml, route('memorials.show', $slug));
            }
        }
        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function add(XMLWriter $xml, string $url): void
    {
        foreach (PublicPages::languages($url) as $location) {
            $xml->startElement('url');
            $xml->writeElement('loc', $location);
            $xml->endElement();
        }
    }
}
