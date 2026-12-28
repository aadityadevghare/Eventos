<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\EventModel;
use App\Models\EventRoundModel;
use App\Models\ProjectSubmissionModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class RoundController extends BaseController
{
    protected EventModel $eventModel;
    protected EventRoundModel $roundModel;
    protected ProjectSubmissionModel $submissionModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel      = new EventModel($this->db);
        $this->roundModel      = new EventRoundModel($this->db);
        $this->submissionModel = new ProjectSubmissionModel($this->db);
    }

    public function store(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $roundName = trim((string) $this->request->getPost('round_name'));
        if ($roundName === '') {
            return redirect()->back()->with('error', 'Round name is required.');
        }

        $nextNo  = $this->roundModel->getNextRoundNumber($eventId);
        $now     = date('Y-m-d H:i:s');
        $isFinal = $this->request->getPost('is_final_round') ? 1 : 0;
        if ($isFinal) {
            $this->roundModel->clearFinalFlag($eventId);
        }

        $this->roundModel->insert([
            'event_id'            => $eventId,
            'round_number'        => $nextNo,
            'round_name'          => $roundName,
            'description'         => trim((string) $this->request->getPost('description')),
            'start_date'          => $this->request->getPost('start_date') ? date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('start_date'))) : $event['start_date'],
            'end_date'            => $this->request->getPost('end_date') ? date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('end_date'))) : $event['end_date'],
            'submission_deadline' => $this->request->getPost('submission_deadline') ? date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('submission_deadline'))) : $event['end_date'],
            'max_marks'           => (float) ($this->request->getPost('max_marks') ?: 100),
            'weightage'           => (float) ($this->request->getPost('weightage') ?: 100),
            'judges_required'     => max(1, (int) ($this->request->getPost('judges_required') ?: 2)),
            'qualification_type'  => (string) ($this->request->getPost('qualification_type') ?: 'all'),
            'qualification_value' => $this->request->getPost('qualification_value') !== '' ? (float) $this->request->getPost('qualification_value') : null,
            'is_final_round'      => $isFinal,
            'rubric_id'           => $this->request->getPost('rubric_id') ? (int) $this->request->getPost('rubric_id') : null,
            'status'              => (string) ($this->request->getPost('status') ?: 'upcoming'),
            'created_at'          => $now,
            'updated_at'          => $now,
        ]);

        $totalRounds = $this->roundModel->where('event_id', $eventId)->countAllResults();
        $this->eventModel->update($eventId, ['total_rounds' => $totalRounds, 'updated_at' => $now]);

        $this->audit->log('round.create', 'events', "Added round {$nextNo} ({$roundName}) to event {$eventId}", 'event_rounds', $eventId);

        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Evaluation round added.');
    }

    public function update(int $roundId)
    {
        $round = $this->roundModel->find($roundId);
        if (! $round) {
            return redirect()->back()->with('error', 'Round not found.');
        }

        $roundName = trim((string) $this->request->getPost('round_name'));
        $maxMarks  = (float) ($this->request->getPost('max_marks') !== '' && $this->request->getPost('max_marks') !== null ? $this->request->getPost('max_marks') : 100);
        $weightage = (float) ($this->request->getPost('weightage') !== '' && $this->request->getPost('weightage') !== null ? $this->request->getPost('weightage') : 100);
        if ($roundName === '' || $maxMarks <= 0 || $weightage < 0 || $weightage > 100) {
            return redirect()->back()->with('error', 'Round name is required, max marks must be > 0, and weightage must be between 0 and 100.');
        }

        $isFinal = $this->request->getPost('is_final_round') ? 1 : 0;
        if ($isFinal) {
            $this->roundModel->clearFinalFlag((int) $round['event_id']);
        }

        $this->roundModel->update($roundId, [
            'round_name'          => $roundName,
            'description'         => trim((string) $this->request->getPost('description')),
            'submission_deadline' => $this->request->getPost('submission_deadline') ? date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('submission_deadline'))) : $round['submission_deadline'],
            'max_marks'           => $maxMarks,
            'weightage'           => $weightage,
            'judges_required'     => max(1, (int) ($this->request->getPost('judges_required') ?: 2)),
            'qualification_type'  => (string) ($this->request->getPost('qualification_type') ?: 'all'),
            'qualification_value' => $this->request->getPost('qualification_value') !== '' ? (float) $this->request->getPost('qualification_value') : null,
            'is_final_round'      => $isFinal,
            'rubric_id'           => $this->request->getPost('rubric_id') ? (int) $this->request->getPost('rubric_id') : null,
            'status'              => (string) ($this->request->getPost('status') ?: $round['status']),
            'updated_at'          => date('Y-m-d H:i:s'),
        ]);

        $this->audit->log('round.update', 'events', "Updated round ID {$roundId}", 'event_rounds', $roundId);
        return redirect()->to(base_url('teacher/events/manage/' . $round['event_id']))->with('success', 'Round configuration updated.');
    }

    public function delete(int $roundId)
    {
        $round = $this->roundModel->find($roundId);
        if (! $round) {
            return redirect()->back()->with('error', 'Round not found.');
        }

        $hasSubs = $this->submissionModel->where('round_id', $roundId)->countAllResults();
        if ($hasSubs > 0) {
            return redirect()->back()->with('error', 'Cannot delete round because project submissions already exist for it.');
        }

        $eventId = (int) $round['event_id'];
        $this->roundModel->delete($roundId);
        $totalRounds = $this->roundModel->where('event_id', $eventId)->countAllResults();
        $this->eventModel->update($eventId, ['total_rounds' => max(1, $totalRounds)]);

        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Round deleted.');
    }
}
