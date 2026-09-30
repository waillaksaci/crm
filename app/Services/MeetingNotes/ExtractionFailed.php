<?php

namespace App\Services\MeetingNotes;

use RuntimeException;

/**
 * The extractor could not reach a verdict — the call failed, timed out, or came
 * back as an error. Distinct from an empty ExtractionResult, which means the
 * model answered and found nothing.
 *
 * Messages are deliberately generic: they reach logs and error pages, and the
 * notes that caused them are customer data.
 */
class ExtractionFailed extends RuntimeException
{
    protected function __construct(
        public readonly string $kind,
        public readonly ?int $status,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function unreachable(): self
    {
        return new self('unreachable', null, 'The extraction service could not be reached.');
    }

    public static function status(int $status): self
    {
        return new self('http_error', $status, "The extraction service returned HTTP {$status}.");
    }
}
