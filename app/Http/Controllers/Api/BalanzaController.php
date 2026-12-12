<?php

namespace App\Http\Controllers\Api;

use App\Domain\Pesaje\BalanzaService;
use Illuminate\Http\JsonResponse;

class BalanzaController
{
    public function __invoke(BalanzaService $balanza): JsonResponse
    {
        return response()->json($balanza->leer(), 200, ['Cache-Control' => 'private, no-store']);
    }
}
