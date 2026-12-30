<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PedidoSucursal extends Model
{
    public const ESTADO_PENDIENTE = 'Pendiente';
    public const ESTADO_APROBADO = 'Aprobado';
    public const ESTADO_APROBADO_PARCIAL = 'Aprobado parcialmente';
    public const ESTADO_RECHAZADO = 'Rechazado';
    public const ESTADO_DESPACHO_PARCIAL = 'Despacho parcial';
    public const ESTADO_DESPACHADO = 'Despachado';
    public const ESTADO_RECIBIDO = 'Recibido';

    protected $table = 'pedidos_sucursal';

    protected $fillable = [
        'numero',
        'sucursal_codigo',
        'solicitado_por_user_id',
        'revisado_por_user_id',
        'estado',
        'observacion',
        'respuesta_centro',
        'revisado_at',
    ];

    protected $casts = [
        'revisado_at' => 'datetime',
    ];

    public function solicitadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por_user_id');
    }

    public function revisadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por_user_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PedidoSucursalDetalle::class, 'pedido_sucursal_id');
    }

    public function envios(): HasMany
    {
        return $this->hasMany(Envio::class, 'pedido_sucursal_id');
    }
}
