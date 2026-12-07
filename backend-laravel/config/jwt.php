<?php

return [
    'secret' => (string) env('JWT_SECRET', ''),
    'issuer' => (string) env('JWT_ISSUER', 'absensi-qr-auth'),
    'audience' => (string) env('JWT_AUDIENCE', 'absensi-qr-clients'),
    'ttl_minutes' => (int) env('JWT_TTL_MINUTES', 1440),
];
