<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Historial extends Model
{
    protected $table = 'historial';

    protected $fillable = [
        'equipo_id',
        'accion',
        'detalle',
        'observacion',
        'user_id',
        'envio_id',
        'factura_detalle_id',
    ];

    public function equipo()
    {
        return $this->belongsTo(Equipo::class, 'equipo_id', 'id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function facturaDetalle()
    {
        return $this->belongsTo(FacturaDetalle::class, 'factura_detalle_id', 'idFacturaDet');
    }

    public static function registrar(
        int $equipoId,
        string $accion,
        ?string $detalle = null,
        ?string $observacion = null,
        ?int $userId = null,
        ?int $envioId = null
    ): self
    {
        return self::create([
            'equipo_id'   => $equipoId,
            'accion'      => $accion,
            'detalle'     => $detalle,
            'observacion' => $observacion,
            'user_id' => $userId,
            'envio_id' => $envioId,
        ]);
    }

    public function scopeRecientes($query, $cantidad = 10)
    {
        return $query->orderBy('created_at', 'desc')->limit($cantidad);
    }
}
