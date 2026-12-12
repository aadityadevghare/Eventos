<?php

namespace App\Controllers;

class ChatbotController extends BaseController
{
    public function ask()
    {
        $msg  = trim((string) $this->request->getPost('message'));
        $role = $this->currentRole() ?: 'all';

        if ($msg === '') {
            return $this->jsonErr('Empty message');
        }

        $lower = strtolower($msg);
        $faqs  = [];

        try {
            $faqs = $this->db->table('chatbot_faqs')
                ->where('is_active', 1)
                ->groupStart()
                    ->where('role_scope', 'all')
                    ->orWhere('role_scope', $role)
                ->groupEnd()
                ->orderBy('sort_order', 'ASC')
                ->get()
                ->getResultArray();
        } catch (\Throwable $e) {
            return $this->jsonOk(['reply' => 'Welcome to Drishya EventOS! Sign in or register to explore active hackathons and events.']);
        }

        $bestScore = 0;
        $bestFaq   = null;

        foreach ($faqs as $f) {
            $score = 0;
            $kwArr = array_filter(array_map('trim', explode(',', strtolower((string) $f['keywords']))));
            foreach ($kwArr as $kw) {
                if ($kw !== '' && str_contains($lower, $kw)) {
                    $score += 3;
                }
            }
            $qWords = preg_split('/\s+/', strtolower((string) $f['question'])) ?: [];
            foreach ($qWords as $w) {
                if (strlen($w) >= 4 && str_contains($lower, $w)) {
                    $score += 1;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestFaq   = $f;
            }
        }

        if ($bestFaq && $bestScore >= 2) {
            $reply = $bestFaq['answer'];
        } elseif (str_contains($lower, 'event') || str_contains($lower, 'deadline') || str_contains($lower, 'schedule')) {
            $openEvents = $this->db->table('events')
                ->select('title, registration_deadline, start_date, status')
                ->where('deleted_at IS NULL', null, false)
                ->whereIn('status', ['registration_open', 'upcoming', 'ongoing', 'evaluation'])
                ->limit(3)
                ->get()
                ->getResultArray();

            if ($openEvents !== []) {
                $lines = array_map(
                    static fn ($e) => $e['title'] . ' (' . ucwords(str_replace('_', ' ', $e['status'])) . ', starts ' . date('d M', strtotime($e['start_date'])) . ')',
                    $openEvents
                );
                $reply = 'Active Events: ' . implode(' | ', $lines) . '.';
            } else {
                $reply = 'No open events are scheduled right now. Check the Events tab for updates.';
            }
        } else {
            $reply = 'I can help with Registration & Teams, KYC uploads, Project Submissions & Deadlines, Anonymous Evaluation, Lab Seating, QR Event Passes, and Certificate Verification. Try asking about any of those topics!';
        }

        try {
            $this->db->table('chatbot_conversations')->insert([
                'user_id'        => $this->currentUserId() ?: null,
                'session_token'  => session_id() ?: 'guest',
                'user_role'      => $role,
                'user_message'   => $msg,
                'bot_reply'      => $reply,
                'matched_faq_id' => $bestFaq['id'] ?? null,
                'created_at'     => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
        }

        return $this->jsonOk(['reply' => $reply]);
    }

    public function manage(): string
    {
        $faqs = $this->db->table('chatbot_faqs')->orderBy('sort_order', 'ASC')->orderBy('id', 'DESC')->get()->getResultArray();

        return $this->render('chatbot/manage', [
            'pageTitle'    => 'Chatbot Knowledge Base (FAQs)',
            'pageSubtitle' => 'Manage role-aware questions, keywords, and automated answers',
            'faqs'         => $faqs,
        ]);
    }

    public function storeFaq()
    {
        $question = trim((string) $this->request->getPost('question'));
        $answer   = trim((string) $this->request->getPost('answer'));
        if ($question === '' || $answer === '') {
            return redirect()->back()->with('error', 'Question and answer are required.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('chatbot_faqs')->insert([
            'category'   => trim((string) ($this->request->getPost('category') ?: 'General')),
            'role_scope' => (string) ($this->request->getPost('role_scope') ?: 'all'),
            'question'   => $question,
            'keywords'   => trim((string) $this->request->getPost('keywords')),
            'answer'     => $answer,
            'sort_order' => (int) ($this->request->getPost('sort_order') ?: 10),
            'is_active'  => 1,
            'created_by' => $this->currentUserId(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return redirect()->to(base_url('chatbot/manage'))->with('success', 'Chatbot FAQ added.');
    }

    public function deleteFaq(int $id)
    {
        $this->db->table('chatbot_faqs')->where('id', $id)->delete();
        return redirect()->to(base_url('chatbot/manage'))->with('success', 'FAQ removed.');
    }
}
