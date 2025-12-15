  
</main>
<footer class="footer">
  <div class="container">
    <p>&copy; <?= date('Y') ?> TBS RBAC</p>
  </div>
</footer>
<!-- Leaflet global JS; safe to include, maps still init on demand -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" data-leaflet defer></script>
<script src="<?= e((require __DIR__ . '/config.php')['base_url']) ?>/assets/js/app.js" defer></script>
</body>
</html>
