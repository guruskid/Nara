@include('errors.base', [
    'code' => '413',
    'title' => 'File too large',
    'message' => 'The upload is larger than the allowed limit.',
    'hint' => 'Reduce the file size or upload a smaller PDF or image, then submit again.',
    'tone' => 'badge-amber',
    'status' => 'Too large',
    'showSupport' => false,
])
