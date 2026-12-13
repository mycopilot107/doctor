<div class="row g-2 mb-2 item-row">
    <div class="col-md-6">
        <input type="text" name="items[{{ $i }}][description]" value="{{ $item['description'] ?? '' }}"
               class="form-control" placeholder="Description (e.g. Consultation fee)">
    </div>
    <div class="col-md-2">
        <input type="number" min="1" name="items[{{ $i }}][qty]" value="{{ $item['qty'] ?? 1 }}"
               class="form-control" placeholder="Qty">
    </div>
    <div class="col-md-3">
        <input type="number" min="0" step="0.01" name="items[{{ $i }}][amount]" value="{{ $item['amount'] ?? '' }}"
               class="form-control" placeholder="Unit price (₹)">
    </div>
    <div class="col-md-1">
        <button type="button" class="btn btn-outline-danger btn-sm remove-item">&times;</button>
    </div>
</div>
