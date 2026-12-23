<x-layouts.app :title="__('family.title')" :noindex="true" mood="still">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <livewire:family-manager :memorial="$memorial" />
        </div>
    </div>
</x-layouts.app>
