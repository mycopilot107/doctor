{{-- Expects $items: rows of ['description', 'qty', 'amount']; optional $consultationFee for the quick-add button. --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h2 class="h6 mb-0">Items</h2>
    <div class="d-flex gap-2">
        @if (! empty($consultationFee))
            <button type="button" class="btn btn-outline-primary btn-sm" id="add-consultation-fee"
                    data-fee="{{ number_format((float) $consultationFee, 2, '.', '') }}">
                + Consultation fee (₹{{ number_format((float) $consultationFee, 2) }})
            </button>
        @endif
        <button type="button" class="btn btn-outline-secondary btn-sm" id="add-item">Add item</button>
    </div>
</div>

<div id="item-rows">
    @foreach ($items as $i => $item)
        @include('clinic.invoices._item_row', ['i' => $i, 'item' => $item])
    @endforeach
</div>

<template id="item-template">
    @include('clinic.invoices._item_row', ['i' => '__INDEX__', 'item' => []])
</template>

<div class="row justify-content-end mt-3">
    <div class="col-md-5 col-lg-4">
        <table class="table table-sm mb-0">
            <tr><td>Subtotal</td><td class="text-end" id="sum-subtotal">₹0.00</td></tr>
            <tr><td>Discount</td><td class="text-end" id="sum-discount">- ₹0.00</td></tr>
            <tr><td>Tax</td><td class="text-end" id="sum-tax">₹0.00</td></tr>
            <tr class="fw-semibold"><td>Total</td><td class="text-end" id="sum-total">₹0.00</td></tr>
        </table>
    </div>
</div>

@push('scripts')
    <script>
        (function () {
            const rows = document.getElementById('item-rows');
            const template = document.getElementById('item-template').innerHTML;
            const discountInput = document.getElementById('discount');
            const taxInput = document.getElementById('tax_percent');
            let index = rows.querySelectorAll('.item-row').length;

            const money = (value) => '₹' + value.toFixed(2);

            function recalculate() {
                let subtotal = 0;

                rows.querySelectorAll('.item-row').forEach(function (row) {
                    const qty = parseFloat(row.querySelector('[name$="[qty]"]').value) || 0;
                    const amount = parseFloat(row.querySelector('[name$="[amount]"]').value) || 0;
                    subtotal += qty * amount;
                });

                const discount = Math.min(Math.max(parseFloat(discountInput.value) || 0, 0), subtotal);
                const tax = (subtotal - discount) * ((parseFloat(taxInput.value) || 0) / 100);

                document.getElementById('sum-subtotal').textContent = money(subtotal);
                document.getElementById('sum-discount').textContent = '- ' + money(discount);
                document.getElementById('sum-tax').textContent = money(tax);
                document.getElementById('sum-total').textContent = money(subtotal - discount + tax);
            }

            function addRow(values) {
                rows.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', index++));
                const row = rows.lastElementChild;

                if (values) {
                    row.querySelector('[name$="[description]"]').value = values.description;
                    row.querySelector('[name$="[qty]"]').value = values.qty;
                    row.querySelector('[name$="[amount]"]').value = values.amount;
                }

                recalculate();
            }

            document.getElementById('add-item').addEventListener('click', function () {
                addRow();
            });

            const feeButton = document.getElementById('add-consultation-fee');

            if (feeButton) {
                feeButton.addEventListener('click', function () {
                    const first = rows.querySelector('.item-row');
                    const blank = first && !first.querySelector('[name$="[description]"]').value
                        && !first.querySelector('[name$="[amount]"]').value;

                    if (blank) {
                        first.querySelector('[name$="[description]"]').value = 'Consultation fee';
                        first.querySelector('[name$="[qty]"]').value = 1;
                        first.querySelector('[name$="[amount]"]').value = feeButton.dataset.fee;
                        recalculate();
                    } else {
                        addRow({ description: 'Consultation fee', qty: 1, amount: feeButton.dataset.fee });
                    }
                });
            }

            rows.addEventListener('click', function (event) {
                if (event.target.matches('.remove-item')) {
                    event.target.closest('.item-row').remove();
                    recalculate();
                }
            });

            [rows, discountInput, taxInput].forEach(function (element) {
                element.addEventListener('input', recalculate);
            });

            recalculate();
        })();
    </script>
@endpush
