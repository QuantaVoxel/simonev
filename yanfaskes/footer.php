</main></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
  var s = document.getElementById('rkSide'), o = document.getElementById('rkOverlay'), b = document.getElementById('rkBurger');
  if (!s || !b) return;
  var t = function (x) { s.classList.toggle('buka', x); o.classList.toggle('buka', x); };
  b.addEventListener('click', function () { t(!s.classList.contains('buka')); });
  o.addEventListener('click', function () { t(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') t(false); });
})();
</script></body></html>
