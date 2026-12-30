<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvioEquipo extends Model
{
    protected $fillable = [
        'equipo_id',
        'origen_ubicacion',
        'origen_sector',
        'origen_puesto',
    ];

    public function envio(): BelongsTo
    {
        return $this->belongsTo(Envio::class);
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }
}
