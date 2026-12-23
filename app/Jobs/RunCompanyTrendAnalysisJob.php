<?php

namespace App\Jobs;

use App\Ai\Agents\TrendAnalysisAgent;
use App\Models\Business;
use App\Models\TrendAnalysis;
use App\Services\Ai\AiProviderContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RunCompanyTrendAnalysisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public readonly string $topic,
        public readonly int $userId,
        public readonly Business $business,
    ) {}

    public function handle(): void
    {
        $analysis = TrendAnalysis::create([
            'user_id' => $this->userId,
            'business_id' => $this->business->getKey(),
            'topic' => $this->topic,
            'status' => TrendAnalysis::STATUS_PENDING,
            'started_at' => now(),
        ]);

        $setting = $this->business->aiSettingOrCreate();

        $result = AiProviderContext::using(
            $setting,
            fn () => (new TrendAnalysisAgent($this->topic, $this->business))->prompt(
                "Analyze market trends for: {$this->topic}",
                provider: $setting->provider,
                model: $setting->model,
                timeout: $setting->timeout ?? 120,
            )
        );

        $analysis->update([
            'status' => TrendAnalysis::STATUS_COMPLETED,
            'result' => $result->toArray(),
            'provider' => $result->meta->provider,
            'model' => $result->meta->model,
            'completed_at' => now(),
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('RunCompanyTrendAnalysisJob failed', [
            'topic' => $this->topic,
            'error' => $e->getMessage(),
        ]);

        TrendAnalysis::where('user_id', $this->userId)
            ->where('business_id', $this->business->getKey())
            ->where('topic', $this->topic)
            ->where('status', TrendAnalysis::STATUS_PENDING)
            ->update([
                'status' => TrendAnalysis::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);
    }
}
