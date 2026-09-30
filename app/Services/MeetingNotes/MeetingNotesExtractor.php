<?php

namespace App\Services\MeetingNotes;

use App\Models\Deal;

interface MeetingNotesExtractor
{
    public function extract(string $notes, Deal $deal): ExtractionResult;
}
