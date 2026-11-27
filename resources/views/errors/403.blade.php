@include('errors.base', [
    'code' => '403',
    'title' => 'Access denied',
    'message' => 'You do not have permission to open this page.',
    'hint' => 'If you believe you should have access, sign in with the correct account or contact your administrator.',
    'tone' => 'badge-red',
    'status' => 'Forbidden',
    'showSupport' => true,
])
