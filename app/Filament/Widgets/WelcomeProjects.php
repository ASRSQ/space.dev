<?php

namespace App\Filament\Widgets;

use App\Models\Project;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Schema;

class WelcomeProjects extends Widget
{
    protected string $view = 'filament.widgets.welcome-projects';
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->status === 'active' && Schema::hasTable('projects')
            && ! Project::query()->visibleTo(auth()->user())->exists();
    }
}
