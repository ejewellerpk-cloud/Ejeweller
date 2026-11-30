<?php

return [
    'base_url' => env('POSTEX_BASE_URL', 'https://api.postex.pk/services/integration/api'),
    // Keep under common proxy limits so the browser does not see ERR_HTTP2_PROTOCOL_ERROR.
    'timeout'  => (int) env('POSTEX_TIMEOUT', 25),
];
