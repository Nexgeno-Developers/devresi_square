{{-- "Book a demo" dialog used by the home, pricing and Coming soon pages. Needs asset/js/book-demo.js.
     It sits in a <template> so it is not part of the page (or its text) until someone clicks Book a demo. --}}
@php
    $calendly = \App\Support\Calendly::url();
@endphp
<template id="demo-dialog-template">
<dialog class="demo" id="demo-dialog" aria-labelledby="demo-title">
    <form class="demo-form" method="POST" action="{{ route('form.submit', 'book_demo') }}" data-book-demo>
        @csrf
        <button type="button" class="demo-close" data-demo-close aria-label="Close">
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
        <div class="demo-banner">
            <svg viewBox="0 0 24 24" width="46" height="46" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.3-7.5 9.5-4.3-1.2-7.5-4.9-7.5-9.5V6L12 3z"/>
                <path d="M8.6 12.2l2.4 2.4 4.4-4.6"/>
            </svg>
            <span class="demo-banner-rule" aria-hidden="true"></span>
            <p>Simple subscription pricing. Never a percentage of your rent.</p>
        </div>
        <h2 class="demo-title" id="demo-title">Be first to hear when plans go live</h2>
        <div class="demo-card">
            <div class="fields">
                <label class="fl">
                    <input name="full_name" autocomplete="name" required maxlength="191" placeholder=" ">
                    <span>Full name <b aria-hidden="true">*</b></span>
                </label>
                <label class="fl">
                    <input type="email" name="email" autocomplete="email" required maxlength="191" placeholder=" ">
                    <span>Email address <b aria-hidden="true">*</b></span>
                </label>
                <label class="fl">
                    <select name="user_role" required>
                        <option value="" selected disabled hidden></option>
                        @foreach(\App\Models\FormSubmission::ROLES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <span>I am a... <b aria-hidden="true">*</b></span>
                </label>
                <label class="fl">
                    <select name="property_count">
                        <option value="" selected disabled hidden></option>
                        @foreach(\App\Models\FormSubmission::PROPERTY_COUNTS as $count)
                            <option value="{{ $count }}">{{ $count }}</option>
                        @endforeach
                    </select>
                    <span>Approximate number of properties</span>
                </label>
            </div>
            <p class="form-error" role="alert" data-demo-error hidden></p>
            <div role="status" data-demo-success hidden>
                <p class="form-success" data-demo-message>{{ $calendly ? 'Thank you. Now choose your meeting time.' : 'Thank you. We will be in touch when plans go live.' }}</p>
                <p class="demo-schedule" data-demo-schedule hidden>
                    <button type="button" class="btn btn-line" data-demo-pick>Choose a meeting time</button>
                    <a href="#" target="_blank" rel="noopener" data-demo-link>Open Calendly in a new tab</a>
                </p>
            </div>
            <button class="btn btn-solid btn-block demo-submit" type="submit">Register your interest</button>
        </div>
    </form>
</dialog>
</template>
