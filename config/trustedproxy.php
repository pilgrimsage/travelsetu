<?php

return [

    // The load balancer or CDN in front of this server: its addresses with a comma
    // between them, or * when visitors can't reach this server any other way.
    // Without it all visitors seem to share one address, and signed links fail.
    // Leave it empty when nginx on this server hands the requests to PHP itself.
    'proxies' => env('TRUSTED_PROXIES'),

];
