<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\UpdateTimezoneRequest;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Support\ApiErrorCode;

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $result = DB::transaction(function () use ($request) {

            $user = User::create($request->validated());

            $categories = [
                'Estudos',
                'Trabalho',
                'Saúde',
                'Atividade física',
                'Pessoal',
                'Família',
                'Finanças',
                'Casa',
                'Espiritualidade',
                'Compras',
            ];

            foreach ($categories as $category) {
                $user->categories()->create([
                    'name' => $category,
                    'is_system' => true,
                    'is_active' => true,
                ]);
            }

            $token = $user->createToken('determinapp')->plainTextToken;

            return [
                'user' => $user,
                'token' => $token,
            ];
        });

        return response()->json([
            'message' => 'Usuário cadastrado com sucesso.',
            'data' => [
                'user' => $result['user'],
                'token' => $result['token'],
            ],
        ], 201);
    }

    public function login(LoginRequest $request)
    {
        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'code' => ApiErrorCode::InvalidCredentials->value,
                'message' => 'E-mail ou senha inválidos.',
                'errors' => null,
            ], 401);
        }

        $token = $user->createToken('determinapp')->plainTextToken;

        return response()->json([
            'message' => 'Login realizado com sucesso.',
            'data' => [
                'user' => $user,
                'token' => $token,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout realizado com sucesso.',
            'data' => null,
        ]);
    }

    public function updateTimezone(UpdateTimezoneRequest $request)
    {
        $user = $request->user();

        $user->timezone = $request->validated()['timezone'];

        $user->save();

        return response()->json([
            'message' => 'Fuso horário atualizado com sucesso.',
            'data' => [
                'timezone' => $user->timezone,
            ],
        ]);
    }
}
