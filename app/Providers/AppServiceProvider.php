<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen('eloquent.creating: *', function (string $eventName, array $data): void {
            $model = $data[0] ?? null;

            if (!$model instanceof Model) {
                return;
            }

            $modelName = class_basename($model);
            $modelsWithUppercaseOnCreate = [
                'Tipo',
                'Marca',
                'Modelo',
                'Ubicacion',
                'Proveedor',
                'Sector',
                'AtributoTipoEquipo',
                'TipoAtributoEspecificacion',
                'UnidadMedidaAtributo',
                'Herramienta',
                'HerramientaFamilia',
                'HerramientaMarca',
                'HerramientaModelo',
                'Material',
                'MaterialFamilia',
                'MaterialMarca',
                'MaterialModelo',
                'MaterialTipificacion',
                'PersonaTecnico',
                'Contacto',
                'Equipo',
            ];

            if (!in_array($modelName, $modelsWithUppercaseOnCreate, true)) {
                return;
            }

            $preserveCaseAttributes = [
                'email',
                'password',
                'remember_token',
                'token',
                'path',
                'ruta',
                'archivo',
                'filename',
                'mime_type',
                'extension',
            ];

            foreach ($model->getAttributes() as $attribute => $value) {
                if (!is_string($value) || in_array($attribute, $preserveCaseAttributes, true)) {
                    continue;
                }

                $model->setAttribute($attribute, mb_strtoupper($value));
            }
        });
    }
}
