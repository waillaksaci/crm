<?php

namespace App\Http\Requests;

use App\Enums\DealStage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyMeetingNotesRequest extends FormRequest
{
    /**
     * Unlike the other requests in this directory, this one authorizes rather
     * than deferring to the controller: it is the only write path in the
     * feature, so nothing should be able to reach validation without owning
     * the deal. The won/lost freeze is a separate ability, checked against the
     * locked row in ApplyMeetingNotes.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('deal')) ?? false;
    }

    /**
     * Every field here is user input. The suggestions were only ever a
     * default in a form the user could edit, so none of it is trusted
     * because a model proposed it.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'notes' => ['required', 'string', 'max:'.config('meeting-notes.max_notes_length')],

            // The deal as the user saw it. ApplyMeetingNotes compares these
            // against the locked row to spot a deal that moved on meanwhile.
            'seen_stage' => ['required', Rule::enum(DealStage::class)],
            'seen_stage_changed_at' => ['nullable', 'date'],

            // Editable fields are validated only where the row was ticked: an
            // unticked row is ignored, so a blank field in one is not an
            // error the user should have to fix.
            'stage_changes' => ['sometimes', 'array'],
            'stage_changes.*.accepted' => ['sometimes', 'boolean'],
            'stage_changes.*.to' => ['nullable', 'required_with:stage_changes.*.accepted', Rule::enum(DealStage::class)],

            'budget_changes' => ['sometimes', 'array'],
            'budget_changes.*.accepted' => ['sometimes', 'boolean'],
            'budget_changes.*.amount' => ['nullable', 'required_with:budget_changes.*.accepted', 'numeric', 'gt:0'],

            'next_steps' => ['sometimes', 'array'],
            'next_steps.*.accepted' => ['sometimes', 'boolean'],
            // Matches the body cap on a directly logged activity.
            'next_steps.*.body' => ['nullable', 'required_with:next_steps.*.accepted', 'string', 'max:2000'],
            'next_steps.*.due_at' => ['nullable', 'date'],
        ];
    }
}
