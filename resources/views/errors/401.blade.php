@include('errors.base', [
    'code' => '401',
    'title' => 'Authentication required',
    'message' => 'You need to sign in to view this page.',
    'hint' => 'Sign in through the correct portal, or return to the NARA home page.',
    'tone' => 'badge-amber',
    'status' => 'Unauthorised',
    'showSupport' => false,
])
