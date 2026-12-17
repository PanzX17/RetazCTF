<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The only values accepted for the self-declared profession (registration and profile edit).
     * It is display and research metadata, never an access level; that is `role`.
     *
     * @var list<string>
     */
    public const PROFESSIONS = [
        'Mahasiswa',
        'Siswa SMA/SMK',
        'Guru/Dosen',
        'Praktisi Keamanan Siber',
        'Penggiat Umum',
        'Umum',
    ];

    /**
     * Indicates if the model's ID is auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The data type of the primary key ID.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable. role, status and password_hash are
     * deliberately absent: they are set explicitly (forceCreate or a direct attribute
     * assignment) so request input can never reach them.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'full_name',
        'email',
        'profession',
        'skill_level',
        'google_sub',
        'correlation_id',
        'tos_accepted_at',
        'research_pseudonym',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
        'mfa_secret_encrypted',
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
            'password' => 'hashed',
        ];
    }
}
