@include('errors.page', [
    'status' => $exception->getStatusCode(),
    'title' => 'MediSphere is having trouble.',
    'message' => 'Something went wrong on our end. Please try again in a few minutes.',
])
