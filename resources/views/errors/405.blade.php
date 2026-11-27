@include('errors.base', [
    'code' => '405',
    'title' => 'Method not allowed',
    'message' => 'This address does not accept the request method used.',
    'hint' => 'Return to the previous page and use the normal form or navigation link.',
    'tone' => 'badge-amber',
    'status' => 'Not allowed',
    'showSupport' => false,
])
