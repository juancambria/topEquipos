<?php

return [
    'ip' => env('LEXMARK_PRINTER_IP'),
    'port' => (int) env('LEXMARK_PRINTER_PORT', 9100),
    'timeout' => (float) env('LEXMARK_PRINTER_TIMEOUT', 8),
];
