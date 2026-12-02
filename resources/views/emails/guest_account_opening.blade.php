<p>{{ 'Hi! An account has been created on'.' '.config('app.name') }}</p>
<p>Your Email is: {{ $email }}</p>
<p>Your Password is: {{ $password }}</p>
<a class="btn btn-primary btn-md" href="{{ config('app.url') }}">Go to the website</a>