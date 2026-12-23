<?php

namespace App\Ai\Agents;

use App\Ai\Tools\Email\FetchLeadAnalyses;
use App\Ai\Tools\Email\FetchPreviousDrafts;
use App\Models\AiSetting;
use App\Models\Lead;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

class ColdEmailAgent implements Agent, HasStructuredOutput, HasTools
{
    use Promptable;

    public function __construct(
        private readonly Lead $lead,
        private readonly ?AiSetting $setting = null,
    ) {}

    public function instructions(): string
    {
        $prospectContext = $this->prospectContext();

        // If a custom system prompt is set, it fully overrides the built-in one.
        // Supported placeholders: {lead_name}, {category}, {rating}, {address}
        if ($this->setting?->custom_system_prompt) {
            $customPrompt = str_replace(
                ['{lead_name}', '{category}', '{rating}', '{address}'],
                [
                    $this->lead->title,
                    $this->lead->category ?? '',
                    $this->lead->review_rating ?? '',
                    $this->lead->address ?? '',
                ],
                $this->setting->custom_system_prompt
            );

            return $prospectContext
                ? "{$customPrompt}\n\n{$prospectContext}"
                : $customPrompt;
        }

        $business = $this->lead->business;
        $businessContext = $business ? $business->toPromptContext() : 'You are targeting B2B prospects for outreach.';

        $tone = $this->setting?->tone ?? 'professional';
        $language = $this->setting?->language ?? 'English';
        $length = $this->setting?->length ?? 'medium';
        $personalisation = $this->setting?->personalisation ?? 'medium';
        $openerStyle = $this->setting?->opener_style ?? 'question';

        $lengthGuide = match ($length) {
            'short' => '3–4 sentences',
            'long' => '6–8 sentences',
            default => '4–5 sentences',
        };

        $personGuide = match ($personalisation) {
            'high' => 'Weave in at least 2 specific details from the business profile (name, category, rating, location, website) to show deep research.',
            'low' => 'Keep the message brief and limited to essential details; when prospect research is available, use its opportunity and outreach strategy instead of adding unrelated profile facts.',
            default => 'Reference the business name and category naturally.',
        };

        $openerGuide = match ($openerStyle) {
            'question' => 'Open with a relevant question about their online presence.',
            'compliment' => 'Start with a genuine, specific compliment about their business.',
            'observation' => 'Open with an observation about a gap or opportunity you noticed.',
            'direct' => 'Get straight to the offer without a soft opener.',
        };

        $includes = [];
        if ($this->setting?->include_cta) {
            $includes[] = 'End with a clear call-to-action (book a call or reply).';
        }
        if ($this->setting?->include_ps) {
            $includes[] = 'Add a P.S. line with a bonus offer or urgency.';
        }

        $includeText = $includes ? implode(' ', $includes) : '';

        return <<<PROMPT
{$businessContext}
{$prospectContext}

You are an expert cold email copywriter representing the business above. Write cold outreach emails targeting local businesses.
Language: {$language}. Tone: {$tone}. Length: {$lengthGuide}. Personalisation: {$personGuide}.
Opener style: {$openerGuide}.
{$includeText}
When prospect research is provided, its opportunity and outreach strategy take precedence over generic profile and opener guidance.
Start your response with "Subject: [your subject]" on the first line, then a blank line, then the email body. Do NOT add placeholder text like [Name] — use the actual data provided.
PROMPT;
    }

    private function prospectContext(): string
    {
        $analysis = $this->lead->prospectAnalysis;

        if ($analysis?->status !== 'completed' || ! is_array($analysis->result)) {
            return '';
        }

        $labels = [
            'opportunity' => 'Opportunity',
            'outreach_strategy' => 'Outreach strategy',
            'company_fit' => 'Company fit',
            'contact_intel' => 'Contact intelligence',
            'competitive_intel' => 'Competitive context',
        ];
        $lines = [];
        $instructions = ['Use this completed prospect analysis as the primary basis for the email angle.'];

        foreach ($labels as $key => $label) {
            $value = $analysis->result[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $lines[] = "{$label}: ".trim($value);
            }
        }

        if (! $lines) {
            return '';
        }

        if (isset($analysis->result['opportunity']) && is_string($analysis->result['opportunity']) && trim($analysis->result['opportunity']) !== '') {
            $instructions[] = 'Make the opportunity the central reason for reaching out and connect it to a concrete benefit.';
        }

        if (isset($analysis->result['outreach_strategy']) && is_string($analysis->result['outreach_strategy']) && trim($analysis->result['outreach_strategy']) !== '') {
            $instructions[] = 'Follow the outreach strategy for the positioning, opening approach, and suggested next step.';
        }

        $instructions[] = 'Adapt the research into natural language; do not copy it verbatim.';

        return "Completed prospect analysis:\n"
            .implode("\n", $lines)
            ."\n\nHow to use this analysis: ".implode(' ', $instructions);
    }

    public function tools(): iterable
    {
        return [
            new FetchLeadAnalyses,
            new FetchPreviousDrafts,
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'subject' => $schema->string()->required(),
            'body' => $schema->string()->required(),
        ];
    }
}
