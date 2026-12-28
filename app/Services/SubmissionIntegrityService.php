<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class SubmissionIntegrityService
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function normalizeRepoUrl(string $url): string
    {
        $url = strtolower(trim($url));
        $url = preg_replace('#^https?://(www\.)?#', '', $url);
        $url = rtrim((string) $url, '/');
        $url = preg_replace('/\.git$/', '', (string) $url);
        return rtrim((string) $url, '/');
    }

    public function runDuplicateChecks(int $submissionId): int
    {
        $sub = $this->db->table('project_submissions')->where('id', $submissionId)->get()->getRowArray();
        if (! $sub) {
            return 0;
        }

        $others = $this->db->table('project_submissions')
            ->where('event_id', $sub['event_id'])
            ->where('id !=', $submissionId)
            ->get()
            ->getResultArray();

        $myFiles = array_column(
            $this->db->table('submission_files')->select('file_hash')->where('submission_id', $submissionId)->get()->getResultArray(),
            'file_hash'
        );

        $myNormRepo = $this->normalizeRepoUrl($sub['github_repo_url']);
        $flagsAdded = 0;
        $now        = date('Y-m-d H:i:s');

        foreach ($others as $other) {
            // 1. Exact/Normalized Repository URL match
            if ($myNormRepo !== '' && $myNormRepo === $this->normalizeRepoUrl($other['github_repo_url'])) {
                $flagsAdded += $this->recordDuplicate(
                    (int) $sub['event_id'],
                    $submissionId,
                    (int) $other['id'],
                    'repo_url',
                    100.00,
                    'Identical repository URL: ' . $sub['github_repo_url'],
                    $now
                );
            }

            // 2. Project Title similarity
            similar_text(strtolower($sub['project_title']), strtolower($other['project_title']), $titlePct);
            if ($titlePct >= 82.0) {
                $flagsAdded += $this->recordDuplicate(
                    (int) $sub['event_id'],
                    $submissionId,
                    (int) $other['id'],
                    'project_title',
                    round($titlePct, 2),
                    'High project title similarity (' . round($titlePct, 1) . '%)',
                    $now
                );
            }

            // 3. Project Description similarity
            if (strlen($sub['project_description']) > 30 && strlen($other['project_description']) > 30) {
                similar_text(strtolower($sub['project_description']), strtolower($other['project_description']), $descPct);
                if ($descPct >= 68.0) {
                    $flagsAdded += $this->recordDuplicate(
                        (int) $sub['event_id'],
                        $submissionId,
                        (int) $other['id'],
                        'description_similarity',
                        round($descPct, 2),
                        'Similar project description (' . round($descPct, 1) . '%)',
                        $now
                    );
                }
            }

            // 4. Shared uploaded file SHA-256 hash
            if ($myFiles !== []) {
                $otherFiles = array_column(
                    $this->db->table('submission_files')->select('file_hash')->where('submission_id', $other['id'])->get()->getResultArray(),
                    'file_hash'
                );
                $intersect = array_intersect($myFiles, $otherFiles);
                if ($intersect !== []) {
                    $flagsAdded += $this->recordDuplicate(
                        (int) $sub['event_id'],
                        $submissionId,
                        (int) $other['id'],
                        'file_hash',
                        100.00,
                        'Identical uploaded file SHA-256 hash detected: ' . reset($intersect),
                        $now
                    );
                }
            }
        }

        return $flagsAdded;
    }

    protected function recordDuplicate(
        int $eventId,
        int $subId,
        int $matchedId,
        string $matchType,
        float $score,
        string $details,
        string $now
    ): int {
        $exists = $this->db->table('duplicate_detection_logs')
            ->where([
                'submission_id'         => $subId,
                'matched_submission_id' => $matchedId,
                'match_type'            => $matchType,
            ])
            ->countAllResults();

        if ($exists > 0) {
            return 0;
        }

        $this->db->table('duplicate_detection_logs')->insert([
            'event_id'              => $eventId,
            'submission_id'         => $subId,
            'matched_submission_id' => $matchedId,
            'match_type'            => $matchType,
            'similarity_score'      => $score,
            'details'               => $details,
            'review_status'         => 'pending',
            'detected_at'           => $now,
        ]);

        return 1;
    }

    /**
     * Checks GitHub repository latest commit if public GitHub URL and network/token available,
     * otherwise records manual verification guidance cleanly without fabricating results.
     */
    public function checkRepositoryPostDeadline(int $submissionId, ?string $manualCommitHash = null): array
    {
        $sub = $this->db->table('project_submissions ps')
            ->select('ps.*, r.submission_deadline')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->where('ps.id', $submissionId)
            ->get()
            ->getRowArray();

        if (! $sub) {
            return ['ok' => false, 'message' => 'Submission not found.'];
        }

        $now      = date('Y-m-d H:i:s');
        $deadline = $sub['submission_deadline'];
        $recorded = $sub['latest_commit_hash'];

        // Manual verification path
        if ($manualCommitHash !== null && trim($manualCommitHash) !== '') {
            $manualCommitHash = trim($manualCommitHash);
            $changed          = ($recorded && $recorded !== $manualCommitHash) ? 1 : 0;

            $this->db->table('repository_snapshots')->insert([
                'submission_id'                 => $submissionId,
                'repo_url'                      => $sub['github_repo_url'],
                'recorded_commit_hash'          => $recorded,
                'latest_checked_commit_hash'    => $manualCommitHash,
                'commit_message'                => 'Manual administrator verification',
                'check_method'                  => 'manual',
                'post_deadline_change_detected' => $changed,
                'checked_by'                    => session()->get('auth_user_id'),
                'checked_at'                    => $now,
                'created_at'                    => $now,
            ]);

            if ($changed) {
                $this->db->table('submission_flags')->insert([
                    'submission_id' => $submissionId,
                    'flag_type'     => 'post_deadline_commit',
                    'severity'      => 'high',
                    'description'   => "Manual verification detected commit hash mismatch (Recorded: {$recorded}, Observed: {$manualCommitHash}).",
                    'status'        => 'open',
                    'flagged_by'    => session()->get('auth_user_id'),
                    'created_at'    => $now,
                ]);
            }

            return [
                'ok'      => true,
                'changed' => (bool) $changed,
                'message' => $changed
                    ? 'Manual verification flagged a commit mismatch against the recorded submission hash.'
                    : 'Manual verification confirmed commit hash matches the recorded submission.',
            ];
        }

        // Attempt GitHub public API check if URL is github.com/owner/repo
        if (preg_match('#github\.com/([^/]+)/([^/]+)#i', $sub['github_repo_url'], $m)) {
            $owner = $m[1];
            $repo  = preg_replace('/\.git$/', '', $m[2]);
            $api   = "https://api.github.com/repos/{$owner}/{$repo}/commits?per_page=1";

            $headers = [
                'User-Agent: Drishya-EventOS-Verifier/1.0',
                'Accept: application/vnd.github+json',
            ];
            $token = (string) env('app.githubToken', '');
            if ($token !== '') {
                $headers[] = 'Authorization: Bearer ' . $token;
            }

            $ctx = stream_context_create([
                'http' => [
                    'method'  => 'GET',
                    'header'  => implode("\r\n", $headers),
                    'timeout' => 5,
                    'ignore_errors' => true,
                ],
            ]);

            $raw = @file_get_contents($api, false, $ctx);
            if ($raw !== false) {
                $json = json_decode($raw, true);
                if (is_array($json) && isset($json[0]['sha'])) {
                    $latestSha  = $json[0]['sha'];
                    $commitDate = isset($json[0]['commit']['committer']['date'])
                        ? date('Y-m-d H:i:s', strtotime($json[0]['commit']['committer']['date']))
                        : null;
                    $commitMsg  = substr((string) ($json[0]['commit']['message'] ?? ''), 0, 250);
                    $author     = substr((string) ($json[0]['commit']['author']['name'] ?? ''), 0, 120);

                    $isPostDeadline = 0;
                    if ($deadline && $commitDate && strtotime($commitDate) > strtotime($deadline)) {
                        $isPostDeadline = 1;
                    } elseif ($recorded && $recorded !== $latestSha && $deadline && time() > strtotime($deadline)) {
                        $isPostDeadline = 1;
                    }

                    $this->db->table('repository_snapshots')->insert([
                        'submission_id'                 => $submissionId,
                        'repo_url'                      => $sub['github_repo_url'],
                        'recorded_commit_hash'          => $recorded,
                        'latest_checked_commit_hash'    => $latestSha,
                        'commit_message'                => $commitMsg,
                        'commit_author'                 => $author,
                        'commit_timestamp'              => $commitDate,
                        'check_method'                  => 'github_api',
                        'post_deadline_change_detected' => $isPostDeadline,
                        'checked_by'                    => session()->get('auth_user_id'),
                        'checked_at'                    => $now,
                        'raw_metadata'                  => substr($raw, 0, 8000),
                        'created_at'                    => $now,
                    ]);

                    if ($isPostDeadline) {
                        $this->db->table('submission_flags')->insert([
                            'submission_id' => $submissionId,
                            'flag_type'     => 'post_deadline_commit',
                            'severity'      => 'high',
                            'description'   => "GitHub API detected commit {$latestSha} at {$commitDate} after deadline {$deadline}.",
                            'status'        => 'open',
                            'flagged_by'    => session()->get('auth_user_id'),
                            'created_at'    => $now,
                        ]);
                    }

                    return [
                        'ok'      => true,
                        'changed' => (bool) $isPostDeadline,
                        'message' => $isPostDeadline
                            ? "Post-deadline GitHub commit detected ({$latestSha} at {$commitDate}). Flagged for review."
                            : "GitHub API verified latest commit ({$latestSha}). No post-deadline changes detected.",
                    ];
                }
            }
        }

        return [
            'ok'      => false,
            'changed' => false,
            'message' => 'Automated GitHub API check unavailable (private repo, non-GitHub host, offline sandbox, or rate-limited). Please enter the observed commit hash manually to log verification.',
        ];
    }
}
