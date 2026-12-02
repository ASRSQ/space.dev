<?php

return [
    'disk' => 'task_attachments',
    'max_file_mb' => (int) env('TASK_ATTACHMENTS_MAX_FILE_MB', 25),
    'max_files_per_upload' => (int) env('TASK_ATTACHMENTS_MAX_FILES_PER_UPLOAD', 10),
    'max_total_mb' => (int) env('TASK_ATTACHMENTS_MAX_TOTAL_MB', 250),
    'categories' => ['reference' => 'Material de referência', 'documentation' => 'Documentação', 'evidence' => 'Evidência de desenvolvimento', 'deliverable' => 'Entregável', 'source' => 'Código-fonte', 'other' => 'Outros'],
    'types' => [
        'pdf' => ['application/pdf'], 'png' => ['image/png'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'webp' => ['image/webp'],
        'doc' => ['application/msword', 'application/x-ole-storage'], 'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage'], 'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], 'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'], 'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'zip' => ['application/zip', 'application/x-zip-compressed'], 'rar' => ['application/vnd.rar', 'application/x-rar', 'application/x-rar-compressed'], '7z' => ['application/x-7z-compressed'],
        'txt' => ['text/plain'], 'md' => ['text/plain'], 'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'html' => ['text/html', 'text/plain'], 'css' => ['text/plain', 'text/css'], 'js' => ['text/plain', 'application/javascript', 'text/javascript'], 'ts' => ['text/plain', 'text/typescript', 'video/mp2t'], 'json' => ['text/plain', 'application/json'], 'xml' => ['text/plain', 'text/xml', 'application/xml'], 'sql' => ['text/plain', 'application/sql'], 'php' => ['text/plain', 'text/x-php', 'application/x-php'], 'py' => ['text/plain', 'text/x-python'], 'yaml' => ['text/plain', 'application/yaml', 'text/yaml'], 'yml' => ['text/plain', 'application/yaml', 'text/yaml'],
    ],
];
