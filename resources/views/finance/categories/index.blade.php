@extends('layouts.vertical', ['title' => 'Categorías'])

@section('css-after')
    @if (config('finance.orbita_enabled'))
        <link rel="stylesheet" href="{{ asset('css/finance-catalogs.css') }}?v={{ config('finance.version') }}">
    @endif
@endsection

@section('content')
@php
    // Un error al editar pertenece a su fila, incluso si el usuario cambia de ancho.
    $editing = filter_var(old('_catalog_id'), FILTER_VALIDATE_INT);
    $newValue = fn ($field, $default = null) => $editing ? $default : old($field, $default);
    $rowValue = fn ($row, $field) => $editing === $row->id ? old($field, $row->{$field}) : $row->{$field};
    $activeCount = $categories->where('is_active', true)->count();
    $inactiveCount = $categories->count() - $activeCount;
@endphp
<div class="finance-catalog catalog-categories">
@include('finance.partials.flash')
@if ($editing && $errors->any())
    <button type="button" class="btn btn-outline-primary mb-3" data-catalog-retry="{{ $editing }}">Volver a la fila en edición</button>
@endif

<div class="row align-items-center mb-3 catalog-heading">
    <div class="col-md-7">
        <h1 class="h4 mb-0 fw-semibold">Categorías</h1>
        <p class="catalog-counts mb-0" hidden>
            <span>{{ $activeCount }} {{ $activeCount === 1 ? 'activa' : 'activas' }}</span>
            <span>{{ $inactiveCount }} {{ $inactiveCount === 1 ? 'inactiva' : 'inactivas' }}</span>
        </p>
    </div>
    <div class="col-md-5 text-md-end mt-2 mt-md-0 catalog-shortcuts">
        <a hidden href="#catalog-overview" class="btn btn-outline-primary"><i data-lucide="layers" aria-hidden="true"></i>Grupos</a>
        <a hidden href="#catalog-merge" class="btn btn-outline-primary"><i data-lucide="merge" aria-hidden="true"></i>Coincidencias</a>
        <a hidden href="#catalog-edit" class="btn btn-primary"><i data-lucide="pencil" aria-hidden="true"></i>Editar catálogo</a>
        <form method="POST" action="{{ route('finance.categories.apply-colors') }}" class="d-inline"
              onsubmit="return confirm('Se aplicarán colores representativos a las categorías reconocidas. Podrás ajustar cualquiera a mano después. ¿Continuar?');">
            @csrf
            <button type="submit" class="btn btn-outline-primary">
                <i data-lucide="palette" class="me-1"></i>Aplicar colores sugeridos
            </button>
        </form>
    </div>
</div>

<div class="card catalog-new" id="catalog-create" tabindex="-1">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">Nueva categoría</h2>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('finance.categories.store') }}" class="needs-validation" novalidate>
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="new_categories_name">Nombre</label>
                    <input id="new_categories_name" type="text" name="name" class="form-control" value="{{ $newValue('name') }}" required>
                    <div class="invalid-feedback">Escribe el nombre de la categoría.</div>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="new_categories_type">Tipo</label>
                    <select id="new_categories_type" name="type" class="form-select" required>
                        <option value="expense" @selected($newValue('type') === 'expense')>Egreso</option>
                        <option value="income" @selected($newValue('type') === 'income')>Ingreso</option>
                        <option value="yield" @selected($newValue('type') === 'yield')>Rendimiento</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="new_categories_group">Grupo</label>
                    <input id="new_categories_group" type="text" name="group" class="form-control" value="{{ $newValue('group', 'Diario') }}">
                </div>
                <div class="col-md-1">
                    <label class="form-label" for="new_categories_color">Color</label>
                    <input id="new_categories_color" type="color" name="color" class="form-control form-control-color w-100" value="{{ $newValue('color', '#4d5761') }}">
                </div>
                <div class="col-md-2">
                    <span class="form-label d-block">Marcas</span>
                    <div class="d-flex flex-wrap gap-3 pt-1">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_san_juan" value="1" id="category_san_juan" @checked($newValue('is_san_juan'))>
                            <label class="form-check-label" for="category_san_juan">SNJ</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_rent" value="1" id="category_rent" @checked($newValue('is_rent'))>
                            <label class="form-check-label" for="category_rent">Renta</label>
                        </div>
                    </div>
                </div>
                <div class="col-md-10">
                    <label class="form-label" for="new_categories_keywords">Palabras clave</label>
                    <input id="new_categories_keywords" type="text" name="keywords" class="form-control" value="{{ $newValue('keywords') }}">
                </div>
                <div class="col-md-2 d-flex align-items-end justify-content-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i data-lucide="plus" class="me-1"></i>Agregar
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card catalog-overview" id="catalog-overview" tabindex="-1">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">Resumen por grupo contable</h2>
    </div>
    <div class="card-body">
        <div class="row g-3">
            @forelse ($categoryGroups as $group)
                <div class="col-xl-3 col-md-4 col-sm-6">
                    <div class="border rounded p-3 h-100">
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <div>
                                <strong>{{ $group['group'] }}</strong>
                                <div class="text-muted small">
                                    @if ($group['type'] === 'expense')
                                        Egreso
                                    @elseif ($group['type'] === 'income')
                                        Ingreso
                                    @else
                                        Rendimiento
                                    @endif
                                </div>
                            </div>
                            <span class="badge badge-soft-primary" title="Activas del grupo">{{ $group['active_count'] }}/{{ $group['count'] }}<span class="visually-hidden"> activas</span></span>
                        </div>
                        <div class="d-flex flex-wrap gap-1">
                            @forelse ($group['colors'] as $color)
                                <span class="rounded-circle d-inline-block" title="{{ $color }}" style="width: 16px; height: 16px; background: {{ $color }}"></span>
                            @empty
                                <span class="text-muted small">Sin color</span>
                            @endforelse
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <p class="text-muted mb-0">Sin categorías para agrupar.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card h-100 catalog-suggestions" id="catalog-suggestions" tabindex="-1">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Categorías generales sugeridas</h2>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table aria-label="Categorías sugeridas" class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Categoría</th>
                                <th>Tipo</th>
                                <th>Grupo</th>
                                <th>Color</th>
                                <th>Palabras clave</th>
                                <th class="text-end">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($categorySuggestions as $suggestion)
                                <tr>
                                    <td>{{ $suggestion['name'] }}</td>
                                    <td>
                                        @if ($suggestion['type'] === 'expense')
                                            Egreso
                                        @elseif ($suggestion['type'] === 'income')
                                            Ingreso
                                        @else
                                            Rendimiento
                                        @endif
                                    </td>
                                    <td>{{ $suggestion['group'] }}</td>
                                    <td>
                                        <span class="rounded-circle d-inline-block me-2" style="width: 12px; height: 12px; background: {{ $suggestion['color'] }}"></span>
                                        {{ $suggestion['color'] }}
                                    </td>
                                    <td style="min-width: 260px;">{{ str_replace(',', ', ', $suggestion['keywords']) }}</td>
                                    <td class="text-end">
                                        @if ($suggestion['exists'])
                                            <span class="badge bg-success-subtle text-success">Ya existe</span>
                                        @else
                                            <form method="POST" action="{{ route('finance.categories.store') }}" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="name" value="{{ $suggestion['name'] }}">
                                                <input type="hidden" name="type" value="{{ $suggestion['type'] }}">
                                                <input type="hidden" name="group" value="{{ $suggestion['group'] }}">
                                                <input type="hidden" name="color" value="{{ $suggestion['color'] }}">
                                                <input type="hidden" name="keywords" value="{{ $suggestion['keywords'] }}">
                                                <input type="hidden" name="is_san_juan" value="{{ $suggestion['is_san_juan'] ? 1 : 0 }}">
                                                <input type="hidden" name="is_rent" value="{{ $suggestion['is_rent'] ? 1 : 0 }}">
                                                <button type="submit" class="btn btn-sm btn-outline-primary" aria-label="Crear categoría {{ $suggestion['name'] }}">
                                                    <i data-lucide="plus" class="me-1"></i>Crear
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100 catalog-merge" id="catalog-merge" tabindex="-1">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Posibles categorías repetidas</h2>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    Elige qué categoría conservar. El historial se mueve a la categoría destino y las categorías de origen quedan inactivas. También se conservan los límites de gasto.
                </p>

                @if ($duplicateCategoryGroups->isEmpty() && $similarCategoryPairs->isEmpty())
                    <p class="mb-0 text-success">No encontré nombres repetidos o muy parecidos.</p>
                @endif

                @foreach ($duplicateCategoryGroups as $group)
                    <div class="border rounded p-2 mb-2">
                        <div class="fw-semibold mb-1">Nombre repetido exacto</div>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($group as $category)
                                <span class="badge bg-warning-subtle text-warning">
                                    {{ $category->name }} · {{ $category->group ?: 'Sin grupo' }}{{ $category->is_active ? '' : ' · Inactiva' }}
                                </span>
                            @endforeach
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            @foreach ($group as $targetCategory)
                                <form method="POST" action="{{ route('finance.categories.merge', $targetCategory) }}" class="d-inline" onsubmit="return confirm('Se moverá el historial a la categoría destino y la categoría origen quedará inactiva. ¿Continuar?')">
                                    @csrf
                                    <input type="hidden" name="confirm_merge" value="1">
                                    @foreach ($group->where('id', '!=', $targetCategory->id) as $sourceCategory)
                                        <input type="hidden" name="source_category_ids[]" value="{{ $sourceCategory->id }}">
                                    @endforeach
                                    <button type="submit" class="btn btn-sm btn-outline-warning">
                                        Unificar en {{ $targetCategory->name }} · {{ $targetCategory->group ?: 'Sin grupo' }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                @foreach ($similarCategoryPairs as $pair)
                    <div class="border rounded p-2 mb-2">
                        <div class="fw-semibold mb-1">{{ $pair['reason'] }}</div>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="badge bg-info-subtle text-info">{{ $pair['left']->name }}{{ $pair['left']->is_active ? '' : ' · Inactiva' }}</span>
                            <span class="badge bg-info-subtle text-info">{{ $pair['right']->name }}{{ $pair['right']->is_active ? '' : ' · Inactiva' }}</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <form method="POST" action="{{ route('finance.categories.merge', $pair['left']) }}" class="d-inline" onsubmit="return confirm('Se moverá el historial a la categoría destino y la categoría origen quedará inactiva. ¿Continuar?')">
                                @csrf
                                <input type="hidden" name="confirm_merge" value="1">
                                <input type="hidden" name="source_category_ids[]" value="{{ $pair['right']->id }}">
                                <button type="submit" class="btn btn-sm btn-outline-info">
                                    Unificar en {{ $pair['left']->name }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('finance.categories.merge', $pair['right']) }}" class="d-inline" onsubmit="return confirm('Se moverá el historial a la categoría destino y la categoría origen quedará inactiva. ¿Continuar?')">
                                @csrf
                                <input type="hidden" name="confirm_merge" value="1">
                                <input type="hidden" name="source_category_ids[]" value="{{ $pair['left']->id }}">
                                <button type="submit" class="btn btn-sm btn-outline-info">
                                    Unificar en {{ $pair['right']->name }}
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="card catalog-editor" id="catalog-edit" tabindex="-1">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">Catálogo</h2>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table aria-label="Editar categorías" class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Categoría</th>
                        <th>Tipo</th>
                        <th>Grupo</th>
                        <th>Color</th>
                        <th>Palabras clave</th>
                        <th>Marcas</th>
                        <th>Estado</th>
                        <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        @php
                            $formId = 'category-form-' . $category->id;
                        @endphp
                        <tr data-catalog-row="{{ $category->id }}">
                            <td class="catalog-name" style="min-width: 220px;">
                                <label class="catalog-label" for="{{ $formId }}_name" hidden>Categoría</label>
                                <form id="{{ $formId }}" method="POST" action="{{ route('finance.categories.update', $category) }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="_catalog_id" value="{{ $category->id }}">
                                    <input type="hidden" name="is_san_juan" value="0">
                                    <input type="hidden" name="is_rent" value="0">
                                    <input type="hidden" name="is_active" value="0">
                                </form>
                                <input form="{{ $formId }}" id="{{ $formId }}_name" type="text" name="name" class="form-control form-control-sm" value="{{ $rowValue($category, 'name') }}" required>
                            </td>
                            <td class="catalog-type" style="min-width: 150px;">
                                <label class="catalog-label" for="{{ $formId }}_type" hidden>Tipo</label>
                                <select form="{{ $formId }}" id="{{ $formId }}_type" name="type" class="form-select form-select-sm" required>
                                    <option value="expense" @selected($rowValue($category, 'type') === 'expense')>Egreso</option>
                                    <option value="income" @selected($rowValue($category, 'type') === 'income')>Ingreso</option>
                                    <option value="yield" @selected($rowValue($category, 'type') === 'yield')>Rendimiento</option>
                                </select>
                            </td>
                            <td class="catalog-group" style="min-width: 160px;">
                                <label class="catalog-label" for="{{ $formId }}_group" hidden>Grupo</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_group" type="text" name="group" class="form-control form-control-sm" value="{{ $rowValue($category, 'group') }}">
                            </td>
                            <td class="catalog-color" style="min-width: 90px;">
                                <label class="catalog-label" for="{{ $formId }}_color" hidden>Color</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_color" type="color" name="color" class="form-control form-control-color form-control-sm w-100" value="{{ $rowValue($category, 'color') ?: '#4d5761' }}">
                            </td>
                            <td class="catalog-keywords" style="min-width: 260px;">
                                <label class="catalog-label" for="{{ $formId }}_keywords" hidden>Palabras clave</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_keywords" type="text" name="keywords" class="form-control form-control-sm" value="{{ $rowValue($category, 'keywords') }}">
                            </td>
                            <td class="catalog-flags" style="min-width: 170px;">
                                <span class="catalog-label" hidden>Marcas</span>
                                <div class="d-flex flex-wrap gap-3">
                                    <div class="form-check">
                                        <input form="{{ $formId }}" class="form-check-input" type="checkbox" name="is_san_juan" value="1" id="category-snj-{{ $category->id }}" @checked($rowValue($category, 'is_san_juan'))>
                                        <label class="form-check-label" for="category-snj-{{ $category->id }}">SNJ</label>
                                    </div>
                                    <div class="form-check">
                                        <input form="{{ $formId }}" class="form-check-input" type="checkbox" name="is_rent" value="1" id="category-rent-{{ $category->id }}" @checked($rowValue($category, 'is_rent'))>
                                        <label class="form-check-label" for="category-rent-{{ $category->id }}">Renta</label>
                                    </div>
                                </div>
                            </td>
                            <td class="catalog-status" style="min-width: 120px;">
                                <span class="catalog-label" hidden>Estado</span>
                                <div class="form-check form-switch">
                                    <input form="{{ $formId }}" class="form-check-input" type="checkbox" name="is_active" value="1" id="category-active-{{ $category->id }}" @checked($rowValue($category, 'is_active'))>
                                    <label class="form-check-label" for="category-active-{{ $category->id }}">{{ $rowValue($category, 'is_active') ? 'Activa' : 'Inactiva' }}</label>
                                </div>
                            </td>
                            <td class="catalog-actions text-end">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <button form="{{ $formId }}" type="submit" class="btn btn-sm btn-success" title="Guardar categoría" aria-label="Guardar categoría {{ $category->name }}">
                                        <i data-lucide="save" aria-hidden="true"></i><span class="catalog-action" hidden>Guardar</span>
                                    </button>
                                    <form method="POST" action="{{ route('finance.categories.destroy', $category) }}" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar o desactivar categoría" aria-label="Eliminar o desactivar categoría {{ $category->name }}">
                                            <i data-lucide="trash-2"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
@endsection

@section('scripts')
    @include('finance.partials.catalog-interactions')
@endsection
