@if(session('mensaje'))
<div class="alert alert-success" role="status" data-facebook-feedback data-message="{{ session('mensaje') }}" data-icon="{{ $feedbackIcon ?? 'success' }}" hidden>{{ session('mensaje') }}</div>
<script src="{{ asset('js/facebook-feedback.js') }}?v=1" defer></script>
@endif
