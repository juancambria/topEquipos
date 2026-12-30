<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\Tipo;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VinculacionQrController extends Controller
{
    public function index(Request $request)
    {
        $query = Equipo::with('tipo:idTipo,nombreTipo');
        if ($request->filled('buscar')) {
            $texto = '%'.$request->string('buscar').'%';
            $query->where(fn ($q) => $q->where('serie', 'like', $texto)
                ->orWhere('id', 'like', $texto)
                ->orWhereHas('tipo', fn ($tipo) => $tipo->where('nombreTipo', 'like', $texto)));
        }
        foreach (['tipo' => 'idTipo', 'factura' => 'numeroFactura'] as $filtro => $columna) {
            if ($request->filled($filtro)) {
                $query->where($columna, $request->input($filtro));
            }
        }
        foreach (['desde' => '>=', 'hasta' => '<='] as $filtro => $operador) {
            if ($request->filled($filtro)) {
                $query->where('id', $operador, max(1, (int) $request->input($filtro)));
            }
        }
        if (in_array($request->input('vinculacion'), ['0', '1'], true)) {
            $query->where('qr_vinculado', (bool) $request->input('vinculacion'));
        }
        $equipos = $query->orderBy('id')->paginate(30)->withQueryString();
        $contadores = $this->contadores();
        if ($request->expectsJson()) {
            return response()->json(['tabla' => view('equipos.partials.qr-tabla', compact('equipos'))->render(), 'contadores' => $contadores]);
        }
        $tipos = Tipo::orderBy('nombreTipo')->get(['idTipo', 'nombreTipo']);
        $facturas = Equipo::whereNotNull('numeroFactura')->where('numeroFactura', '<>', '')
            ->distinct()->orderBy('numeroFactura')->pluck('numeroFactura');

        return view('equipos.vinculacion-qr', compact('equipos', 'tipos', 'facturas', 'contadores'));
    }

    public function consultar(Request $request)
    {
        [$codigo, $id] = $this->codigo($request);
        $equipo = Equipo::with('tipo:idTipo,nombreTipo')->find($id);
        if (! $equipo) {
            return $this->inexistente($codigo, $id);
        }

        return response()->json([
            'codigo' => $codigo, 'id' => $equipo->getKey(), 'vinculado' => $equipo->qr_vinculado,
            'detalle_url' => route('equipos.qr.vista', $equipo->getKey(), false),
        ]);
    }

    public function confirmar(Request $request)
    {
        [$codigo, $id] = $this->codigo($request);
        // Actualización condicional atómica: solicitudes repetidas no vuelven a escribir.
        $actualizado = Equipo::whereKey($id)->where('qr_vinculado', false)->update(['qr_vinculado' => true]);
        $equipo = Equipo::find($id);
        if (! $equipo) {
            return $this->inexistente($codigo, $id);
        }

        return response()->json([
            'vinculado' => $equipo->qr_vinculado,
            'message' => $actualizado ? "QR {$codigo} vinculado correctamente al equipo #{$id}" : 'Este equipo ya tiene su código QR vinculado.',
            'contadores' => $this->contadores(),
        ]);
    }

    private function codigo(Request $request): array
    {
        $codigo = $request->input('codigo');
        if (! is_string($codigo) || ! preg_match('/\A[0-9]{6}\z/', $codigo) || (int) $codigo === 0) {
            throw ValidationException::withMessages(['codigo' => 'El código QR escaneado no es válido. Debe contener exactamente seis dígitos numéricos.']);
        }

        return [$codigo, (int) $codigo];
    }

    private function inexistente(string $codigo, int $id)
    {
        return response()->json(['message' => "No existe ningún equipo registrado con el ID {$id}.", 'codigo' => $codigo], 404);
    }

    private function contadores(): array
    {
        $total = Equipo::count();
        $vinculados = Equipo::where('qr_vinculado', true)->count();

        return ['total' => $total, 'vinculados' => $vinculados, 'sin_vincular' => $total - $vinculados];
    }
}
