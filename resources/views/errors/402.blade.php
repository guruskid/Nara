@include('errors.base', [
    'code' => '402',
    'title' => 'Payment required',
    'message' => 'This page requires a completed payment or an active billing arrangement.',
    'hint' => 'Return to your payment request or contact support if you believe this is an error.',
    'tone' => 'badge-amber',
    'status' => 'Payment required',
    'showSupport' => true,
])
