<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mensaje del formulario Contáctanos de la web.
 */
class ContactMessage extends Model
{
    protected $table = 'contact_messages';

    protected $fillable = [
        'name',
        'email',
        'message',
    ];
}
