<?php

return [

    // Used in citations of student theses and capstone projects.
    'institution' => env('LIBROLINK_INSTITUTION', 'Mindoro State University – Bongabong Campus'),

    // Storage disk for full-copy PDFs: "local" (storage/app/private) or "s3".
    'records_disk' => env('LIBROLINK_RECORDS_DISK', 'local'),

    // Largest PDF a user may upload, in kilobytes (50 MB).
    'max_pdf_kb' => (int) env('LIBROLINK_MAX_PDF_KB', 51200),

    // Default number of questions a user may ask the assistant per day (FR-16).
    'daily_question_limit' => (int) env('LIBROLINK_DAILY_QUESTION_LIMIT', 20),

];
