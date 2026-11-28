<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'sso_sub',
        'name',
        'email',
        'avatar',
        'discord_id',
        'password',
        'email_verified_at',
        'registered_as_player_at',
        'is_admin',
        'is_moderator',
        'team_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'registered_as_player_at' => 'datetime',
            'is_admin' => 'boolean',
            'is_moderator' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function team(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** Admins and moderators. */
    public function isStaff(): bool
    {
        return $this->is_admin || $this->is_moderator;
    }

    public function isCaptain(): bool
    {
        return $this->team_id !== null && $this->team?->captain_id === $this->id;
    }
}
