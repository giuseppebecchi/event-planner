<?php

namespace App\Providers;

use App\Http\Middleware\SetActiveOrganization;
use App\Support\ActiveOrganization;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Contracts\Http\Kernel;
use function Livewire\on;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use App\Models\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ActiveOrganization::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([Field::class, Entry::class, Column::class, BaseFilter::class, Action::class] as $component) {
            $component::configureUsing(static fn ($instance) => $instance->translateLabel());
        }

        $appUrl = config('app.url');

        if (is_string($appUrl) && str_starts_with($appUrl, 'https://')) {
            URL::forceRootUrl($appUrl);
            URL::forceScheme('https');
        }

        $this->app->make(Kernel::class)->addToMiddlewarePriorityBefore(SubstituteBindings::class, SetActiveOrganization::class);

        on('dehydrate', function ($component, $context): void {
            if (request()->hasSession() && ($organization = app(ActiveOrganization::class)->organization)) {
                $context->addMemo('aurily_organization', $organization->id);
                $context->addMemo('aurily_revision', request()->session()->get(ActiveOrganization::SESSION_KEY.'.revision'));
            }
        });
        on('snapshot-verified', function (array $snapshot): void {
            $id = $snapshot['memo']['aurily_organization'] ?? null;
            if ($id === null || ! request()->hasSession()) {
                return;
            }

            $user = request()->user();
            $context = app(ActiveOrganization::class);
            abort_unless($user && (int) $id === $context->resolve(request(), $user)->id
                && ($snapshot['memo']['aurily_revision'] ?? null) === request()->session()->get(ActiveOrganization::SESSION_KEY.'.revision'), 419);
        });

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
}
