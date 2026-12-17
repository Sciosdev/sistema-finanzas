@if ($rowPaid && $installment->status !== 'paid')
    {{-- Guardar las notas o la fecha no debe convertir el abono en un pago directo. --}}
    <input form="{{ $installmentFormId }}" type="hidden" name="status" value="{{ $installment->status }}">
    <output id="{{ $installmentFormId }}-status" class="badge badge-soft-success">Pagado</output>
@else
    <select id="{{ $installmentFormId }}-status" form="{{ $installmentFormId }}" name="status" aria-label="Estado de mensualidad {{ $installment->installment_number }}" class="form-select form-select-sm">
        <option value="pending" @selected($installment->status !== 'paid')>Pendiente</option>
        <option value="paid" @selected($installment->status === 'paid')>Pagado</option>
    </select>
@endif
