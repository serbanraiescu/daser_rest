<x-filament-panels::page>
    <div x-data="{ token: '', name: '' }"
         x-on:service-gpt-key-issued.window="token = $event.detail.token; name = $event.detail.name"
         x-on:service-gpt-key-cleared.window="token = ''"
         class="space-y-6">
        <template x-if="token">
            <x-filament::section heading="Copiază cheia acum">
                <div class="space-y-3">
                    <label class="block text-sm font-medium">Cheie de acces pentru <span x-text="name"></span>
                        <input readonly x-bind:value="token" x-on:focus="$el.select()"
                               class="mt-1 block w-full rounded-md border-gray-300 font-mono text-sm dark:bg-gray-900" />
                    </label>
                    <p class="text-sm">Introdu valoarea în autentificarea Bearer a GPT-ului privat. Cheia este afișată o singură dată.</p>
                    <x-filament::button type="button" size="sm" color="gray" x-on:click="token = ''">Am copiat cheia</x-filament::button>
                </div>
            </x-filament::section>
        </template>
        <x-filament::section :heading="$editingId === null ? 'Creează o cheie' : 'Editează cheia'">
            <form wire:submit="save" class="space-y-4">
                {{ $this->form }}
                <x-filament::button type="submit" wire:loading.attr="disabled">{{ $editingId === null ? 'Creează cheia' : 'Salvează permisiunile' }}</x-filament::button>
                @if ($editingId !== null)
                    <x-filament::button type="button" color="gray" wire:click="newCredential">Renunță</x-filament::button>
                @endif
            </form>
        </x-filament::section>
        <x-filament::section heading="Chei GPT">
            <ul class="space-y-4 text-sm">
                @forelse ($credentials as $credential)
                    <li wire:key="credential-{{ $credential->id }}" class="space-y-2">
                        <div class="font-semibold">{{ $credential->name }} @if($credential->revoked_at) · Revocată @endif</div>
                        <p>{{ collect($credential->scopes)->map(fn ($scope) => $scopeLabels[$scope] ?? $scope)->implode(' · ') }}</p>
                        @unless ($credential->revoked_at)
                            <div class="flex flex-wrap gap-2">
                                <x-filament::button type="button" size="sm" color="gray" wire:click="editCredential({{ $credential->id }})">Editează</x-filament::button>
                                <x-filament::button type="button" size="sm" color="gray" wire:click="rotate({{ $credential->id }})" wire:confirm="Înlocuiești cheia? GPT-ul va avea nevoie de noua valoare.">Înlocuiește cheia</x-filament::button>
                                <x-filament::button type="button" size="sm" color="danger" wire:click="revoke({{ $credential->id }})" wire:confirm="Revoci accesul acestui GPT?">Revocă</x-filament::button>
                            </div>
                        @endunless
                    </li>
                @empty
                    <li>Nu există chei GPT.</li>
                @endforelse
            </ul>
        </x-filament::section>
        <x-filament::section heading="Conectare la GPT-ul privat">
            <div class="space-y-3 text-sm">
                <p>În editorul GPT, adaugă o acțiune și importă schema OpenAPI din adresa de mai jos.</p>
                <code class="block break-all">{{ $schemaUrl }}</code>
                <p>Alege autentificarea API Key de tip Bearer și introdu cheia acestui GPT. Oricine folosește GPT-ul poate executa acțiunile permise de cheie.</p>
            </div>
        </x-filament::section>
        <x-filament::section heading="Ultimele modificări prin GPT">
            <ul class="space-y-2 text-sm">
                @forelse ($changes as $change)
                    <li>{{ $change->created_at }} · {{ $change->name }} · {{ $change->operation }} @if($change->detail) · {{ $change->detail }} @endif</li>
                @empty
                    <li>Nicio modificare înregistrată.</li>
                @endforelse
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>
