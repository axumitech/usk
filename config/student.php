<?php

return [
    'currency' => 'USD',
    'enrollment_auto_confirmation' => env('STUDENT_ENROLLMENT_AUTO_CONFIRMATION', true),
    'enrollment_requires_first_installment' => env('STUDENT_ENROLLMENT_REQUIRES_FIRST_INSTALLMENT', true),
    // Group (when only one is possible) and compulsory courses of confirmed students are kept aligned automatically.
    'automatic_pedagogical_sync' => env('STUDENT_AUTOMATIC_PEDAGOGICAL_SYNC', true),
    'enrollment_activation_percentage' => env('STUDENT_ENROLLMENT_ACTIVATION_PERCENTAGE', 30),
    'payment_verifier' => null, // Adapter selected explicitly by the institution; no provider is assumed.
    'features' => ['dashboard_view', 'profile_view', 'courses_view', 'schedule_view', 'payments_view', 'administrative_support', 'materials_download', 'assignments_submit', 'evaluations_participate', 'results_view', 'documents_request'],
    'requires_rule' => ['materials_download', 'assignments_submit', 'evaluations_participate', 'documents_request'],
    'essential' => ['dashboard_view', 'profile_view', 'payments_view', 'administrative_support'],
    'regulated' => ['results_view', 'evaluations_participate'],
];
