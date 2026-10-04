<?php

return [
    // How long an invitation can be accepted after it is issued.
    'ttl_days' => (int) env('INVITATION_TTL_DAYS', 7),
];
