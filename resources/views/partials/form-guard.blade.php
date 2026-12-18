{{--
    Shared form safety net:
    - disables a form's submit button(s) on submit, so a double click cannot
      send it twice (released again for download responses or when the page
      is restored from the back/forward cache);
    - warns before leaving a page that has unsaved edits in a form marked
      with data-dirty-guard.
--}}
<script>
    (function () {
        if (window.__formGuardInit) {
            return;
        }
        window.__formGuardInit = true;

        function submitButtons(form) {
            return Array.prototype.slice.call(
                form.querySelectorAll('button[type="submit"], input[type="submit"]')
            );
        }

        function release(form) {
            delete form.dataset.submitting;
            submitButtons(form).forEach(function (button) {
                button.disabled = false;
                button.classList.remove('opacity-60', 'cursor-not-allowed');
            });
        }

        document.addEventListener('submit', function (event) {
            var form = event.target;

            if (! (form instanceof HTMLFormElement) || form.dataset.submitting) {
                return;
            }

            form.dataset.submitting = '1';
            submitButtons(form).forEach(function (button) {
                button.disabled = true;
                button.classList.add('opacity-60', 'cursor-not-allowed');
            });

            // A download response never navigates, so give the button back.
            window.setTimeout(function () { release(form); }, 10000);
        });

        window.addEventListener('pageshow', function () {
            Array.prototype.forEach.call(document.querySelectorAll('form[data-submitting]'), release);
        });

        // Unsaved-changes guard for long forms.
        var dirtyForms = Array.prototype.slice.call(document.querySelectorAll('form[data-dirty-guard]'));

        dirtyForms.forEach(function (form) {
            form.dataset.dirty = '0';
            ['input', 'change'].forEach(function (name) {
                form.addEventListener(name, function () { form.dataset.dirty = '1'; });
            });
            form.addEventListener('submit', function () { form.dataset.dirty = '0'; });
        });

        window.addEventListener('beforeunload', function (event) {
            var dirty = dirtyForms.some(function (form) {
                return form.dataset.dirty === '1' && form.dataset.submitting !== '1';
            });

            if (dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    })();
</script>
