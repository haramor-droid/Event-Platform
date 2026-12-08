</main>
<div id="live" class="visually-hidden" role="status" aria-live="polite"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Save and calendar buttons: update in place, fall back to a normal form submit on any problem
  (function () {
    var live = document.getElementById('live');
    document.addEventListener('submit', function (ev) {
      var form = ev.target;
      if (!form.classList || !form.classList.contains('toggle-form') || !window.fetch) { return; }
      ev.preventDefault();
      var btn = form.querySelector('button');
      btn.disabled = true;

      fetch(form.getAttribute('action'), {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'fetch' },
        credentials: 'same-origin'
      })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || typeof d.on !== 'boolean') { throw new Error('bad response'); }
          var ds = form.dataset;
          btn.querySelector('i').className = 'bi ' + (d.on ? ds.iconOn : ds.iconOff);
          btn.classList.toggle('btn-dark', d.on);
          btn.classList.toggle('btn-outline-dark', !d.on);
          btn.setAttribute('aria-pressed', d.on ? 'true' : 'false');
          btn.title = d.on ? ds.titleOn : ds.titleOff;
          form.querySelector('input[name="do"]').value = d.on ? ds.doOn : ds.doOff;
          if (d.message) { live.textContent = d.message; }
          if (!d.on && ds.removeCard === '1') {
            var card = form.closest('[data-card]');
            if (card) { card.remove(); }
          }
          btn.disabled = false;
        })
        .catch(function () { btn.disabled = false; form.submit(); });
    });
  })();
</script>
</body>
</html>