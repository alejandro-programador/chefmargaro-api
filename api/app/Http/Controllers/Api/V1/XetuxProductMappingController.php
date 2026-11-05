<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\XetuxProductMappingResource;
use App\Models\XetuxProductMapping;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class XetuxProductMappingController extends Controller
{
    public function index(Request $request)
    {
        if ($missing = $this->missingTableResponse()) {
            return $missing;
        }

        $query = XetuxProductMapping::query();

        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }

        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($inner) use ($search) {
                $inner->where('logical_key', 'like', "%{$search}%")
                    ->orWhere('xetux_product_name', 'like', "%{$search}%")
                    ->orWhere('label', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->get('per_page', 50)));

        return XetuxProductMappingResource::collection(
            $query->orderBy('type')->orderBy('sort_order')->orderBy('id')->paginate($perPage)
        );
    }

    public function store(Request $request)
    {
        if ($missing = $this->missingTableResponse()) {
            return $missing;
        }

        $data = $this->validated($request);
        $mapping = XetuxProductMapping::create($data);

        return response()->json([
            'message' => 'Mapeo creado',
            'data' => new XetuxProductMappingResource($mapping),
        ], 201);
    }

    public function show(XetuxProductMapping $xetuxProductMapping)
    {
        return new XetuxProductMappingResource($xetuxProductMapping);
    }

    public function update(Request $request, XetuxProductMapping $xetuxProductMapping)
    {
        $data = $this->validated($request, $xetuxProductMapping);
        $xetuxProductMapping->update($data);

        return response()->json([
            'message' => 'Mapeo actualizado',
            'data' => new XetuxProductMappingResource($xetuxProductMapping),
        ]);
    }

    public function destroy(XetuxProductMapping $xetuxProductMapping)
    {
        $xetuxProductMapping->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?XetuxProductMapping $current = null): array
    {
        $type = (string) $request->input('type', $current?->type);

        $data = $request->validate([
            'type' => ['required', 'string', 'max:30', Rule::in(['sauce', 'roll_protein', 'roll_category'])],
            'logical_key' => [
                'required',
                'string',
                'max:100',
                Rule::unique('xetux_product_mappings', 'logical_key')
                    ->where(fn ($query) => $query->where('type', $type))
                    ->ignore($current?->id),
            ],
            'xetux_product_name' => ['required', 'string', 'max:255'],
            'label' => ['nullable', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        $data['logical_key'] = trim($data['logical_key']);
        $data['xetux_product_name'] = trim($data['xetux_product_name']);
        $data['label'] = isset($data['label']) ? trim((string) $data['label']) : null;
        if ($data['label'] === '') {
            $data['label'] = null;
        }
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    protected function missingTableResponse()
    {
        if (Schema::hasTable('xetux_product_mappings')) {
            return null;
        }

        return response()->json([
            'message' => 'Falta la tabla xetux_product_mappings. Hay que crearla en la base de datos antes de usar esta pantalla.',
        ], 503);
    }
}
