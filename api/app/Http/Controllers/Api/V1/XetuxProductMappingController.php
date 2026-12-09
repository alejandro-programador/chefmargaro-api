<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\XetuxProductMapping;
use App\Support\AdminTables;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pantalla Configuración Xetux del admin: clave lógica → nombre en Xetux.
 */
class XetuxProductMappingController extends Controller
{
    public function index(Request $request)
    {
        if (! AdminTables::has('xetux_product_mappings')) {
            return AdminTables::missing('configuración Xetux');
        }

        $query = XetuxProductMapping::query()->orderBy('type')->orderBy('sort_order')->orderBy('id');
        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }

        $perPage = min(max((int) $request->get('per_page', 15), 1), 500);

        return response()->json($query->paginate($perPage));
    }

    public function show($id)
    {
        if (! AdminTables::has('xetux_product_mappings')) {
            return AdminTables::missing('configuración Xetux');
        }
        $xetuxProductMapping = XetuxProductMapping::findOrFail($id);

        return response()->json(['data' => $xetuxProductMapping]);
    }

    public function store(Request $request)
    {
        if (! AdminTables::has('xetux_product_mappings')) {
            return AdminTables::missing('configuración Xetux');
        }

        $mapping = XetuxProductMapping::create($this->validated($request));

        return response()->json(['message' => 'Mapeo creado', 'data' => $mapping], 201);
    }

    public function update(Request $request, $id)
    {
        if (! AdminTables::has('xetux_product_mappings')) {
            return AdminTables::missing('configuración Xetux');
        }
        $xetuxProductMapping = XetuxProductMapping::findOrFail($id);

        $xetuxProductMapping->update($this->validated($request, $xetuxProductMapping));

        return response()->json(['message' => 'Mapeo actualizado', 'data' => $xetuxProductMapping]);
    }

    public function destroy($id)
    {
        if (! AdminTables::has('xetux_product_mappings')) {
            return AdminTables::missing('configuración Xetux');
        }
        $xetuxProductMapping = XetuxProductMapping::findOrFail($id);

        $xetuxProductMapping->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?XetuxProductMapping $current = null): array
    {
        $type = $request->input('type', $current?->type);

        $data = $request->validate([
            'type' => ['required', Rule::in(XetuxProductMapping::TYPES)],
            'logical_key' => [
                'required',
                'string',
                'max:100',
                Rule::unique('xetux_product_mappings', 'logical_key')
                    ->where('type', $type)
                    ->ignore($current?->id),
            ],
            'xetux_product_name' => ['required', 'string', 'max:150'],
            'label' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer'],
        ], [
            'logical_key.unique' => 'Ya existe esa clave lógica para este tipo.',
        ]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
