@include('errors.base', [
    'code' => '415',
    'title' => 'Unsupported file type',
    'message' => 'The uploaded file type is not supported.',
    'hint' => 'Upload a PDF, JPG, JPEG or PNG file where documents are requested.',
    'tone' => 'badge-amber',
    'status' => 'Unsupported',
    'showSupport' => false,
])
