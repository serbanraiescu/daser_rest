<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Service\Models\ServiceCategory;
use App\Modules\Service\Models\ServiceItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ServiceGptCatalogController extends Controller
{
    public function categories(Request $request): JsonResponse
    {
        return $this->listing($request, ServiceCategory::query());
    }

    public function items(Request $request): JsonResponse
    {
        return $this->listing($request, ServiceItem::with('category:id,name'));
    }

    private function listing(Request $request, Builder $query): JsonResponse
    {
        $rules = [
            'q' => 'sometimes|string|max:255',
            'is_active' => 'sometimes|in:0,1,true,false',
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|between:1,100',
        ];
        if ($query->getModel() instanceof ServiceItem) {
            $rules['service_category_id'] = 'sometimes|integer|min:1';
        }
        $filters = $request->validate($rules);
        if (isset($filters['q'])) {
            $search = strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.$search.'%']);
        }
        if (isset($filters['is_active'])) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if (isset($filters['service_category_id'])) {
            $query->where('service_category_id', $filters['service_category_id']);
        }
        $page = $query->orderBy('sort_order')->orderBy('id')->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($record) => $this->resource($record)),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->saveItem($request, new ServiceItem());
    }

    public function update(Request $request, int $item): JsonResponse
    {
        return $this->saveItem($request, ServiceItem::lockForUpdate()->findOrFail($item));
    }

    private function saveItem(Request $request, ServiceItem $item): JsonResponse
    {
        $required = $item->exists ? 'sometimes|required' : 'required';
        $values = $this->validatedFields($request, $item, [
            'name' => $required.'|string|max:255',
            'service_category_id' => $required.'|integer|exists:service_categories,id',
            'unit' => $required.'|string|max:255',
            'price' => $required.'|numeric|decimal:0,2|min:0|max:99999999.99',
        ]);

        return $this->saveRecord($request, $item, $values);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        return $this->saveCategory($request, new ServiceCategory());
    }

    public function updateCategory(Request $request, int $category): JsonResponse
    {
        return $this->saveCategory($request, ServiceCategory::lockForUpdate()->findOrFail($category));
    }

    private function saveCategory(Request $request, ServiceCategory $category): JsonResponse
    {
        $required = $category->exists ? 'sometimes|required' : 'required';
        $values = $this->validatedFields($request, $category, [
            'name' => $required.'|string|max:255',
            'parent_id' => 'sometimes|nullable|integer|min:1',
            'slug' => ['sometimes', 'required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9_-]+\z/'],
        ]);
        if (isset($values['parent_id'])) {
            $parent = ServiceCategory::lockForUpdate()->find($values['parent_id']);
            if (!$parent || $parent->parent_id !== null || $parent->is($category)) {
                throw ValidationException::withMessages(['parent_id' => 'Selectează o altă categorie principală.']);
            }
            if ($category->exists && $category->children()->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['parent_id' => 'O categorie cu subcategorii trebuie să rămână principală.']);
            }
        }
        if (!$category->exists && !isset($values['slug'])) {
            $values['slug'] = Str::slug($values['name']);
            if ($values['slug'] === '' || strlen($values['slug']) > 255) {
                throw ValidationException::withMessages(['slug' => 'Introdu un slug unic de maximum 255 de caractere.']);
            }
        }

        try {
            return $this->saveRecord($request, $category, $values);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['slug' => 'Acest slug este deja folosit. Alege un alt slug.']);
        }
    }

    private function validatedFields(Request $request, ServiceCategory|ServiceItem $record, array $rules): array
    {
        $rules += [
            'description' => 'sometimes|nullable|string|max:16000',
            'is_active' => 'sometimes|required|boolean',
            'sort_order' => 'sometimes|required|integer|between:-2147483648,2147483647',
        ];
        if ($record->exists) {
            $rules['expected_version'] = ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'];
        }
        $unknown = array_diff(array_keys($request->all()), array_keys($rules), ['request_id']);
        if ($unknown) {
            throw ValidationException::withMessages(['fields' => 'Câmpuri necunoscute: '.implode(', ', $unknown).'.']);
        }
        $values = $request->validate($rules);
        unset($values['expected_version']);
        if ($values === []) {
            throw ValidationException::withMessages(['fields' => 'Specifică cel puțin un câmp de modificat.']);
        }

        return $values;
    }

    private function saveRecord(Request $request, ServiceCategory|ServiceItem $record, array $values): JsonResponse
    {
        $before = $record->exists ? $this->resource($record) : null;
        if ($before && !hash_equals($before['version'], $request->input('expected_version'))) {
            abort(409, 'Înregistrarea a fost modificată. Recitește catalogul și confirmă valorile curente.');
        }
        $record->fill($values)->save();
        $after = $this->resource($record->refresh());
        $request->attributes->set('gpt_change', ['before' => $before, 'after' => $after]);

        return response()->json(['data' => $after], $before === null ? 201 : 200);
    }

    private function resource(ServiceCategory|ServiceItem $record): array
    {
        $data = $record->only(['id', 'name', 'description', 'is_active', 'sort_order']);
        $data += $record instanceof ServiceItem
            ? $record->only(['service_category_id', 'price', 'unit'])
            : $record->only(['parent_id', 'slug']);
        $data['version'] = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        if ($record instanceof ServiceItem) {
            $data['category_name'] = $record->category?->name;
        }

        return $data;
    }
}
