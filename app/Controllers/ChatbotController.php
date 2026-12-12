<?php

namespace App\Controllers;

use App\Models\ChatConversationModel;
use App\Models\ChatMessageModel;
use App\Services\AIProviderService;
use App\Services\ChatbotAssistantService;
use App\Services\ChatPermissionService;
use App\Services\QrAndPdfService;

class ChatbotController extends BaseController
{
    public function ask()
    {
        $msg       = trim((string) $this->request->getPost('message'));
        $threadUid = trim((string) $this->request->getPost('thread_uid'));

        if ($msg === '') {
            return $this->jsonErr('Empty message');
        }

        $assistant = new ChatbotAssistantService();
        $result    = $assistant->handleMessage(
            $msg,
            $threadUid !== '' ? $threadUid : null,
            session_id() ?: 'guest'
        );

        if (empty($result['ok'])) {
            $code   = (string) ($result['error_code'] ?? 'error');
            $status = match ($code) {
                'rate_limited'         => 429,
                'missing_key', 'network_error', 'provider_unavailable' => 503,
                default                => 400,
            };

            return $this->jsonErr(
                (string) ($result['error'] ?? 'Unable to process your request.'),
                $status,
                [
                    'error_code' => $code,
                    'thread_uid' => $result['thread_uid'] ?? null,
                ]
            );
        }

        return $this->jsonOk([
            'message_id'    => $result['message_id'] ?? null,
            'thread_uid'    => $result['thread_uid'] ?? null,
            'thread_title'  => $result['thread_title'] ?? null,
            'reply'         => $result['reply'] ?? '',
            'response_type' => $result['response_type'] ?? 'text',
            'report_title'  => $result['report_title'] ?? null,
            'report_html'   => $result['report_html'] ?? null,
            'data_grounded' => (bool) ($result['data_grounded'] ?? false),
        ]);
    }

    public function history()
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $threadModel  = new ChatConversationModel();
        $messageModel = new ChatMessageModel();
        $aiStatus     = (new AIProviderService())->getStatus();

        $threads = $threadModel->listThreadsForActor($userId, $sessionToken, 20);
        $activeUid = trim((string) $this->request->getGet('thread_uid'));
        $activeMessages = [];

        if ($activeUid !== '') {
            $owned = $threadModel->findOwnedThread($activeUid, $userId, $sessionToken);
            if ($owned) {
                $activeMessages = $messageModel->getThreadMessages((int) $owned['id'], 40);
            }
        } elseif ($threads !== []) {
            $activeUid      = (string) $threads[0]['thread_uid'];
            $activeMessages = $messageModel->getThreadMessages((int) $threads[0]['id'], 40);
        }

        return $this->jsonOk([
            'ai_status'         => $aiStatus,
            'role'              => $actor['role'],
            'role_display'      => $actor['role_display'],
            'threads'           => $threads,
            'active_thread_uid' => $activeUid !== '' ? $activeUid : null,
            'messages'          => $activeMessages,
        ]);
    }

    public function loadThread(string $threadUid)
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $threadModel  = new ChatConversationModel();
        $messageModel = new ChatMessageModel();

        $owned = $threadModel->findOwnedThread($threadUid, $userId, $sessionToken);
        if (! $owned) {
            return $this->jsonErr('Conversation not found.', 404);
        }

        return $this->jsonOk([
            'thread'   => $owned,
            'messages' => $messageModel->getThreadMessages((int) $owned['id'], 50),
        ]);
    }

    public function newThread()
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $threadModel = new ChatConversationModel();
        $thread      = $threadModel->createThread($userId, $sessionToken, (string) ($actor['role'] ?? 'guest'), 'New Conversation');

        return $this->jsonOk([
            'thread'     => $thread,
            'thread_uid' => $thread['thread_uid'],
        ]);
    }

    public function exportReportPdf(int $messageId)
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $messageModel = new ChatMessageModel();
        $record       = $messageModel->findOwnedReportMessage($messageId, $userId, $sessionToken);

        if (! $record || empty($record['report_html'])) {
            return $this->response->setStatusCode(404)->setBody('Report not found or access denied.');
        }

        $title = (string) ($record['report_title'] ?: 'Drishya EventOS AI Report');
        $html  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>'
            . 'body{font-family:"DejaVu Sans",sans-serif;font-size:11px;color:#0f172a;margin:20px;}'
            . '.rpt-header{border-bottom:2px solid #2563eb;padding-bottom:8px;margin-bottom:14px;}'
            . '.rpt-brand{font-size:10px;text-transform:uppercase;color:#2563eb;font-weight:bold;letter-spacing:0.6px;}'
            . '.rpt-title{margin:4px 0;font-size:16px;color:#0f172a;}'
            . '.rpt-meta{font-size:10px;color:#64748b;}'
            . '.rpt-cards{margin-bottom:14px;}'
            . '.rpt-card{display:inline-block;width:22%;border:1px solid #cbd5e1;border-radius:6px;padding:8px;margin:0 6px 8px 0;background:#f8fafc;vertical-align:top;}'
            . '.rpt-card-label{font-size:9px;color:#64748b;text-transform:uppercase;}'
            . '.rpt-card-val{font-size:14px;font-weight:bold;color:#0f172a;margin-top:2px;}'
            . '.rpt-section{margin-top:12px;}'
            . '.rpt-section h4{margin:0 0 6px;font-size:12px;color:#1e293b;border-left:3px solid #2563eb;padding-left:6px;}'
            . '.rpt-table{width:100%;border-collapse:collapse;margin-top:4px;font-size:10px;}'
            . '.rpt-table th,.rpt-table td{border:1px solid #cbd5e1;padding:5px 6px;text-align:left;}'
            . '.rpt-table th{background:#f1f5f9;font-weight:bold;}'
            . '.rpt-empty{color:#64748b;font-style:italic;margin:4px 0;}'
            . '</style></head><body>'
            . $record['report_html']
            . '</body></html>';

        $slug = url_title($title, '-', true) ?: 'ai-report';

        return (new QrAndPdfService())->streamPdf($html, $slug . '.pdf', 'A4', 'portrait', true);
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
