@include('errors.base', [
    'code' => '500',
    'title' => 'Something went wrong',
    'message' => 'NARA could not complete this request. The issue has been recorded.',
    'hint' => 'Try again shortly. Do not repeat a payment unless you have checked your bank and the payment request status.',
    'tone' => 'badge-red',
    'status' => 'Server error',
    'showSupport' => true,
])
