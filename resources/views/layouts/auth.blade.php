@php
    $financeAppearance = config('finance.orbita_enabled') && request()->routeIs('login');
@endphp
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark" class="topbar-light sidebar-light">

<head>
    @include('layouts.partials/title-meta', ['title' => $title])
    @include('layouts.partials/head-css')
</head>

<body>

    <div class="account-pages min-vh-100 d-flex align-items-center py-4">
        <div class="container">
            @includeWhen($financeAppearance, 'layouts.partials.appearance-picker')
            <div class="row justify-content-center">
                @yield('content')
            </div>
        </div>
    </div>

    @include('layouts.partials/vendor-scripts')

</body>

</html>
