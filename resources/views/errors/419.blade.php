@include('errors.base', [
    'code' => '419',
    'title' => 'Session expired',
    'message' => 'Your session expired or the security token is no longer valid.',
    'hint' => 'Refresh the page and submit the form again. If you were signing in, start a new sign-in.',
    'tone' => 'badge-amber',
    'status' => 'Expired',
    'showSupport' => true,
])
