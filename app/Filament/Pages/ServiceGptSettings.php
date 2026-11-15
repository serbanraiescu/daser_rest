<?php

namespace App\Filament\Pages;

use App\Modules\Service\Models\ServiceGptCredential;
use App\Modules\Settings\Models\CompanySetting;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ServiceGptSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-key';
    protected static ?string $title = 'Acces GPT pentru servicii';
    protected static ?string $navigationGroup = 'Configurare';
    protected static ?int $navigationSort = 6;
    protected static string $view = 'filament.pages.service-gpt-settings';

    public ?array $data = [];

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?string $editingVersion = null;

    public static function canAccess(): bool
    {
        return auth()->check() && (bool) CompanySetting::first()?->enable_service_module;
    }

    public function mount(): void
    {
        $this->newCredential();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')
                ->label('Numele cheii')
                ->placeholder('De exemplu, GPT Adi')
                ->required()->maxLength(100),
            CheckboxList::make('scopes')
                ->label('Ce poate face acest GPT')
                ->options(ServiceGptCredential::SCOPE_LABELS)
                ->required()->columns(2)
                ->helperText('Modificarea catalogului include consultarea lui pentru verificarea tarifului curent.')
                ->nestedRecursiveRules(['string', 'distinct', Rule::in(array_keys(ServiceGptCredential::SCOPE_LABELS))]),
        ])->statePath('data');
    }

    public function newCredential(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->editingId = null;
        $this->editingVersion = null;
        $this->form->fill(['name' => '', 'scopes' => ['catalog.read']]);
    }

    public function editCredential(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $credential = ServiceGptCredential::whereNull('revoked_at')->findOrFail($id);
        $this->editingId = $id;
        $this->editingVersion = $this->configurationVersion($credential);
        $this->form->fill($credential->only('name', 'scopes'));
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        if (in_array('catalog.write', $data['scopes'], true) && ! in_array('catalog.read', $data['scopes'], true)) {
            $data['scopes'][] = 'catalog.read';
        }

        if ($this->editingId !== null) {
            DB::transaction(function () use ($data) {
                $credential = ServiceGptCredential::lockForUpdate()->findOrFail($this->editingId);
                if ($credential->revoked_at || $this->configurationVersion($credential) !== $this->editingVersion) {
                    throw ValidationException::withMessages(['data.scopes' => 'Cheia a fost modificată între timp. Redeschide formularul din listă.']);
                }
                $credential->update($data);
            });
            Notification::make()->success()->title('Permisiunile au fost salvate')->send();
        } else {
            $token = bin2hex(random_bytes(32));
            $credential = ServiceGptCredential::create($data + [
                'token_hash' => hash('sha256', $token),
                'created_by' => auth()->id(),
            ]);
            $this->dispatch('service-gpt-key-issued', token: $token, name: $credential->name);
        }

        $this->newCredential();
    }

    private function configurationVersion(ServiceGptCredential $credential): string
    {
        return hash('sha256', json_encode($credential->only('name', 'scopes'), JSON_THROW_ON_ERROR));
    }

    public function rotate(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $token = bin2hex(random_bytes(32));
        $credential = ServiceGptCredential::whereNull('revoked_at')->findOrFail($id);
        $changed = ServiceGptCredential::whereKey($id)->whereNull('revoked_at')
            ->where('token_hash', $credential->token_hash)
            ->update(['token_hash' => hash('sha256', $token)]);
        abort_unless($changed === 1, 409, 'Cheia s-a schimbat. Reîncarcă pagina.');
        $this->dispatch('service-gpt-key-issued', token: $token, name: $credential->name);
    }

    public function revoke(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        ServiceGptCredential::whereKey($id)->whereNull('revoked_at')
            ->update(['token_hash' => null, 'revoked_at' => now()]);
        if ($this->editingId === $id) {
            $this->newCredential();
        }
        $this->dispatch('service-gpt-key-cleared');
        Notification::make()->success()->title('Accesul acestei chei a fost revocat')->send();
    }

    protected function getViewData(): array
    {
        $changes = DB::table('service_gpt_changes as changes')
            ->join('service_gpt_credentials as credentials', 'credentials.id', '=', 'changes.credential_id')
            ->orderByDesc('changes.id')->limit(20)
            ->get(['changes.created_at', 'changes.operation', 'changes.change_data', 'credentials.name'])
            ->map(function ($change) {
                $data = json_decode($change->change_data ?? '{}', true) ?? [];
                $change->operation = match ($change->operation) {
                    'api.service.gpt.items.create' => 'Serviciu adăugat',
                    'api.service.gpt.items.update' => 'Serviciu modificat',
                    'api.service.gpt.categories.create' => 'Categorie adăugată',
                    'api.service.gpt.categories.update' => 'Categorie modificată',
                    default => $change->operation,
                };
                $before = $data['before']['price'] ?? null;
                $after = $data['after']['price'] ?? null;
                $change->detail = $data['after']['name'] ?? $data['before']['name'] ?? '';
                if (is_numeric($after) && ($before === null || $before != $after)) {
                    $price = is_numeric($before) ? number_format((float) $before, 2, ',', '.') . ' → ' : '';
                    $change->detail .= ' · ' . $price . number_format((float) $after, 2, ',', '.') . ' lei';
                }
                return $change;
            });

        return [
            'credentials' => ServiceGptCredential::orderByDesc('id')->get(['id', 'name', 'scopes', 'revoked_at']),
            'scopeLabels' => ServiceGptCredential::SCOPE_LABELS,
            'schemaUrl' => url('/api/v1/service/gpt/openapi.json'),
            'changes' => $changes,
        ];
    }
}
