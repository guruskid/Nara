@include('errors.base', [
    'code' => '503',
    'title' => 'Service temporarily unavailable',
    'message' => 'NARA is undergoing maintenance or is temporarily unavailable.',
    'hint' => 'Existing payment pages and settlements continue to be processed where possible. Check back shortly or contact support.',
    'tone' => 'badge-amber',
    'status' => 'Unavailable',
    'showSupport' => true,
])
