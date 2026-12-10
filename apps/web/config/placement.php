<?php

declare(strict_types=1);

return [
    // Short free-text questions rated by the AI (B3). Off by default; the objective score alone decides when off.
    'ai' => (bool) env('PLACEMENT_AI', false),
];
