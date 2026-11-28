{{-- The «کپی» buttons' one listener, once per page whichever card drew it. --}}
@once
    <script>
        (function () {
            function done(button, said) {
                var was = button.getAttribute('data-vp-was') || button.textContent;
                button.setAttribute('data-vp-was', was);
                button.textContent = said;
                button.classList.toggle('is-done', said === 'کپی شد');
                clearTimeout(button._vpTimer);
                button._vpTimer = setTimeout(function () {
                    button.textContent = was;
                    button.classList.remove('is-done');
                }, 2000);
            }

            function fallback(text) {
                var box = document.createElement('textarea');
                box.value = text;
                box.setAttribute('readonly', '');
                box.style.position = 'fixed';
                box.style.opacity = '0';
                document.body.appendChild(box);
                box.select();
                var ok = false;
                try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                document.body.removeChild(box);
                return ok;
            }

            document.addEventListener('click', function (event) {
                var button = event.target.closest ? event.target.closest('[data-vp-copy]') : null;
                if (!button) return;
                var text = button.getAttribute('data-vp-copy');
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(
                        function () { done(button, 'کپی شد'); },
                        function () { done(button, fallback(text) ? 'کپی شد' : 'کد را انتخاب کنید'); }
                    );
                } else {
                    done(button, fallback(text) ? 'کپی شد' : 'کد را انتخاب کنید');
                }
            });
        })();
    </script>
@endonce
