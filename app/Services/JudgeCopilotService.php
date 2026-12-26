<?php

namespace App\Services;

/**
 * JudgeCopilotService
 * Blind AI assistant for judges using Gemini / OpenAI via AIProviderService.
 * Strictly strips all participant, team, and college identities before
 * summarizing projects and generating rubric scoring guidance + Q&A questions.
 */
class JudgeCopilotService
{
    private AIProviderService $ai;

    public function __construct(?AIProviderService $ai = null)
    {
        $this->ai = $ai ?? new AIProviderService();
    }

    /**
     * Generate structured blind project review and rubric guidance.
     *
     * @param array<string, mixed> $blindAssignment Anonymized submission + assignment fields only
     * @param array<int, array<string, mixed>> $criteria Configured round rubric criteria
     * @param array<int, array<string, mixed>> $files Anonymized file metadata (file_type, version_number)
     * @return array{ok: bool, copilot?: array<string, mixed>, provider?: string, model?: string, error?: string}
     */
    public function analyzeAnonymousSubmission(array $blindAssignment, array $criteria, array $files = []): array
    {
        if (! $this->ai->isConfigured()) {
            return [
                'ok'    => false,
                'error' => 'AI Copilot requires a Gemini or OpenAI API key in .env or Platform Settings.',
            ];
        }

        // Strict blind payload: never include team_name, user_name, email, or college_name
        $criteriaPayload = array_map(static fn (array $c): array => [
            'criterion_id'      => (int) $c['id'],
            'criterion_name'    => (string) $c['criterion_name'],
            'max_marks'         => (float) $c['max_marks'],
            'description'       => (string) ($c['description'] ?? ''),
            'scoring_guideline' => (string) ($c['scoring_guideline'] ?? ''),
        ], $criteria);

        $fileSummary = [];
        foreach ($files as $idx => $f) {
            $fileSummary[] = 'Document #' . ($idx + 1) . ' (' . ($f['file_type'] ?? 'file') . ' v' . (int) ($f['version_number'] ?? 1) . ')';
        }

        $blindProject = [
            'anonymous_eval_code' => (string) ($blindAssignment['anonymous_eval_code'] ?? ''),
            'round_name'          => (string) ($blindAssignment['round_name'] ?? ''),
            'project_title'       => (string) ($blindAssignment['project_title'] ?? ''),
            'project_description' => (string) ($blindAssignment['project_description'] ?? ''),
            'problem_statement'   => (string) ($blindAssignment['problem_statement'] ?? ''),
            'proposed_solution'   => (string) ($blindAssignment['proposed_solution'] ?? ''),
            'github_repo_url'     => (string) ($blindAssignment['github_repo_url'] ?? ''),
            'extra_repo_urls'     => (string) ($blindAssignment['extra_repo_urls'] ?? ''),
            'uploaded_artifacts'  => $fileSummary,
            'rubric_criteria'     => $criteriaPayload,
        ];

        $systemPrompt = "You are an objective technical hackathon Jury Copilot assisting a blind evaluator.\n"
            . "Never guess or infer participant, team, or college names.\n"
            . "Analyze the anonymous submission strictly against the provided rubric criteria.\n"
            . "Return ONLY valid JSON matching this schema:\n"
            . "{\n"
            . '  "executive_summary": "2-3 sentence crisp technical summary",' . "\n"
            . '  "key_strengths": ["strength 1", "strength 2"],' . "\n"
            . '  "technical_risks_or_gaps": ["risk or missing detail 1", "risk 2"],' . "\n"
            . '  "suggested_qa_questions": ["sharp demo verification question 1", "question 2", "question 3"],' . "\n"
            . '  "rubric_guidance": [' . "\n"
            . '    {"criterion_id": 1, "suggested_min": 0, "suggested_max": 10, "rationale": "concise evidence-based reason"}' . "\n"
            . "  ],\n"
            . '  "recommended_nomination": "None" | "Best Innovation" | "Best Technical Execution" | "Best UI/UX" | "Social Impact" | "Most Scalable Solution"' . "\n"
            . "}\n"
            . 'Clamp suggested_min and suggested_max within [0, max_marks] for each criterion_id.';

        $res = $this->ai->chatCompletion(
            $systemPrompt,
            [['role' => 'user', 'content' => json_encode($blindProject, JSON_UNESCAPED_SLASHES)]],
            ['json' => true, 'temperature' => 0.25, 'max_tokens' => 1500]
        );

        if (empty($res['ok'])) {
            return [
                'ok'    => false,
                'error' => (string) ($res['error'] ?? 'AI Copilot could not analyze the submission right now.'),
            ];
        }

        $parsed = $this->ai->extractJson((string) ($res['content'] ?? ''));
        if (! is_array($parsed) || empty($parsed['executive_summary'])) {
            return [
                'ok'    => false,
                'error' => 'AI Copilot returned an invalid analysis format. Please try again.',
            ];
        }

        $maxById = [];
        foreach ($criteria as $c) {
            $maxById[(int) $c['id']] = (float) $c['max_marks'];
        }

        $sanitizedGuidance = [];
        foreach ((array) ($parsed['rubric_guidance'] ?? []) as $item) {
            $cid = (int) ($item['criterion_id'] ?? 0);
            if (! isset($maxById[$cid])) {
                continue;
            }
            $maxMarks = $maxById[$cid];
            $sMin     = max(0.0, min($maxMarks, round((float) ($item['suggested_min'] ?? 0), 1)));
            $sMax     = max($sMin, min($maxMarks, round((float) ($item['suggested_max'] ?? $maxMarks), 1)));
            $sanitizedGuidance[] = [
                'criterion_id'  => $cid,
                'suggested_min' => $sMin,
                'suggested_max' => $sMax,
                'suggested_mid' => round(($sMin + $sMax) / 2, 1),
                'rationale'     => trim((string) ($item['rationale'] ?? '')),
            ];
        }

        $copilot = [
            'executive_summary'       => trim((string) $parsed['executive_summary']),
            'key_strengths'           => array_values(array_filter(array_map('strval', (array) ($parsed['key_strengths'] ?? [])))),
            'technical_risks_or_gaps' => array_values(array_filter(array_map('strval', (array) ($parsed['technical_risks_or_gaps'] ?? [])))),
            'suggested_qa_questions'  => array_values(array_filter(array_map('strval', (array) ($parsed['suggested_qa_questions'] ?? [])))),
            'rubric_guidance'         => $sanitizedGuidance,
            'recommended_nomination'  => trim((string) ($parsed['recommended_nomination'] ?? 'None')),
            'generated_with'          => ($res['provider'] ?? 'gemini') . ' / ' . ($res['model'] ?? ''),
        ];

        return [
            'ok'       => true,
            'copilot'  => $copilot,
            'provider' => $res['provider'] ?? 'gemini',
            'model'    => $res['model'] ?? '',
        ];
    }
}
