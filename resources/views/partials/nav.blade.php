<nav>
  <ul>
    <li><strong></strong>{{ config('app.name') }}</li>
  </ul>
  <ul>
    <li><a href="/" class="contrast">Home</a></li>
    <li><a href="/about" class="contrast">About</a></li>
    @if (auth()->check())
    <li><a href="/dashboard" class="contrast">{{ auth()->user()->name }}</a></li>
    <li>
        <form method="POST" action="/logout" style="display:inline">
            @csrf
            <button type="submit">Logout</button>
        </form>
    </li>
    @else
    <li><a href="/login" class="contrast">Login</a></li>
    <li><a href="/register" class="contrast">Register</a></li>
    @endif
  </ul>
</nav>
