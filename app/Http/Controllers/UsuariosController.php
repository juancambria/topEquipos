<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UsuariosController extends Controller
{
    public function index()
    {
        $usuarios = User::query()->orderBy('name')->get();
        return view('usuarios.index', compact('usuarios'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'tipo_usuario' => $request->input('tipo_usuario', 'persona'),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'nivel' => ['exclude_if:tipo_usuario,sucursal', 'required', 'integer', Rule::in([1, 2, 3])],
            'tipo_usuario' => ['required', Rule::in(['persona', 'sucursal'])],
            'sucursal_codigo' => ['exclude_unless:tipo_usuario,sucursal', 'required', Rule::in(array_keys(User::SUCURSALES))],
        ]);
        if ($data['tipo_usuario'] === 'sucursal') {
            $data['nivel'] = 1;
        }

        $user = User::create($data);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Usuario creado correctamente.',
                'usuario' => $this->usuarioParaRespuesta($user),
            ], 201);
        }

        return redirect()->route('usuarios.index')->with('success', 'Usuario creado correctamente.');
    }

    public function update(Request $request, User $user)
    {
        $request->merge([
            'tipo_usuario' => $request->input('tipo_usuario', $user->tipo_usuario ?? 'persona'),
            'sucursal_codigo' => $request->input('sucursal_codigo', $user->sucursal_codigo),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'nivel' => ['exclude_if:tipo_usuario,sucursal', 'required', 'integer', Rule::in([1, 2, 3])],
            'tipo_usuario' => ['required', Rule::in(['persona', 'sucursal'])],
            'sucursal_codigo' => ['exclude_unless:tipo_usuario,sucursal', 'required', Rule::in(array_keys(User::SUCURSALES))],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ]);
        $nivel = $data['tipo_usuario'] === 'sucursal' ? 1 : (int) $data['nivel'];

        if ($user->is(Auth::user()) && $nivel !== 3) {
            return back()->withInput()->with('error', 'No podés quitarte el nivel administrador a vos mismo.');
        }

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->nivel = $nivel;
        $user->tipo_usuario = $data['tipo_usuario'];
        $user->sucursal_codigo = $data['tipo_usuario'] === 'sucursal' ? $data['sucursal_codigo'] : null;
        if ($data['password'] !== null && $data['password'] !== '') {
            $user->password = $data['password'];
        }

        $user->save();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Usuario actualizado correctamente.',
                'usuario' => $this->usuarioParaRespuesta($user),
            ]);
        }

        return redirect()->route('usuarios.index')->with('success', 'Usuario actualizado correctamente.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->is(Auth::user())) {
            $message = 'No podés eliminar tu propio usuario.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $message], 422)
                : back()->with('error', $message);
        }

        try {
            $user->delete();
        } catch (QueryException $exception) {
            $message = 'No se puede eliminar el usuario porque tiene registros asociados.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $message], 409)
                : back()->with('error', $message);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Usuario eliminado correctamente.',
                'id' => $user->id,
            ]);
        }

        return redirect()->route('usuarios.index')->with('success', 'Usuario eliminado correctamente.');
    }

    private function usuarioParaRespuesta(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'tipo_usuario' => $user->tipo_usuario ?? 'persona',
            'nivel' => $user->nivel,
            'sucursal_codigo' => $user->sucursal_codigo,
            'sucursal_nombre' => User::SUCURSALES[$user->sucursal_codigo] ?? $user->sucursal_codigo,
        ];
    }
}
