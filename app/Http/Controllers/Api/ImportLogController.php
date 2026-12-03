<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

class ImportLogController extends Controller
{
    public function index(AnalyticsFilterRequest $request, AnalyticsService $analytics): JsonResponse
    {
        $page = $analytics->logs($request->validated())->appends($request->validated());
        $payload = JsonResource::collection($page)->response()->getData(true);

        return response()->json(['success' => true, 'message' => 'OK', 'data' => $payload['data'], 'meta' => $payload['meta']]);
    }
}
