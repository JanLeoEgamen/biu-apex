<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    // The one JSON shape for a finished AJAX write. The page script reads `message` for its toast;
    // never invent another shape (docs/architecture.md, convention 3).
    protected function successResponse(string $message): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $message,
        ]);
    }

    // A refused AJAX write. 404 missing record, 403 not allowed, 422 not valid.
    protected function errorResponse(string $message, int $status = 422): JsonResponse
    {
        return response()->json([
            'status' => 'failed',
            'message' => $message,
        ], $status);
    }
}
