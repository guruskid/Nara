@include('errors.base', [
    'code' => '414',
    'title' => 'Address too long',
    'message' => 'The requested address is longer than the server can process.',
    'hint' => 'Open NARA from the home page and navigate to the page again.',
    'tone' => 'badge-amber',
    'status' => 'URI too long',
    'showSupport' => false,
])
