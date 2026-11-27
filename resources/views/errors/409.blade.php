@include('errors.base', [
    'code' => '409',
    'title' => 'Request conflict',
    'message' => 'This request conflicts with the current state of the record.',
    'hint' => 'Refresh the page before trying again. Do not send a second payment because of this message.',
    'tone' => 'badge-amber',
    'status' => 'Conflict',
    'showSupport' => true,
])
