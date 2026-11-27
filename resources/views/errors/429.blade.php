@include('errors.base', [
    'code' => '429',
    'title' => 'Too many requests',
    'message' => 'You have made too many requests in a short period.',
    'hint' => 'Wait a moment and try again. Repeated automatic retries will be blocked.',
    'tone' => 'badge-amber',
    'status' => 'Rate limited',
    'showSupport' => false,
])
