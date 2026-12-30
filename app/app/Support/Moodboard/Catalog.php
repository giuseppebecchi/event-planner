<?php

namespace App\Support\Moodboard;

use App\Models\MoodboardCatalogItem;
use Illuminate\Support\Collection;

class Catalog
{
    public const PRELUDIO_PDF = 'https://static.preludionoleggio.it/pdf/Catalogo-Preludio-Noleggio-Web.pdf';

    private const STARTER = [
        'chair' => [
            ['Crossback in rovere', '#9c7250', 'Legno di rovere, schienale incrociato e seduta naturale.'],
            ['Chiavarina bianca', '#e9e3d6', 'Sedia bianca con schienale a listelli.', 'sedie/sedia-chiavarina-bianca.html'],
            ['Wishbone in frassino', '#ad8962', 'Schienale a Y e seduta in corda intrecciata.'],
            ['Medaglione imbottita', '#b9a593', 'Schienale ovale e imbottitura color avorio.'],
            ['Ghost trasparente', '#ced3cf', 'Seduta e schienale trasparenti con profilo classico.'],
        ],
        'linen' => [
            ['Lino naturale', '#d2c2a8', 'Puro lino naturale, finitura opaca.', 'tovagliato/tovaglia-puro-lino-naturale.html'],
            ['Lino giada', '#889580', 'Tovaglia in lino color giada.', 'tovagliato/tovaglia-lino-giada.html'],
            ['Lino bianco', '#eee9dd', 'Tovaglia in puro lino bianco.', 'tovagliato/tovaglia-puro-lino-bianco.html'],
            ['Lino tortora', '#a79283', 'Tovaglia in lino color tortora.', 'tovagliato/tovaglia-lino-tortora.html'],
            ['Lino polvere', '#a0acb2', 'Tovaglia in lino color polvere.', 'tovagliato/tovaglia-lino-polvere.html'],
        ],
        'cutlery' => [
            ['Oro satinato', '#b89960', 'Posate slanciate con finitura oro spazzolato.'],
            ['Argento lucido', '#b7bec2', 'Posate classiche in acciaio lucidato a specchio.'],
            ['Nero opaco', '#4b4c48', 'Posate essenziali, finitura nero opaco.'],
            ['Rame spazzolato', '#ad745d', 'Posate calde con finitura rame satinato.'],
        ],
        'plate' => [
            ['Porcellana avorio', '#ede1ce', 'Porcellana avorio con bordo sottile.'],
            ['Ceramica artigianale', '#bda68b', 'Ceramica opaca con bordo irregolare.'],
        ],
        'glass' => [
            ['Cristallo inciso', '#bccbc4', 'Calici a stelo lungo, cristallo inciso.'],
            ['Vetro ambrato', '#c6935b', 'Bicchieri con vetro ambrato e motivo scanalato.'],
        ],
        'decor' => [
            ['Candele avorio', '#eee2bc', 'Candele avorio di altezze diverse in portacandele in vetro.'],
            ['Centrotavola di ulivo', '#777f5a', 'Rami di ulivo e fiori bianchi bassi lungo il tavolo.'],
        ],
    ];

    public static function items(int $organizationId): Collection
    {
        $items = collect();
        foreach (self::STARTER as $category => $entries) {
            foreach ($entries as $index => [$name, $color, $description]) {
                $source = $entries[$index][3] ?? null;
                $key = "starter-{$category}-{$index}";
                $items->put($key, [
                    'key' => $key, 'category' => $category, 'name' => $name, 'color' => $color,
                    'description' => $description, 'supplier' => $source ? 'Preludio' : null,
                    'code' => null, 'image_path' => null,
                    'source_url' => $source ? 'https://preludionoleggio.com/it/catalogo/tavola-e-sala/'.$source : null,
                ]);
            }
        }

        foreach (MoodboardCatalogItem::where('organization_id', $organizationId)->orderBy('name')->get() as $item) {
            $key = 'item-'.$item->id;
            $items->put($key, ['key' => $key, ...$item->only([
                'id', 'category', 'name', 'color', 'description', 'supplier', 'code', 'image_path', 'source_url',
            ])]);
        }

        return $items->sortBy(fn (array $item): bool => blank($item['image_path']));
    }
}
