@include('errors.base', [
    'code' => '408',
    'title' => 'Request timed out',
    'message' => 'The request took too long to complete.',
    'hint' => 'Check your connection and try again. If you were paying, check your bank before retrying so you do not send twice.',
    'tone' => 'badge-amber',
    'status' => 'Timeout',
    'showSupport' => true,
])
