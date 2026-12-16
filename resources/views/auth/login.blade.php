@extends('layouts.auth', ['title' => 'Iniciar sesión'])

@section('content')
<div class="col-xl-5 col-lg-6 col-md-8 finance-login">
     <div class="card auth-card border-0 shadow-lg">
          @if (config('finance.orbita_enabled'))
               <div class="finance-login-art" hidden>
                    <a class="finance-login-brand" href="{{ route('finance.dashboard') }}">
                         @include('layouts.partials.orbita-mark')
                         Finanzas
                    </a>
                    <svg class="finance-planet" viewBox="0 0 440 390" fill="none" aria-hidden="true">
                         <defs>
                              <radialGradient id="planet-light" cx=".26" cy=".16" r=".88">
                                   <stop stop-color="#f0f1f2"/>
                                   <stop offset=".48" stop-color="#94979d"/>
                                   <stop offset=".83" stop-color="#393c42"/>
                                   <stop offset="1" stop-color="#202226"/>
                              </radialGradient>
                              <clipPath id="planet-edge"><circle r="116"/></clipPath>
                         </defs>
                         <g transform="translate(220 195) rotate(-24)">
                              <g stroke="#fff" stroke-opacity=".22">
                                   <circle r="162" stroke-dasharray="2 6"/>
                                   <circle r="144"/>
                                   <ellipse rx="226" ry="65"/>
                              </g>
                              <circle r="116" fill="url(#planet-light)"/>
                              <g clip-path="url(#planet-edge)" stroke="#191b20" stroke-width="1.4">
                                   @for ($i = -28; $i <= 28; $i++)
                                        <path d="M-118 {{ $i * 4.4 }} q118 66 236 0"/>
                                   @endfor
                              </g>
                              <path d="M-226 0a226 65 0 0 0 452 0" stroke="#fafafa" stroke-width="1.8"/>
                              <circle cx="164" cy="44.7" r="9" fill="var(--ob-accent)"/>
                              <circle cy="-144" r="4" fill="#fafafa"/>
                              <circle cx="-144" r="3" fill="#fafafa"/>
                         </g>
                    </svg>
                    <span><i data-lucide="lock-keyhole"></i> Acceso privado</span>
               </div>
          @endif
          <div class="card-body">
               <div class="p-3 p-md-4">
                    <div class="mx-auto mb-4 auth-logo text-center">
                         <a class="logo-dark text-decoration-none" href="{{ route('finance.dashboard') }}">
                              <span class="fw-bold fs-3 text-primary">Finanzas</span>
                         </a>
                         <a class="logo-light text-decoration-none" href="{{ route('finance.dashboard') }}">
                              <span class="fw-bold fs-3 text-white">Finanzas</span>
                         </a>
                    </div>

                    <div class="text-center">
                         <h3 class="fw-bold fs-22">Bienvenido</h3>
                         <p class="text-muted mt-1 mb-4">Entra para revisar tus ingresos, egresos, cortes y recordatorios.</p>
                    </div>

                    <div class="p-0 p-md-3">
                         <form method="POST" action="{{ route('login') }}" class="authentication-form">
                              @csrf

                              @if ($errors->any())
                                   <div class="alert alert-danger" role="alert" id="login-errors">
                                        <strong>No pudimos iniciar sesión.</strong>
                                        <ul class="mb-0 ps-3">
                                             @foreach ($errors->all() as $error)
                                                  <li>{{ $error }}</li>
                                             @endforeach
                                        </ul>
                                   </div>
                              @endif

                              <div class="mb-4">
                                   <label class="form-label" for="emailaddress">Correo</label>
                                   <div class="position-relative w-100">
                                        <input class="form-control form-control-lg rounded pe-5 @error('email') is-invalid @enderror" type="email" name="email" id="emailaddress" @error('email') aria-invalid="true" aria-describedby="login-errors" @enderror value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="tu@correo.com">
                                        <p class="text-muted p-0 position-absolute end-0 top-50 border-0 fs-4 translate-middle-y me-2 mb-0">
                                             <i data-lucide="mail" aria-hidden="true"></i>
                                        </p>
                                   </div>
                              </div>

                              <div class="mb-4">
                                   <label class="form-label" for="password">Contraseña</label>
                                   <div class="position-relative w-100">
                                        <input class="form-control form-control-lg rounded pe-5 @error('password') is-invalid @enderror" type="password" required id="password" name="password" @error('password') aria-invalid="true" aria-describedby="login-errors" @enderror autocomplete="current-password" placeholder="Tu contraseña">
                                        <button class="btn text-muted p-0 position-absolute end-0 top-50 border-0 fs-4 translate-middle-y me-2" type="button" id="toggle-password" aria-label="Mostrar contraseña" aria-pressed="false">
                                             <i data-lucide="eye" aria-hidden="true"></i>
                                             <i data-lucide="eye-off" class="d-none" aria-hidden="true"></i>
                                        </button>
                                   </div>
                              </div>

                              <div class="mb-3">
                                   <div class="form-check">
                                        <input class="form-check-input" id="checkbox-signin" type="checkbox" name="remember" value="1">
                                        <label class="form-check-label" for="checkbox-signin">Mantener sesión iniciada</label>
                                   </div>
                              </div>

                              <div class="text-center d-grid">
                                   <button class="btn btn-primary d-flex align-items-center justify-content-center gap-1 fw-medium" type="submit">
                                        <i class="fs-18" data-lucide="log-in"></i> Entrar
                                   </button>
                              </div>
                         </form>
                    </div>

                    <p class="text-muted text-center mt-3 mb-0">Sistema privado de control financiero personal.</p>
               </div>
          </div>
     </div>
</div>
@endsection

@section('scripts')
<script>
     document.addEventListener('DOMContentLoaded', function () {
          const toggle = document.getElementById('toggle-password');
          const password = document.getElementById('password');

          if (! toggle || ! password) {
               return;
          }

          toggle.addEventListener('click', function () {
               const showing = password.type === 'text';

               password.type = showing ? 'password' : 'text';
               toggle.setAttribute('aria-pressed', showing ? 'false' : 'true');
               toggle.setAttribute('aria-label', showing ? 'Mostrar contraseña' : 'Ocultar contraseña');
               toggle.firstElementChild.classList.toggle('d-none', !showing);
               toggle.lastElementChild.classList.toggle('d-none', showing);
          });
     });
</script>
@endsection
