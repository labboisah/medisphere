@include('errors.page', [
    'status' => $exception->getStatusCode(),
    'title' => 'Your request could not be completed.',
    'message' => 'The page may have moved, or you may not have permission to view it.',
])
