<?php

namespace App\Support;

use App\Models\OperationalDocument;
use App\Models\OperationalDocumentSnapshot;
use Illuminate\Support\Facades\URL;

class SubscriptionDocuments
{
    private const SLUGS = [
        'aurily-contratto-abbonamento',
        'aurily-condizioni-abbonamento',
        'aurily-informativa-privacy',
        'aurily-accordo-trattamento-dati',
    ];

    public function links(Language $language): array
    {
        $documents = OperationalDocument::query()->where('language', $language->value)
            ->whereIn('slug', self::SLUGS)->get()->keyBy('slug');

        return array_map(function (string $slug) use ($documents): array {
            $document = $documents->get($slug) ?? throw new \RuntimeException("Missing subscription document {$slug}.");
            $data = $document->only(['slug', 'language', 'title', 'version', 'content']);
            $snapshot = OperationalDocumentSnapshot::firstOrCreate([
                'fingerprint' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)),
            ], $data);

            return ['title' => $snapshot->title, 'url' => URL::signedRoute('subscription-document.pdf', ['snapshot' => $snapshot])];
        }, self::SLUGS);
    }
}
