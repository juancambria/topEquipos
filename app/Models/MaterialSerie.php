<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialSerie extends Model
{
    protected $table = 'materiales_series';

    protected $fillable = [
        'material_id',
        'material_stock_movimiento_id',
        'numero_serie',
        'fecha_compra',
        'factura_id',
        'factura_numero',
        'estado',
    ];

    protected $casts = [
        'fecha_compra' => 'date',
    ];

    protected $attributes = [
        'estado' => 'stock',
    ];

    public function material()
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    public function movimientoStock()
    {
        return $this->belongsTo(MaterialStockMovimiento::class, 'material_stock_movimiento_id');
    }
}
