<?php

namespace App\Http\Controllers;

use App\Models\AiAnalysisReport;
use App\Models\SocialMediaAccount;
use App\Services\AI\AiAnalysisService;
use App\Services\SocialMedia\InstagramDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InstagramAnalyzerController extends Controller
{
    public function analyzer(Request $request, InstagramDataService $data, AiAnalysisService $ai): View
    {
        $id = $request->validate(['analysis' => ['sometimes', 'required', 'integer', 'min:1']])['analysis'] ?? null;
        $report = $id ? AiAnalysisReport::where('analysis_type', 'instagram')->with('account')->findOrFail($id) : null;
        $aiProvider = (string) config('services.ai.provider');
        $configError = $data->configurationError((string) config('services.instagram.provider'))
            ?? ($ai->configured($aiProvider, (string) config("services.{$aiProvider}.model")) ? null : 'Provider AI belum dikonfigurasi.');
        $history = AiAnalysisReport::where('analysis_type', 'instagram')->with('account')->latest('id')->limit(5)->get();

        return view('instagram.analyzer', compact('report', 'history', 'configError'));
    }

    public function analytics(Request $request): View
    {
        $accounts = SocialMediaAccount::where('platform', 'instagram')->orderBy('username')->get();
        $id = $request->validate(['account' => ['sometimes', 'required', 'integer', 'min:1']])['account'] ?? $accounts->first()?->id;
        $account = $id ? $accounts->firstWhere('id', (int) $id) : null;
        $report = $account?->reports()->whereNotNull('input_summary->statistics')->latest('id')->first();

        return view('instagram.analytics', compact('accounts', 'account', 'report'));
    }

    public function reports(?int $id = null): View
    {
        $query = AiAnalysisReport::where('analysis_type', 'instagram')->with('account');
        $report = $id ? (clone $query)->findOrFail($id) : null;
        $history = $report ? null : $query->latest('id')->paginate(15);

        return view('instagram.reports', compact('report', 'history'));
    }
}
