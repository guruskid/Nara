@include('errors.base', [
    'code' => '504',
    'title' => 'Upstream timeout',
    'message' => 'A payment provider or upstream service did not respond in time.',
    'hint' => 'Check the payment status before retrying. If a transfer was made, do not send another one until the status is confirmed.',
    'tone' => 'badge-red',
    'status' => 'Gateway timeout',
    'showSupport' => true,
])
