<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Envio extends Model
{
    public const ESTADO_EN_TRANSITO = 'En tránsito';
    public const ESTADO_CONFIRMADO = 'Confirmado';

    protected $fillable = [
        'numero',
        'user_id',
        'pedido_sucursal_id',
        'ubicacion_destino_id',
        'sector_destino_id',
        'puesto_destino_id',
        'para_utilizar_en',
        'solicitado_por',
        'autorizado_por',
        'observacion',
        'fragil',
        'estado',
        'confirmado_por_user_id',
        'confirmado_at',
    ];

    protected $casts = [
        'confirmado_at' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pedidoSucursal(): BelongsTo
    {
        return $this->belongsTo(PedidoSucursal::class, 'pedido_sucursal_id');
    }

    public function confirmadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmado_por_user_id');
    }

    public function ubicacionDestino(): BelongsTo
    {
        return $this->belongsTo(Ubicacion::class, 'ubicacion_destino_id');
    }

    public function sectorDestino(): BelongsTo
    {
        return $this->belongsTo(Sector::class, 'sector_destino_id');
    }

    public function puestoDestino(): BelongsTo
    {
        return $this->belongsTo(Puesto::class, 'puesto_destino_id');
    }

    public function equipos(): HasMany
    {
        return $this->hasMany(EnvioEquipo::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(EnvioDetalle::class);
    }
}
