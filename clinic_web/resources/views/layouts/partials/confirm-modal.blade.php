{{--
    Shared confirmation dialog. Any form can opt in with data attributes:
    data-confirm="Message" [data-confirm-title] [data-confirm-button] [data-confirm-variant="danger|success|primary"]
    [data-confirm-reason="note" data-confirm-reason-label="Reason"] (adds a text field submitted under that name).
--}}
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="confirmModalLabel" data-confirm-title>Please confirm</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0" data-confirm-message></p>
                <div class="mt-3 d-none" data-confirm-reason-wrap>
                    <label for="confirmReason" class="form-label" data-confirm-reason-label>Reason</label>
                    <textarea id="confirmReason" class="form-control" rows="2" maxlength="500"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button>
                <button type="button" class="btn btn-danger" data-confirm-accept>Confirm</button>
            </div>
        </div>
    </div>
</div>
