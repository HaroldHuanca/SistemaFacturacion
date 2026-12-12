<?php

return [
    'max_attempts' => max(1, min(65535, (int) env('ACCESS_MAX_ATTEMPTS', 5))),
    'lock_minutes' => max(1, (int) env('ACCESS_LOCK_MINUTES', 15)),
];
