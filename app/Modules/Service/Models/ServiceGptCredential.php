<?php

namespace App\Modules\Service\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceGptCredential extends Model
{
    public const SCOPE_LABELS = [
        'catalog.read' => 'Consultă tarifele de vulcanizare și spălătorie',
        'catalog.write' => 'Modifică oferta de vulcanizare și spălătorie',
        'reports.read' => 'Consultă rapoartele de servicii, lucrările și sumele clienților',
    ];

    protected $fillable = ['name', 'token_hash', 'scopes', 'created_by', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'scopes' => 'array',
        'revoked_at' => 'datetime',
    ];
}
