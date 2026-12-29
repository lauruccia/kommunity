{{-- Pulsanti "Copia codice": data-kdc-copy = codice, data-done = testo dopo la copia. Anche senza https. --}}
<script>
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-kdc-copy]');
        if (! button) return;
        var label = button.dataset.label || (button.dataset.label = button.textContent);
        var done = function () {
            button.textContent = button.dataset.done;
            setTimeout(function () { button.textContent = label; }, 1800);
        };
        var old = function () {
            var field = document.createElement('textarea');
            field.value = button.dataset.kdcCopy;
            field.style.cssText = 'position:fixed;opacity:0';
            document.body.appendChild(field);
            field.select();
            var copied = document.execCommand('copy');
            field.remove();
            if (copied) done();
        };
        navigator.clipboard ? navigator.clipboard.writeText(button.dataset.kdcCopy).then(done, old) : old();
    });
</script>
