{{-- Unified Toast Component for Barangay Calarian --}}
<div id="toast-container" class="toast-container" aria-label="Notifications" role="region"></div>

@if(session('success'))
  <div hidden data-session-toast data-type="success" data-message="{{ session('success') }}"></div>
@endif

@if(session('error'))
  <div hidden data-session-toast data-type="error" data-message="{{ session('error') }}"></div>
@endif

@if(session('status'))
  <div hidden data-session-toast data-type="status" data-message="{{ session('status') }}"></div>
@endif

@if(session('warning'))
  <div hidden data-session-toast data-type="warning" data-message="{{ session('warning') }}"></div>
@endif

@if(session('info'))
  <div hidden data-session-toast data-type="info" data-message="{{ session('info') }}"></div>
@endif

@if(session('toast') && is_array(session('toast')))
  <div hidden data-session-toast data-type="{{ session('toast')['type'] ?? 'info' }}" data-message="{{ session('toast')['message'] ?? '' }}"></div>
@endif

@if(isset($errors) && $errors->any() && !session('error'))
  <div hidden data-session-toast data-type="error" data-message="{{ $errors->first() }}"></div>
@endif

<script>
  (function() {
    function initToasts() {
      if (typeof window.processFlashMessages === 'function') {
        window.processFlashMessages();
      } else {
        // Fallback before bundle executes
        document.querySelectorAll('[data-session-toast]:not([data-toast-consumed])').forEach(function(meta) {
          meta.setAttribute('data-toast-consumed', 'true');
          var type = meta.getAttribute('data-type') || 'info';
          var msg = meta.getAttribute('data-message') || meta.textContent || '';
          if (msg.trim()) {
            if (typeof window.showToast === 'function') {
              window.showToast(type, msg);
            }
          }
          if (meta.parentNode) meta.parentNode.removeChild(meta);
        });
      }
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initToasts, { once: true });
    } else {
      initToasts();
    }

    document.addEventListener('turbo:load', initToasts);
    document.addEventListener('turbo:before-cache', function() {
      if (typeof window.clearAllToasts === 'function') {
        window.clearAllToasts();
      } else {
        var c = document.getElementById('toast-container');
        if (c) c.innerHTML = '';
      }
    });
  })();
</script>
