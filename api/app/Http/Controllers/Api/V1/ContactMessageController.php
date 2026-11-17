<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContactMessageResource;
use App\Models\ContactMessage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ContactMessageController extends Controller
{
    public function index(Request $request)
    {
        $this->ensureSuperAdmin($request);
        $this->ensureContactMessagesTable();

        $query = ContactMessage::query()->orderByDesc('id');

        $search = trim((string) $request->get('search', ''));
        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->get('per_page', 100)));

        return ContactMessageResource::collection($query->paginate($perPage));
    }

    public function show(Request $request, ContactMessage $contactMessage)
    {
        $this->ensureSuperAdmin($request);

        return new ContactMessageResource($contactMessage);
    }

    public function store(Request $request)
    {
        $this->ensureContactMessagesTable();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $message = ContactMessage::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'message' => trim($validated['message']),
        ]);

        return response()->json([
            'message' => 'Mensaje enviado.',
            'data' => new ContactMessageResource($message),
        ], 201);
    }

    protected function ensureSuperAdmin(Request $request): void
    {
        $actor = strtolower(trim((string) $request->header('X-Actor-Role', '')));
        if ($actor !== 'superadmin') {
            abort(403, 'Solo el superadmin puede ver los mensajes de contacto.');
        }
    }

    protected function ensureContactMessagesTable(): void
    {
        if (Schema::hasTable('contact_messages')) {
            return;
        }

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 150);
            $table->text('message');
            $table->timestamps();
        });
    }
}
