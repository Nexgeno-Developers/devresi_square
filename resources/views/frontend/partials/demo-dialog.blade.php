{{-- "Book a demo" dialog used by the home and Coming soon pages. Needs asset/js/book-demo.js. --}}
@php
    $calendly = \App\Support\Calendly::url();
@endphp
<dialog class="demo" id="demo-dialog" aria-labelledby="demo-title">
    <form class="demo-form" method="POST" action="{{ route('form.submit', 'book_demo') }}" data-book-demo>
        @csrf
        <div class="demo-head">
            <h2 id="demo-title">Book a demo</h2>
            <button type="button" class="demo-close" data-demo-close aria-label="Close">Close</button>
        </div>
        <p class="demo-note">
            {{ $calendly ? 'Tell us about you, then pick a meeting time on Calendly.' : 'Tell us when to walk through the workspace. We will confirm by email.' }}
        </p>
        <div class="fields">
            <label>First name<input name="first_name" autocomplete="given-name" required maxlength="191"></label>
            <label>Last name<input name="last_name" autocomplete="family-name" maxlength="191"></label>
            <label>Email<input type="email" name="email" autocomplete="email" required maxlength="191"></label>
            <label>Phone<input type="tel" name="phone" autocomplete="tel" required maxlength="20"></label>
            <label class="span-2">Type
                <select name="user_role" required>
                    <option value="" selected disabled>Select</option>
                    <option value="landlord">Landlord</option>
                    <option value="owner">Owner</option>
                    <option value="freelancing_agent">Estate agent</option>
                    <option value="contractor">Contractor</option>
                </select>
            </label>
            @if($calendly)
                <label class="span-2">Preferred date (optional)<input type="date" name="demo_date"></label>
            @else
                <label>Date<input type="date" name="demo_date" required></label>
                <label>Time<input type="time" name="demo_time" required></label>
            @endif
            <label class="span-2">How did you hear about us?<input name="hear_about" maxlength="255"></label>
        </div>
        <label class="check"><input type="checkbox" name="subscribe" value="1"> Send product updates by email.</label>
        <p class="form-error" role="alert" data-demo-error hidden></p>
        <div role="status" data-demo-success hidden>
            <p class="form-success" data-demo-message>{{ $calendly ? 'Thank you. Now choose your meeting time.' : 'Thank you. We will confirm the time shortly.' }}</p>
            <p class="demo-schedule" data-demo-schedule hidden>
                <button type="button" class="btn btn-line" data-demo-pick>Choose a meeting time</button>
                <a href="#" target="_blank" rel="noopener" data-demo-link>Open Calendly in a new tab</a>
            </p>
        </div>
        <button class="btn btn-solid btn-block" type="submit">{{ $calendly ? 'Continue to pick a time' : 'Request demo' }}</button>
    </form>
</dialog>
