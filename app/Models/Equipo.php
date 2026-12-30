<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Equipo extends Model
{
    protected $table = 'equipos';

    protected $fillable = [
        'id',
        'qr_tamano',
        'idTipo',
        'idMarca',
        'idModelo',
        'idProveedor',
        'numeroFactura',
        'serie',
        'imagen',
        'observacion',
        'vtoGarantia',
        'precio',
        'informa_al_seguro',
        'ubicacion_id',
        'sector_id',
        'puesto_id',
        'estado',
    ];

    protected $casts = [
        'informa_al_seguro' => 'boolean',
        'qr_vinculado' => 'boolean',
    ];

    protected $attributes = [
        'estado' => 'activo',
    ];

    public function getImagenUrlAttribute(): ?string
    {
        $imagen = trim((string) $this->imagen);
        if ($imagen === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $imagen)) {
            return $imagen;
        }

        $ruta = ltrim(str_replace('\\', '/', $imagen), '/');
        foreach (['storage/app/public/', 'public/storage/', 'storage/'] as $prefijo) {
            if (str_starts_with($ruta, $prefijo)) {
                $ruta = substr($ruta, strlen($prefijo));
            }
        }

        $discoPublico = Storage::disk('public');
        if (! $discoPublico->exists($ruta)) {
            $candidatos = [''];
            foreach (explode('/', $ruta) as $segmento) {
                if ($segmento === '' || $segmento === '.' || $segmento === '..') {
                    return null;
                }

                $siguientes = [];
                foreach ($candidatos as $directorio) {
                    $elementos = array_merge(
                        $discoPublico->directories($directorio),
                        $discoPublico->files($directorio),
                    );
                    foreach ($elementos as $elemento) {
                        if (strcasecmp(basename($elemento), $segmento) === 0) {
                            $siguientes[] = $elemento;
                        }
                    }
                }

                if ($siguientes === []) {
                    return null;
                }

                $candidatos = $siguientes;
            }

            $rutaReal = null;
            foreach ($candidatos as $candidato) {
                if ($discoPublico->exists($candidato)) {
                    $rutaReal = $candidato;
                    break;
                }
            }

            if ($rutaReal === null) {
                return null;
            }

            $ruta = $rutaReal;
        }

        if (! $discoPublico->exists($ruta)) {
            return null;
        }

        $rutaCodificada = implode('/', array_map(
            static fn (string $segmento): string => rawurlencode($segmento),
            explode('/', $ruta),
        ));

        return '/storage/' . $rutaCodificada;
    }

    public function marca()
    {
        return $this->belongsTo(Marca::class, 'idMarca', 'idMarca');
    }

    public function tipo()
    {
        return $this->belongsTo(Tipo::class, 'idTipo', 'idTipo');
    }

    public function modelo()
    {
        return $this->belongsTo(Modelo::class, 'idModelo', 'idModelo');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'idProveedor', 'idProveedor');
    }

    public function ubicacion()
    {
        return $this->belongsTo(Ubicacion::class, 'ubicacion_id', 'id');
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class, 'sector_id', 'id');
    }

    public function puesto()
    {
        return $this->belongsTo(Puesto::class, 'puesto_id', 'id');
    }

    public function historial()
    {
        return $this->hasMany(Historial::class, 'equipo_id', 'id');
    }

    public function atributoValores()
    {
        return $this->hasMany(EquipoAtributoValor::class, 'equipo_id', 'id');
    }

    public function scopeActivos($query)
    {
        return $query->where('estado', 'activo');
    }

    public function scopeVisiblesPara(Builder $query, User $user): Builder
    {
        if ($user->esSucursal()) {
            $query->whereHas('ubicacion', function (Builder $ubicaciones) use ($user) {
                $ubicaciones->where('codigo', $user->sucursal_codigo);
            });
        }

        return $query;
    }

    public static function crear(array $data): self
    {
        $data['estado'] = 'activo';
        $equipo = self::create($data);

        Historial::registrar($equipo->id, 'CREACIÓN', 'Equipo dado de alta');

        return $equipo;
    }

    public function actualizar(array $data): bool
    {
        $actualizado = $this->update($data);

        if ($actualizado) {
            Historial::registrar($this->id, 'EDICIÓN', 'Datos del equipo actualizados');
        }

        return $actualizado;
    }

    public function baja(?string $observacion = null): bool
    {
        $this->estado = 'baja';
        $guardado = $this->save();

        if ($guardado) {
            Historial::registrar($this->id, 'BAJA', 'Equipo dado de baja', $observacion);
        }

        return $guardado;
    }

    public function darDeAlta(): bool
    {
        $this->estado = 'activo';
        $guardado = $this->save();

        if ($guardado) {
            Historial::registrar($this->id, 'ALTA', 'Equipo dado de alta');
        }

        return $guardado;
    }
}
