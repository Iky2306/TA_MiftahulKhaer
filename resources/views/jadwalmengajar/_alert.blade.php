@if (Session::get('success'))
    <div class="alert alert-success alert-dismissible" role="alert">
        <div>{{ Session::get('success') }}</div>
        <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
    </div>
@endif
@if (Session::get('warning'))
    <div class="alert alert-warning alert-dismissible" role="alert">
        <div>{{ Session::get('warning') }}</div>
        <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
    </div>
@endif
@if ($errors->any())
    <div class="alert alert-danger alert-dismissible" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
    </div>
@endif
