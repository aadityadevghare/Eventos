<?php

namespace App\Controllers;

use App\Services\FileUploadService;
use App\Services\QrAndPdfService;

class ExpenseController extends BaseController
{
    public function index(): string
    {
        $events     = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('created_at', 'DESC')->get()->getResultArray();
        $eventId    = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $categories = $this->db->table('expense_categories')->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();

        $expenses      = [];
        $catSummary    = [];
        $totalExpenses = 0.0;

        if ($eventId > 0) {
            $expenses = $this->db->table('event_expenses ee')
                ->select('ee.*, ec.name AS category_name, u.name AS creator_name, ea.id AS attachment_id, ea.original_filename')
                ->join('expense_categories ec', 'ec.id = ee.category_id')
                ->join('users u', 'u.id = ee.created_by')
                ->join('expense_attachments ea', 'ea.expense_id = ee.id', 'left')
                ->where('ee.event_id', $eventId)
                ->where('ee.deleted_at IS NULL', null, false)
                ->orderBy('ee.expense_date', 'DESC')
                ->orderBy('ee.id', 'DESC')
                ->get()
                ->getResultArray();

            $catSummary = $this->db->table('event_expenses ee')
                ->select('ec.name AS category_name, SUM(ee.amount) AS total_amount, COUNT(ee.id) AS entry_count')
                ->join('expense_categories ec', 'ec.id = ee.category_id')
                ->where('ee.event_id', $eventId)
                ->where('ee.deleted_at IS NULL', null, false)
                ->groupBy('ee.category_id, ec.name')
                ->get()
                ->getResultArray();

            $totalExpenses = array_sum(array_map(static fn ($x) => (float) $x['amount'], $expenses));
        }

        return $this->render('expenses/index', [
            'pageTitle'     => 'Event Expense Management',
            'pageSubtitle'  => 'Record, update, attach bills/photos, and generate event-wise expense reports',
            'events'        => $events,
            'activeEventId' => $eventId,
            'categories'    => $categories,
            'expenses'      => $expenses,
            'catSummary'    => $catSummary,
            'totalExpenses' => $totalExpenses,
        ]);
    }

    public function store()
    {
        $rules = [
            'event_id'     => 'required|integer',
            'category_id'  => 'required|integer',
            'title'        => 'required|min_length[2]|max_length[180]',
            'amount'       => 'required|decimal|greater_than[0]',
            'expense_date' => 'required',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $eventId = (int) $this->request->getPost('event_id');
        $now     = date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->db->table('event_expenses')->insert([
            'event_id'     => $eventId,
            'category_id'  => (int) $this->request->getPost('category_id'),
            'title'        => trim((string) $this->request->getPost('title')),
            'description'  => trim((string) $this->request->getPost('description')),
            'amount'       => (float) $this->request->getPost('amount'),
            'expense_date' => (string) $this->request->getPost('expense_date'),
            'vendor_name'  => trim((string) $this->request->getPost('vendor_name')),
            'payment_mode' => (string) ($this->request->getPost('payment_mode') ?: 'upi'),
            'created_by'   => $this->currentUserId(),
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
        $expId = (int) $this->db->insertID();

        $bill = $this->request->getFile('bill_file');
        if ($bill && $bill->isValid() && ! $bill->hasMoved()) {
            $up = (new FileUploadService($this->db))->storePrivate($bill, 'expenses', ['png', 'jpg', 'jpeg', 'webp', 'pdf'], 8192);
            if ($up['ok']) {
                $this->db->table('expense_attachments')->insert([
                    'expense_id'        => $expId,
                    'file_path'         => $up['relative_path'],
                    'original_filename' => $up['original_name'],
                    'mime_type'         => $up['mime_type'],
                    'file_size'         => $up['file_size'],
                    'uploaded_by'       => $this->currentUserId(),
                    'created_at'        => $now,
                ]);
            }
        }
        $this->db->transComplete();

        $this->audit->log('expense.create', 'expenses', 'Recorded expense #' . $expId . ' for event #' . $eventId, 'event_expenses', $expId);
        return redirect()->to(base_url('expenses?event_id=' . $eventId))->with('success', 'Expense entry recorded.');
    }

    public function update(int $id)
    {
        $exp = $this->db->table('event_expenses')->where('id', $id)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if (! $exp) {
            return redirect()->back()->with('error', 'Expense entry not found.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('event_expenses')->where('id', $id)->update([
            'category_id'  => (int) $this->request->getPost('category_id'),
            'title'        => trim((string) $this->request->getPost('title')),
            'description'  => trim((string) $this->request->getPost('description')),
            'amount'       => (float) $this->request->getPost('amount'),
            'expense_date' => (string) $this->request->getPost('expense_date'),
            'vendor_name'  => trim((string) $this->request->getPost('vendor_name')),
            'payment_mode' => (string) ($this->request->getPost('payment_mode') ?: $exp['payment_mode']),
            'updated_by'   => $this->currentUserId(),
            'updated_at'   => $now,
        ]);

        $bill = $this->request->getFile('bill_file');
        if ($bill && $bill->isValid() && ! $bill->hasMoved()) {
            $up = (new FileUploadService($this->db))->storePrivate($bill, 'expenses', ['png', 'jpg', 'jpeg', 'webp', 'pdf'], 8192);
            if ($up['ok']) {
                $this->db->table('expense_attachments')->insert([
                    'expense_id'        => $id,
                    'file_path'         => $up['relative_path'],
                    'original_filename' => $up['original_name'],
                    'mime_type'         => $up['mime_type'],
                    'file_size'         => $up['file_size'],
                    'uploaded_by'       => $this->currentUserId(),
                    'created_at'        => $now,
                ]);
            }
        }

        $this->audit->log('expense.update', 'expenses', 'Updated expense #' . $id, 'event_expenses', $id);
        return redirect()->to(base_url('expenses?event_id=' . $exp['event_id']))->with('success', 'Expense updated.');
    }

    public function delete(int $id)
    {
        $exp = $this->db->table('event_expenses')->where('id', $id)->get()->getRowArray();
        if (! $exp) {
            return redirect()->back()->with('error', 'Expense not found.');
        }

        $this->db->table('event_expenses')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('expense.delete', 'expenses', 'Deleted expense #' . $id, 'event_expenses', $id);

        return redirect()->to(base_url('expenses?event_id=' . $exp['event_id']))->with('success', 'Expense entry deleted.');
    }

    public function viewAttachment(int $attachmentId)
    {
        $att = $this->db->table('expense_attachments')->where('id', $attachmentId)->get()->getRowArray();
        if (! $att) {
            return $this->response->setStatusCode(404)->setBody('Attachment not found.');
        }
        $fullPath = WRITEPATH . 'uploads/' . ltrim($att['file_path'], '/');
        if (! is_file($fullPath)) {
            return $this->response->setStatusCode(404)->setBody('File missing from disk.');
        }
        $mime = mime_content_type($fullPath) ?: 'application/octet-stream';
        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($att['original_filename']) . '"')
            ->setBody((string) file_get_contents($fullPath));
    }

    public function exportPdf(int $eventId)
    {
        $event = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $expenses = $this->db->table('event_expenses ee')
            ->select('ee.*, ec.name AS category_name, u.name AS creator_name')
            ->join('expense_categories ec', 'ec.id = ee.category_id')
            ->join('users u', 'u.id = ee.created_by')
            ->where('ee.event_id', $eventId)
            ->where('ee.deleted_at IS NULL', null, false)
            ->orderBy('ee.expense_date', 'ASC')
            ->get()
            ->getResultArray();

        $total = array_sum(array_map(static fn ($x) => (float) $x['amount'], $expenses));
        $html  = view('expenses/pdf_report', ['event' => $event, 'expenses' => $expenses, 'total' => $total]);
        return (new QrAndPdfService())->streamPdf($html, 'expense-report-event-' . $eventId . '.pdf', 'A4', 'portrait', true);
    }
}
