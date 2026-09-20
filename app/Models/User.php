<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends BaseModel implements AuthenticatableContract
{
    use Authenticatable;

    protected $table = 'users';

    protected $fillable = [
        'username', 'email', 'password', 'first_name', 'last_name',
        'phone', 'role', 'avatar_url', 'is_active', 'last_login_at',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    public function student(): HasOne
    {
        return $this->hasOne(Student::class, 'user_id');
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class, 'user_id');
    }

    /** Display name accessor (PHP only — not appended to JSON). */
    public function getNameAttribute(): string
    {
        $full = trim(trim((string) $this->first_name).' '.trim((string) $this->last_name));

        return $full !== '' ? $full : (string) ($this->username ?: $this->email);
    }

    /** Avatar accessor mirroring the avatar_url column (PHP only). */
    public function getAvatarAttribute(): ?string
    {
        return $this->avatar_url;
    }

    /**
     * Minimal, safe representation of this user for *other* users.
     *
     * The users table holds contact details (email, phone) and every existing
     * endpoint that exposes another person — the messenger, for instance —
     * whitelists only display fields. Any payload shown to a peer must do the
     * same instead of serializing the whole model.
     *
     * @return array<string, mixed>
     */
    public function publicCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'firstName' => $this->first_name,
            'lastName' => $this->last_name,
            'avatarUrl' => $this->avatar_url,
            'role' => $this->role,
        ];
    }
}
