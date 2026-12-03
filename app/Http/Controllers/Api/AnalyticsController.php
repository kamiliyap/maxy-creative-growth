<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsFilterRequest;
use App\Http\Resources\SocialMediaMetricResource;
use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function summary(AnalyticsFilterRequest $request): JsonResponse
    {
        return $this->respond($this->analytics->summary($request->validated()));
    }

    public function daily(AnalyticsFilterRequest $request): JsonResponse
    {
        return $this->metrics($request, 'daily');
    }

    public function monthly(AnalyticsFilterRequest $request): JsonResponse
    {
        return $this->metrics($request, 'monthly');
    }

    public function anomalies(AnalyticsFilterRequest $request): JsonResponse
    {
        return $this->metrics($request, anomaly: true);
    }

    public function growth(AnalyticsFilterRequest $request): JsonResponse
    {
        return $this->respond($this->analytics->growth($request->validated()));
    }

    public function comparison(AnalyticsFilterRequest $request): JsonResponse
    {
        return $this->respond($this->analytics->comparison($request->validated()));
    }

    private function metrics(AnalyticsFilterRequest $request, ?string $period = null, ?bool $anomaly = null): JsonResponse
    {
        $page = $this->analytics->metrics($request->validated(), $period, $anomaly)->appends($request->validated());
        $payload = SocialMediaMetricResource::collection($page)->response()->getData(true);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $payload['data'],
            'meta' => $payload['meta'],
        ]);
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'OK', 'data' => $data]);
    }
}
