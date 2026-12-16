@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        @if (session('undo_delete') && auth()->user()?->can('finance.owner'))
            @php($undoDelete = session('undo_delete'))
            <form method="POST" action="{{ route('finance.security.undo-delete', $undoDelete['token']) }}" class="d-inline-block ms-2">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-success" data-ob-action="secondary">
                    {{ $undoDelete['label'] ?? 'Deshacer' }}
                </button>
            </form>
            <small class="text-muted ms-1">Disponible por 2 minutos.</small>
        @endif
        @if (session('backup_download') && auth()->user()?->can('finance.owner'))
            @php($backupDownload = session('backup_download'))
            <a
                href="{{ route('finance.security.backups.download', ['type' => $backupDownload['type'], 'filename' => $backupDownload['name']]) }}"
                class="btn btn-sm btn-outline-success ms-2" data-ob-action="secondary"
            >
                Descargar ahora
            </a>
        @endif
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if (session('warning'))
    <div class="alert alert-warning alert-dismissible fade show" role="alert">
        <i data-lucide="alert-triangle" class="me-1"></i>{{ session('warning') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <strong>Revisa estos datos:</strong>
        <ul class="mb-0 mt-2">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif
