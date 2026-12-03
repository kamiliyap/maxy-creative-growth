<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyzeInstagramRequest;
use App\Jobs\FetchInstagramDataJob;
use App\Models\SocialMediaAccount;
use App\Services\AI\AiAnalysisService;
use App\Services\SocialMedia\InstagramDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InstagramController extends Controller
{
    public function analyze(AnalyzeInstagramRequest $request, InstagramDataService $data, AiAnalysisService $ai): JsonResponse
    {
        $input = $request->validated();
        $source = (string) config('services.instagram.provider');
        $provider = (string) config('services.ai.provider');
        $model = (string) config("services.{$provider}.model");
        $error = $data->configurationError($source)
            ?? ($ai->configured($provider, $model) ? null : 'Provider AI belum dikonfigurasi.');
        if ($error) {
            return response()->json(['success' => false, 'message' => $error, 'data' => null], 503);
        }

        $report = DB::transaction(function () use ($input, $source, $provider, $model) {
            $username = $input['username'];
            $account = SocialMediaAccount::firstOrCreate(
                ['platform' => 'instagram', 'username' => $username],
                ['profile_url' => "https://www.instagram.com/{$username}/"],
            );
            $end = now()->utc()->startOfSecond();
            $report = $account->reports()->create([
                'analysis_type' => 'instagram', 'period_start' => $end->copy()->subDays((int) ($input['days'] ?? 90)), 'period_end' => $end,
                'input_summary' => ['source' => $source, 'limit' => (int) ($input['limit'] ?? 30)],
                'status' => 'pending', 'stage' => 'queued', 'ai_provider' => $provider, 'ai_model' => $model,
            ]);

            FetchInstagramDataJob::dispatch($report->id)->onQueue('instagram')->afterCommit();

            return $report;
        });

        return response()->json(['success' => true, 'data' => ['analysis_id' => $report->id, 'status' => 'pending']], 202)
            ->header('Location', route('instagram.api.analysis', $report->id));
    }

    public function accounts(Request $request): JsonResponse
    {
        return $this->page(SocialMediaAccount::where('platform', 'instagram')->orderBy('username')->paginate($this->perPage($request)));
    }

    public function show(int $id): JsonResponse
    {
        $account = $this->account($id);
        $snapshot = $account->metrics()->where('source', $account->data_source)->latest('recorded_date')->first();

        return response()->json(['success' => true, 'data' => ['account' => $account, 'latest_snapshot' => $snapshot]]);
    }

    public function posts(int $id, Request $request): JsonResponse
    {
        return $this->page($this->account($id)->posts()->with('latestMetric')->latest('published_at')->orderByDesc('id')->paginate($this->perPage($request)));
    }

    public function analytics(int $id): JsonResponse
    {
        $report = $this->account($id)->reports()->whereNotNull('input_summary->statistics')->latest('id')->first();

        return response()->json(['success' => true, 'data' => $report?->input_summary]);
    }

    public function reports(int $id, Request $request): JsonResponse
    {
        return $this->page($this->account($id)->reports()->latest('id')->paginate($this->perPage($request), [
            'id', 'account_id', 'period_start', 'period_end', 'status', 'stage', 'total_posts_analyzed', 'analyzed_at',
        ]));
    }

    private function account(int $id): SocialMediaAccount
    {
        return SocialMediaAccount::where('platform', 'instagram')->findOrFail($id);
    }

    private function perPage(Request $request): int
    {
        return (int) ($request->validate(['per_page' => ['sometimes', 'required', 'integer', 'between:1,50']])['per_page'] ?? 15);
    }

    private function page($page): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $page->items(), 'meta' => [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]]);
    }
}
