<?php

namespace App\Http\Controllers;

use App\Models\MoodboardCatalogItem;
use App\Models\MoodboardStudio;
use App\Models\MoodboardVisual;
use App\Models\Project;
use App\Support\ActiveOrganization;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class MoodboardStudioController extends Controller
{
    public function visual(MoodboardVisual $visual): Response
    {
        $this->authorizeStudio($visual->studio);
        abort_unless($visual->status === 'ready', 404);

        return $this->image($visual->image_path);
    }

    public function item(MoodboardCatalogItem $item): Response
    {
        abort_unless(MoodboardStudio::allowsAccess()
            && (int) $item->organization_id === app(ActiveOrganization::class)->organization?->id, 404);

        return $this->image($item->image_path);
    }

    public function proposal(MoodboardStudio $studio): Response
    {
        $this->authorizeStudio($studio);
        $owner = $studio->owner();
        $name = $owner instanceof Project ? $owner->name : $owner->couple_name;
        $files = Storage::disk('local');
        $visuals = $studio->visuals()->where('status', 'ready')->whereNotNull('approved_at')->whereNotNull('image_path')
            ->orderBy('approved_at')->orderBy('id')->get()->map(function (MoodboardVisual $visual) use ($files): array {
                abort_unless($files->exists($visual->image_path), 404, 'Una delle immagini selezionate non è disponibile.');

                return [
                    'title' => $visual->title,
                    'image' => 'data:image/jpeg;base64,'.base64_encode($files->get($visual->image_path)),
                    'palette' => $visual->input['brief']['palette'] ?? [],
                ];
            });
        abort_if($visuals->isEmpty(), 404);

        return $owner->materialLanguage()->run(fn () => Pdf::loadView('pdf.moodboard-studio', [
            'name' => $name,
            'visuals' => $visuals,
            'venue' => $studio->brief['fields']['venue'] ?? null,
        ])->setPaper('a4', 'landscape')->download('proposta-visiva.pdf'));
    }

    private function authorizeStudio(?MoodboardStudio $studio): void
    {
        $owner = $studio?->owner();
        abort_unless($owner && MoodboardStudio::allowsAccess($owner)
            && (int) $studio->organization_id === (int) $owner->organization_id, 404);
    }

    private function image(?string $path): Response
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, 'visual.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
