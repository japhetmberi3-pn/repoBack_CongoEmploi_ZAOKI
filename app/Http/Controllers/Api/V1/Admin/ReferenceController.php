<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Department;
use App\Models\Sector;
use App\Models\Setting;
use App\Models\Skill;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Gestion des référentiels (villes, départements, secteurs, compétences) et paramètres. */
class ReferenceController extends Controller
{
    private function model(string $type): string
    {
        return match ($type) {
            'cities' => City::class,
            'departments' => Department::class,
            'sectors' => Sector::class,
            'skills' => Skill::class,
            default => abort(404),
        };
    }

    public function index(string $type): JsonResponse
    {
        return response()->json(['data' => $this->model($type)::orderBy('name')->get()]);
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $class = $this->model($type);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique((new $class)->getTable())],
            'department_id' => [Rule::requiredIf($type === 'cities'), 'nullable', 'exists:departments,id'],
            'is_active' => ['sometimes', 'boolean'],
            'is_validated' => ['sometimes', 'boolean'],
        ]);

        $data = array_intersect_key($data, array_flip((new $class)->getFillable()));
        $item = $class::create([...$data, 'slug' => Str::slug($data['name'])]);
        AuditLogger::log("reference.$type.created", $item, [], $item->toArray());

        return response()->json(['data' => $item], 201);
    }

    public function update(Request $request, string $type, int $id): JsonResponse
    {
        $class = $this->model($type);
        $item = $class::findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150', Rule::unique($item->getTable())->ignore($item)],
            'department_id' => ['sometimes', 'nullable', 'exists:departments,id'],
            'is_active' => ['sometimes', 'boolean'],
            'is_validated' => ['sometimes', 'boolean'],
        ]);

        $old = $item->toArray();
        $data = array_intersect_key($data, array_flip($item->getFillable()));
        if (isset($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }
        $item->update($data);
        AuditLogger::log("reference.$type.updated", $item, $old, $item->toArray());

        return response()->json(['data' => $item]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => Setting::orderBy('key')->get()]);
    }

    public function updateSetting(Request $request, string $key): JsonResponse
    {
        $data = $request->validate(['value' => ['present']]);

        $setting = Setting::where('key', $key)->firstOrFail();
        $old = $setting->value;
        $setting->update(['value' => $data['value']]);
        AuditLogger::log('setting.updated', $setting, ['value' => $old], ['value' => $setting->value]);

        return response()->json(['data' => $setting]);
    }
}
