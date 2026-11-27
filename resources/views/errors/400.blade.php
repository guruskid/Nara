@include('errors.base', [
    'code' => '400',
    'title' => 'Bad request',
    'message' => 'The request could not be understood. Check the address and try again.',
    'hint' => 'Make sure the link is complete and the form was submitted normally.',
    'tone' => 'badge-amber',
    'status' => 'Bad request',
    'showSupport' => false,
])
