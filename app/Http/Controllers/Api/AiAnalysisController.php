<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiAnalysisReport;
use Illuminate\Http\JsonResponse;

class AiAnalysisController extends Controller
{
    public function show(int $id): JsonResponse
    {
        $report = AiAnalysisReport::query()->where('analysis_type', 'instagram')->with('account')->findOrFail($id);

        return response()->json(['success' => true, 'data' => $report]);
    }
}
