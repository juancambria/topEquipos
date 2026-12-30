<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvioDetalle extends Model
{
    protected $fillable = [
        'tipo',
        'cantidad',
        'detalle',
        'para_utilizar_en',
        'pedido_sucursal_detalle_id',
        'equipo_id',
        'material_id',
        'sector_id',
        'puesto_id',
    ];

    protected $casts = [
        'cantidad' => 'decimal:4',
    ];

    public function envio(): BelongsTo
    {
        return $this->belongsTo(Envio::class);
    }

    public function pedidoSucursalDetalle(): BelongsTo
    {
        return $this->belongsTo(PedidoSucursalDetalle::class, 'pedido_sucursal_detalle_id');
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }
}
