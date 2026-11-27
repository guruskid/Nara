@include('errors.base', [
    'code' => '404',
    'title' => 'Page not found',
    'message' => 'The link may be incomplete, expired or no longer valid.',
    'hint' => 'Copy the full link again. Payment request links contain a long secure token; make sure every character was included.',
    'tone' => 'badge-amber',
    'status' => 'Not found',
    'showSupport' => false,
])
