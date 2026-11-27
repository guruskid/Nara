@include('errors.base', [
    'code' => '422',
    'title' => 'Request could not be processed',
    'message' => 'Some of the submitted information could not be accepted.',
    'hint' => 'Go back, review the highlighted fields and submit again.',
    'tone' => 'badge-amber',
    'status' => 'Unprocessable',
    'showSupport' => false,
])
