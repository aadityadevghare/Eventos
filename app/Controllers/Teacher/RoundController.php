<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;

class RoundController extends BaseController
{
    public function store(int $eventId)
    {
        $event = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $roundName = trim((string) $this->request->getPost('round_name'));
        if ($roundName === '') {
            return redirect()->back()->with('error', 'Round name is required.');
        }

        $maxNum = $this->db->table('event_rounds')->selectMax('round_number')->where('event_id', $eventId)->get()->getRowArray();
        $nextNo = (int) ($maxNum['round_number'] ?? 0) + 1;
        $now    = date('Y-m-d H:i:s');

        $isFinal = $this->request->getPost('is_final_round') ? 1 : 0;
        if ($isFinal) {
            $this->db->table('event_rounds')->where('event_id', $eventId)->update(['is_final_round' => 0]);
        }

        $this->db->table('event_rounds')->insert([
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

        $totalRounds = $this->db->table('event_rounds')->where('event_id', $eventId)->countAllResults();
        $this->db->table('events')->where('id', $eventId)->update(['total_rounds' => $totalRounds, 'updated_at' => $now]);

        $this->audit->log('round.create', 'events', "Added round {$nextNo} ({$roundName}) to event {$eventId}", 'event_rounds', $eventId);

        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Evaluation round added.');
    }

    public function update(int $roundId)
    {
        $round = $this->db->table('event_rounds')->where('id', $roundId)->get()->getRowArray();
        if (! $round) {
            return redirect()->back()->with('error', 'Round not found.');
        }

        $isFinal = $this->request->getPost('is_final_round') ? 1 : 0;
        if ($isFinal) {
            $this->db->table('event_rounds')->where('event_id', $round['event_id'])->update(['is_final_round' => 0]);
        }

        $this->db->table('event_rounds')->where('id', $roundId)->update([
            'round_name'          => trim((string) $this->request->getPost('round_name')),
            'description'         => trim((string) $this->request->getPost('description')),
            'submission_deadline' => $this->request->getPost('submission_deadline') ? date('Y-m-d H:i:s', strtotime((string) $this->request->getPost('submission_deadline'))) : $round['submission_deadline'],
            'max_marks'           => (float) ($this->request->getPost('max_marks') ?: 100),
            'weightage'           => (float) ($this->request->getPost('weightage') ?: 100),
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
        $round = $this->db->table('event_rounds')->where('id', $roundId)->get()->getRowArray();
        if (! $round) {
            return redirect()->back()->with('error', 'Round not found.');
        }

        $hasSubs = $this->db->table('project_submissions')->where('round_id', $roundId)->countAllResults();
        if ($hasSubs > 0) {
            return redirect()->back()->with('error', 'Cannot delete round because project submissions already exist for it.');
        }

        $eventId = (int) $round['event_id'];
        $this->db->table('event_rounds')->where('id', $roundId)->delete();
        $totalRounds = $this->db->table('event_rounds')->where('event_id', $eventId)->countAllResults();
        $this->db->table('events')->where('id', $eventId)->update(['total_rounds' => max(1, $totalRounds)]);

        return redirect()->to(base_url('teacher/events/manage/' . $eventId))->with('success', 'Round deleted.');
    }
}
