<x-filament-widgets::widget>
    <x-filament::section>
        <p>Você ainda não participa de nenhum projeto. Explore os projetos disponíveis ou aguarde um convite do administrador.</p>
        <div class="mt-4 flex flex-wrap gap-3">
            <x-filament::button tag="a" :href="\App\Filament\Pages\ExploreProjects::getUrl()">Explorar projetos</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\MyProjectRequests::getUrl()">Minhas solicitações</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\Projects\ProjectResource::getUrl()">Meus projetos</x-filament::button>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
