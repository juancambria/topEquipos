<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PedidoSucursalDetalle extends Model
{
    protected $table = 'pedido_sucursal_detalles';

    protected $fillable = [
        'pedido_sucursal_id',
        'envio_tipo',
        'tipo_catalogo_id',
        'sector_solicitado_id',
        'tipo_solicitado',
        'descripcion_solicitada',
        'para_utilizar_en',
        'cantidad_solicitada',
        'motivo_pedido',
        'razon',
        'cantidad_aprobada',
        'cantidad_despachada',
        'respuesta_centro',
    ];

    protected $casts = [
        'tipo_catalogo_id' => 'integer',
        'sector_solicitado_id' => 'integer',
        'cantidad_solicitada' => 'decimal:4',
        'cantidad_aprobada' => 'decimal:4',
        'cantidad_despachada' => 'decimal:4',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoSucursal::class, 'pedido_sucursal_id');
    }
}
