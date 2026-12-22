<?php

return [
    // Populate only after checking that all listed applications share one Open Platform account.
    'verified_appids' => array_filter(array_map('trim', explode(',', (string) env('CAMPUS_CHANNEL_VERIFIED_APPIDS', '')))),
];
