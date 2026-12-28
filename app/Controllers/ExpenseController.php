<?php

namespace App\Controllers;

use App\Models\EventModel;
use App\Models\ExpenseModel;
use App\Services\FileUploadService;
use App\Services\QrAndPdfService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ExpenseController extends BaseController
{
    protected EventModel $eventModel;
    protected ExpenseModel $expenseModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel   = new EventModel($this->db);
        $this->expenseModel = new ExpenseModel($this->db);
    }

    public function index(): string
    {
        $events     = $this->eventModel->getAllActiveEvents();
        $eventId    = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $categories = $this->expenseModel->getActiveCategories();

        $expenses      = [];
        $catSummary    = [];
        $totalExpenses = 0.0;

        if ($eventId > 0) {
            $expenses      = $this->expenseModel->getByEvent($eventId);
            $catSummary    = $this->expenseModel->getCategorySummaryByEvent($eventId);
            $totalExpenses = array_sum(array_map(static fn ($x) => (float) $x['amount'], $expenses));
        }

        return $this->appTemplate('expenses/index', [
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
        $expId = (int) $this->expenseModel->insert([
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
        ], true);

        $bill = $this->request->getFile('bill_file');
        if ($bill && $bill->isValid() && ! $bill->hasMoved()) {
            $uploadSvc = new FileUploadService($this->db);
            $up        = $uploadSvc->storePrivate($bill, 'expenses', ['png', 'jpg', 'jpeg', 'webp', 'pdf'], 8192);
            if ($up['ok']) {
                $this->expenseModel->insertAttachment([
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
        $exp = $this->expenseModel->findActiveById($id);
        if (! $exp) {
            return redirect()->back()->with('error', 'Expense entry not found.');
        }

        $rules = [
            'category_id'  => 'required|integer',
            'title'        => 'required|min_length[2]|max_length[180]',
            'amount'       => 'required|decimal|greater_than[0]',
            'expense_date' => 'required',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $now = date('Y-m-d H:i:s');
        $this->expenseModel->update($id, [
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
            $uploadSvc = new FileUploadService($this->db);
            $up        = $uploadSvc->storePrivate($bill, 'expenses', ['png', 'jpg', 'jpeg', 'webp', 'pdf'], 8192);
            if ($up['ok']) {
                $oldAtts = $this->db->table('expense_attachments')->where('expense_id', $id)->get()->getResultArray();
                foreach ($oldAtts as $oldAtt) {
                    $uploadSvc->deletePrivate((string) ($oldAtt['file_path'] ?? ''));
                }
                if ($oldAtts !== []) {
                    $this->db->table('expense_attachments')->where('expense_id', $id)->delete();
                }
                $this->expenseModel->insertAttachment([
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
        $exp = $this->expenseModel->find($id);
        if (! $exp) {
            return redirect()->back()->with('error', 'Expense not found.');
        }

        $attachments = $this->db->table('expense_attachments')->where('expense_id', $id)->get()->getResultArray();
        if ($attachments !== []) {
            $uploadSvc = new FileUploadService($this->db);
            foreach ($attachments as $att) {
                $uploadSvc->deletePrivate((string) ($att['file_path'] ?? ''));
            }
            $this->db->table('expense_attachments')->where('expense_id', $id)->delete();
        }

        $this->expenseModel->update($id, ['deleted_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('expense.delete', 'expenses', 'Deleted expense #' . $id, 'event_expenses', $id);

        return redirect()->to(base_url('expenses?event_id=' . $exp['event_id']))->with('success', 'Expense entry deleted.');
    }

    public function viewAttachment(int $attachmentId)
    {
        $att = $this->expenseModel->findAttachmentById($attachmentId);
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
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $expenses = $this->expenseModel->getByEvent($eventId);
        $total    = array_sum(array_map(static fn ($x) => (float) $x['amount'], $expenses));
        $html     = view('expenses/pdf_report', ['event' => $event, 'expenses' => $expenses, 'total' => $total]);
        return (new QrAndPdfService())->streamPdf($html, 'expense-report-event-' . $eventId . '.pdf', 'A4', 'portrait', true);
    }
}
