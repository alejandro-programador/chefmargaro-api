<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\AdminTables;
use Illuminate\Http\Request;

/**
 * Formulario Contáctanos: la web crea el mensaje y el admin lo lee.
 */
class ContactMessageController extends Controller
{
    public function index(Request $request)
    {
        if (! AdminTables::has('contact_messages')) {
            return AdminTables::missing('mensajes de contacto');
        }

        $query = ContactMessage::query()->latest('id');
        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->get('per_page', 15), 1), 500);

        return response()->json($query->paginate($perPage));
    }

    public function show($id)
    {
        if (! AdminTables::has('contact_messages')) {
            return AdminTables::missing('mensajes de contacto');
        }
        $contactMessage = ContactMessage::findOrFail($id);

        return response()->json(['data' => $contactMessage]);
    }

    public function store(Request $request)
    {
        if (! AdminTables::has('contact_messages')) {
            return AdminTables::missing('mensajes de contacto');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $message = ContactMessage::create($data);

        return response()->json([
            'message' => 'Mensaje enviado',
            'data' => $message,
        ], 201);
    }
}
