<?php

namespace App\Observers;

use App\Models\Lead;

class LeadObserver
{
    /**
     * Stand in for the cascade a polymorphic foreign key cannot provide.
     */
    public function deleting(Lead $lead): void
    {
        $lead->activities()->delete();
    }
}
