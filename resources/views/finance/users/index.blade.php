@extends('layouts.vertical', ['title' => 'Usuarios'])

@section('content')
@include('finance.partials.flash')

<section class="finance-admin finance-users" aria-labelledby="users-title">
    <header class="admin-heading mb-3">
        <h1 id="users-title" class="h4 mb-0 fw-semibold">Usuarios</h1>
        <span class="admin-role" hidden>Solo propietario</span>
        <p class="text-muted mb-0">Crea cuentas de usuario y consulta quién tiene acceso. El registro público está {{ config('auth.registration_enabled') ? 'abierto' : 'cerrado' }}.</p>
    </header>

    <div class="card">
        <div class="card-header">
            <h2 class="h4 card-title mb-0"><i data-lucide="user-plus" class="me-1" aria-hidden="true"></i>Crear usuario</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('finance.users.store') }}" class="row g-3" id="finance-new-user">
                @csrf
                <div class="col-md-4">
                    <label class="form-label" for="new-user-name">Nombre</label>
                    <input id="new-user-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                           value="{{ old('name') }}" maxlength="255" required autocomplete="off"
                           @error('name') aria-invalid="true" aria-describedby="new-user-name-error" @enderror>
                    @error('name') <div id="new-user-name-error" class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="new-user-email">Correo</label>
                    <input id="new-user-email" type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                           value="{{ old('email') }}" maxlength="255" required autocomplete="off" autocapitalize="none" spellcheck="false"
                           @error('email') aria-invalid="true" aria-describedby="new-user-email-error" @enderror>
                    @error('email') <div id="new-user-email-error" class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="new-user-password">Contraseña</label>
                    <input id="new-user-password" type="password" name="password" class="form-control @error('password') is-invalid @enderror"
                           minlength="8" required autocomplete="new-password" aria-describedby="new-user-password-help @error('password') new-user-password-error @enderror"
                           @error('password') aria-invalid="true" @enderror>
                    <div id="new-user-password-help" class="form-text">Mínimo 8 caracteres.</div>
                    @error('password') <div id="new-user-password-error" class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="new-user-confirm">Confirmar contraseña</label>
                    <input id="new-user-confirm" type="password" name="password_confirmation" class="form-control"
                           minlength="8" required autocomplete="new-password">
                </div>
                <div class="col-12 d-flex flex-wrap gap-2 justify-content-end users-actions">
                    <a href="{{ route('finance.users.index') }}" class="btn btn-outline-secondary" data-ob-action="secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary" data-ob-action="primary">
                        <i data-lucide="user-plus" class="me-1" aria-hidden="true"></i>Crear usuario
                    </button>
                </div>
            </form>
            <p class="text-muted small mb-0 mt-2">
                La cuenta nueva tendrá el rol de usuario. El acceso de administrador corresponde al correo configurado en <code>FINANCE_OWNER_EMAIL</code>.
            </p>
        </div>
    </div>

    <div class="card users-list">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 id="users-list-title" class="h4 card-title mb-0">Cuentas registradas</h2>
            <span class="badge badge-soft-secondary">{{ $users->count() }} {{ $users->count() === 1 ? 'cuenta' : 'cuentas' }}</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" aria-labelledby="users-list-title">
                    <thead>
                        <tr>
                            <th scope="col">Nombre</th>
                            <th scope="col">Correo</th>
                            <th scope="col">Rol</th>
                            <th scope="col">Alta</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <th scope="row">{{ $user->name }}</th>
                                <td class="users-email">{{ $user->email }}</td>
                                <td class="users-role">
                                    @if ($user->isFinanceOwner())
                                        <span class="badge badge-soft-primary">Administrador</span>
                                    @else
                                        <span class="badge badge-soft-secondary">Usuario</span>
                                    @endif
                                </td>
                                <td class="users-created"><span class="d-none">Alta </span>{{ optional($user->created_at)->format('Y-m-d') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">Sin usuarios</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection
