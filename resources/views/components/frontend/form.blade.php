{{-- resources/views/components/form.blade.php --}}

@props([
    'action' => '',
    'formId' => 'crmForm',
    'submitText' => 'Submit',
    'successMessage' => 'Thank you! Your form has been submitted.',
])
@php($calendly = \App\Support\Calendly::url())
<form
    id="{{ $formId }}"
    action="{{ $action }}"
    method="POST"
    class="crm-form needs-validation"
    data-book-demo
>
    @csrf

    <div class="row g-3">
        <div class="col-md-6">
            <div class="form-floating">
                <input type="text" name="first_name" class="form-control" id="first_name" required placeholder="First Name" required>
                <label for="first_name">First Name</label>
            </div>
        </div>

        <div class="col-md-6">
            <div class="form-floating">
                <input type="text" name="last_name" class="form-control" id="last_name" placeholder="Last Name">
                <label for="last_name">Last Name</label>
            </div>
        </div>

        <div class="col-md-6">
            <div class="form-floating">
                <input type="email" name="email" class="form-control" id="email" required placeholder="Email" required>
                <label for="email">Email</label>
            </div>
        </div>

        <div class="col-md-6">
            <div class="form-floating">
                <input type="text" name="phone" class="form-control" id="phone" required placeholder="Phone">
                <label for="phone">Phone</label>
            </div>
        </div>

        {{-- Type Dropdown --}}
        <div class="col-12">
            <div class="form-floating">
                <select name="user_role" class="form-select" id="user_role" required>
                    <option value="" disabled selected>Select type</option>
                    <option value="landlord">Landlord</option>
                    <option value="owner">Owner</option>
                    <option value="freelancing_agent">Estate Agent</option>
                    <option value="contractor">Contractor</option>
                </select>
                <label for="user_role">Type</label>
            </div>
        </div>

        @if($calendly)
            <div class="col-12">
                <div class="form-floating">
                    <input type="date" name="demo_date" class="form-control" id="demo_date" placeholder="Preferred date">
                    <label for="demo_date">Preferred date (optional)</label>
                </div>
            </div>
        @else
            <div class="col-md-6">
                <div class="form-floating">
                    <input type="date" name="demo_date" class="form-control" id="demo_date" required placeholder="Demo Date">
                    <label for="demo_date">Demo Date</label>
                </div>
            </div>

            <div class="col-md-6">
                <div class="form-floating">
                    <input type="time" name="demo_time" class="form-control" id="demo_time" required placeholder="Demo Time">
                    <label for="demo_time">Demo Time</label>
                </div>
            </div>
        @endif

        <div class="col-12">
            <div class="form-floating">
                <input type="text" name="hear_about" class="form-control" id="hear_about" placeholder="How did you hear about us?">
                <label for="hear_about">How did you hear about us?</label>
            </div>
        </div>

        <div class="col-12">
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="subscribe" id="subscribe">
                <label class="form-check-label" for="subscribe">Yes! I'd like to receive news and updates by email.</label>
            </div>
        </div>

        <div class="col-12">
            <button type="submit" class="btn btn-primary w-100">{{ $calendly ? 'Continue to pick a time' : $submitText }}</button>
        </div>

        <div class="col-12">
            <div class="alert alert-danger mb-0" role="alert" data-demo-error hidden></div>
            <div class="text-success" role="status" data-demo-success hidden>
                <p class="mb-2" data-demo-message>{{ $calendly ? 'Thank you. Now choose your meeting time.' : $successMessage }}</p>
                <p class="mb-0" data-demo-schedule hidden>
                    <button type="button" class="btn btn-outline-primary btn-sm me-2" data-demo-pick>Choose a meeting time</button>
                    <a href="#" target="_blank" rel="noopener" data-demo-link>Open Calendly in a new tab</a>
                </p>
            </div>
        </div>
    </div>
</form>

@once
    <script src="{{ asset('asset/js/book-demo.js') }}?v={{ filemtime(public_path('asset/js/book-demo.js')) }}" defer></script>
@endonce
