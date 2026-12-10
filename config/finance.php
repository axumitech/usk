<?php

return [
    'currencies' => ['USD', 'CDF'], // Existing minor-unit ledger: two decimal places; no implicit conversion.
    'methods' => ['cash', 'bank_transfer', 'other'],
    // Contrôle à quatre yeux (SEC-V04) : la confirmation d'un versement et l'autorisation d'un remboursement exigent un autre agent.
    'dual_control' => (bool) env('FINANCE_DUAL_CONTROL', false),
    'max_import_rows' => 500,
];
