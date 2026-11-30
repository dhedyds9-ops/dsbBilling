@props([
    'id' => 'quickActionModal',
    'maxWidth' => 'max-w-md',
])

<x-quick-action-modal :id="$id" :maxWidth="$maxWidth">
    {{ $slot }}

    @if(isset($utility))
        <x-slot:utility>
            {{ $utility }}
        </x-slot:utility>
    @endif

    @if(isset($destructive))
        <x-slot:destructive>
            {{ $destructive }}
        </x-slot:destructive>
    @endif

    @if(isset($footer))
        <x-slot:footer>
            {{ $footer }}
        </x-slot:footer>
    @endif
</x-quick-action-modal>
