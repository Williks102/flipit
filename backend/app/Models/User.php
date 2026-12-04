<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $fillable = [
        'full_name',
        'email',
        'phone',
        'password_hash',
        'avatar_url',
        'city',
        'commune',
    ];

    // is_admin et blocked_at ne sont volontairement PAS dans $fillable : ni l'inscription ni le profil ne peuvent les modifier
    protected $hidden = ['password_hash', 'verification_document_id', 'verification_note'];

    // is_verified : badge « vendeur vérifié » exposé aux autres utilisateurs, sans rien dévoiler du dossier
    protected $appends = ['is_verified'];

    public function getIsVerifiedAttribute(): bool
    {
        return $this->verification_status === 'approved';
    }

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Item::class, 'seller_id');
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'rating' => 'decimal:1',
            'wallet_balance' => 'decimal:2',
            'is_admin' => 'boolean',
            'blocked_at' => 'datetime',
            'verification_submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
