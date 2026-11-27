@include('errors.base', [
    'code' => '502',
    'title' => 'Upstream error',
    'message' => 'A payment provider or upstream service returned an invalid response.',
    'hint' => 'Wait a moment and check the payment status before trying again. If money has left your account, do not send it twice.',
    'tone' => 'badge-red',
    'status' => 'Bad gateway',
    'showSupport' => true,
])
