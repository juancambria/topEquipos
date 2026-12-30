<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const SUCURSALES = [
        '01' => 'SABATTINI',
        '02' => 'BELGRANO',
        '05' => 'MERLO',
        '06' => 'MINA CLAVERO',
        '08' => 'LABOULAYE SUR',
        '09' => 'LABOULAYE CENTRO',
        '10' => 'CARLOTA',
        '11' => 'HUINCA RENANCÓ',
        '12' => 'ABASTO',
        '15' => 'CURA BROCHERO',
        '18' => 'ROCA',
        '19' => 'SAN MARTIN',
        '20' => 'CABRERA',
        '21' => 'VILLA MARIA',
        '23' => 'BELL VILLE',
        '24' => 'MINA CLAVERO II',
        '25' => 'BANDA NORTE',
    ];

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'nivel' => 1,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'nivel',
        'tipo_usuario',
        'sucursal_codigo',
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
            'password' => 'hashed',
            'nivel' => 'integer',
        ];
    }

    public function isAdministrator(): bool
    {
        return $this->nivel === 3;
    }

    public function esSucursal(): bool
    {
        return $this->tipo_usuario === 'sucursal';
    }
}
