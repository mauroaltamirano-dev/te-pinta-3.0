<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Queries\SalesStockQuery;
use Illuminate\Http\JsonResponse;

final class SalesStockController
{
    public function __invoke(SalesStockQuery $stock): JsonResponse
    {
        return response()->json(['data' => $stock->execute()], headers: ['Cache-Control' => 'private, no-store']);
    }
}
