<?php

return [
    'extractor' => env('MEETING_NOTES_EXTRACTOR', 'stub'),

    // Hard cap on pasted notes. This is the input bound on every extraction,
    // so for an API-backed extractor it is also the bound on the bill.
    'max_notes_length' => (int) env('MEETING_NOTES_MAX_LENGTH', 20000),
];
