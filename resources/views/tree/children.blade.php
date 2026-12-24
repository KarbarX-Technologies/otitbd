<x-layouts.app :title="__('tree.children')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="w-full max-w-130 min-w-0">
            <livewire:children-editor :memorial="$tree->page" :parent="$parent" :link-key="$linkKey" />
        </div>
    </div>
</x-layouts.app>
