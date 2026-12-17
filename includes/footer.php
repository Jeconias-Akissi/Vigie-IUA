</main>
<footer class="iua-footer pt-5 pb-4 mt-auto">
    <div class="container">
        <div class="row g-4 pb-4 border-bottom border-white border-opacity-25">
            <div class="col-md-5">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <img src="<?= e(app_url('/img/logo-iua.png')) ?>" alt="Logo IUA" class="iua-logo-img iua-logo-img-sm bg-white rounded p-1">
                    <strong class="text-white fs-6">Vigie IUA — Campus de la Corniche</strong>
                </div>
                <p class="mb-0 text-white text-opacity-75">
                    Plateforme dédiée au signalement des pannes, dégradations et incidents sur le campus de la Corniche de l'Institut Universitaire d'Abidjan.
                </p>
            </div>
            <div class="col-md-3">
                <h3 class="h6 text-white fw-semibold mb-2">Navigation</h3>
                <ul class="list-unstyled mb-0 d-grid gap-1">
                    <li><a href="<?= e(app_url('/index.php')) ?>">Signaler un problème</a></li>
                    <li><a href="<?= e(app_url('/suivi.php')) ?>">Suivre un signalement</a></li>
                    <li><a href="<?= e(app_url('/admin/login.php')) ?>">Espace Administration</a></li>
                </ul>
            </div>
            <div class="col-md-4">
                <h3 class="h6 text-white fw-semibold mb-2">Traitement &amp; Confidentialité</h3>
                <p class="mb-0 text-white text-opacity-75">
                    Chaque signalement reçoit un numéro de suivi. Les signalements de harcèlement et de mauvais comportements restent strictement confidentiels.
                </p>
            </div>
        </div>
        <div class="pt-3 d-flex justify-content-between align-items-center flex-wrap gap-2 small text-white text-opacity-75">
            <span>&copy; <?= date('Y') ?> Vigie IUA — Institut Universitaire d'Abidjan</span>
            <span>Campus de la Corniche</span>
        </div>
    </div>
</footer>
<script src="<?= e(app_url('/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(app_url('/js/app.js')) ?>"></script>
</body>
</html>
