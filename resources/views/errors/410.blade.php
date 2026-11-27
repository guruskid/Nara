@include('errors.base', [
    'code' => '410',
    'title' => 'Link expired',
    'message' => 'This link or payment request is no longer available.',
    'hint' => 'Ask the recipient for a new payment request or use the original management link if you are the recipient.',
    'tone' => 'badge-amber',
    'status' => 'Gone',
    'showSupport' => false,
])
