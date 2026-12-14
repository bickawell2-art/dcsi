</main>

<footer class="main-footer">
    <p>&copy; <?= date('Y') ?> Ministère de la Communication et des Médias (DCSI) – Tous droits réservés.</p>
</footer>

<script>
(function () {
    const toggle = document.getElementById('menuToggle');
    const nav = document.getElementById('mobileNav');
    if (!toggle || !nav) return;

    function setOpen(open) {
        nav.classList.toggle('is-open', open);
        toggle.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-label', open ? 'Fermer le menu de navigation' : 'Ouvrir le menu de navigation');
    }

    toggle.addEventListener('click', function () {
        setOpen(!nav.classList.contains('is-open'));
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && nav.classList.contains('is-open')) {
            setOpen(false);
        }
    });
})();
</script>

</body>
</html>
