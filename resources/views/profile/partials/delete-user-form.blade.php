<section>
    <h2 class="h5 text-danger">Close account</h2>
    <p class="small text-muted">Once your account is closed you can no longer log in. The account is switched off, not erased: the records you created and the log of the personal records you opened are kept for audit purposes. An administrator can switch it on again.</p>

    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#confirmUserDeletion">Close account</button>

    <x-modal-form id="confirmUserDeletion" title="Close your account?" :action="route('profile.destroy')" method="DELETE" submit="Close account" submit-class="btn-danger">
        <p class="small text-muted">Enter your password to confirm that you want to close your account.</p>
        <div class="mb-2">
            <label for="delete_password" class="form-label">Password</label>
            <input id="delete_password" name="password" type="password" class="form-control @if($errors->userDeletion->has('password')) is-invalid @endif" placeholder="Password">
            @if($errors->userDeletion->has('password'))
                <div class="invalid-feedback d-block">{{ $errors->userDeletion->first('password') }}</div>
            @endif
        </div>
    </x-modal-form>
</section>

@if($errors->userDeletion->isNotEmpty())
    <script>document.addEventListener('DOMContentLoaded', () => new bootstrap.Modal('#confirmUserDeletion').show());</script>
@endif
