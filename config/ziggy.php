<?php

use App\Support\Routing\CompactZiggyMergeScript;
use App\Support\Routing\CompactZiggyScript;

return [
    'output' => [
        'script' => CompactZiggyScript::class,
        'merge_script' => CompactZiggyMergeScript::class,
    ],
];
