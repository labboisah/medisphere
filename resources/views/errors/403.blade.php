@include('errors.page', [
    'status' => 403,
    'title' => 'You do not have access to this page.',
    'message' => 'Your account may not have permission to view this page. Contact your organization administrator if you need access.',
])
