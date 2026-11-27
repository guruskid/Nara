@include('errors.base', [
    'code' => '501',
    'title' => 'Not implemented',
    'message' => 'This operation is not available on this deployment.',
    'hint' => 'Return to the home page or contact support if you need this capability.',
    'tone' => 'badge-amber',
    'status' => 'Not implemented',
    'showSupport' => false,
])
