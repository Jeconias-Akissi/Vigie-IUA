<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['admin']);
$pdo = Database::getConnection();

$flashSuccess = $_SESSION['adm_success'] ?? null;
$flashError = $_SESSION['adm_error'] ?? null;
unset($_SESSION['adm_success'], $_SESSION['adm_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'creer_compte') {
            $nom = trim((string) ($_POST['nom_complet'] ?? ''));
            $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
            $role = (string) ($_POST['role'] ?? '');
            $telephone = trim((string) ($_POST['telephone'] ?? ''));
            $password = (string) ($_POST['mot_de_passe'] ?? '');

            if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Veuillez saisir un nom complet et une adresse e-mail valide.');
            }
            if (!array_key_exists($role, ROLE_LABELS)) {
                throw new InvalidArgumentException('Rôle sélectionné invalide.');
            }
            if (mb_strlen($password) < 8) {
                throw new InvalidArgumentException('Le mot de passe initial doit contenir au moins 8 caractères.');
            }

            $exists = $pdo->prepare('SELECT id FROM utilisateurs WHERE email = :email LIMIT 1');
            $exists->execute([':email' => $email]);
            if ($exists->fetch()) {
                throw new RuntimeException('Un compte existe déjà avec cette adresse e-mail.');
            }

            $ins = $pdo->prepare(
                'INSERT INTO utilisateurs (nom_complet, email, mot_de_passe_hash, role, telephone, actif, doit_changer_mdp, cree_par)
                 VALUES (:nom, :email, :hash, :role, :tel, 1, 1, :cree_par)'
            );
            $ins->execute([
                ':nom' => $nom,
                ':email' => $email,
                ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => $role,
                ':tel' => $telephone !== '' ? $telephone : null,
                ':cree_par' => (int) $user['id'],
            ]);

            $_SESSION['adm_success'] = 'Le compte de ' . $nom . ' (' . ROLE_LABELS[$role] . ') a été créé. Un changement de mot de passe sera exigé à sa première connexion.';
        } elseif ($action === 'toggle_actif') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            if ($targetId === (int) $user['id']) {
                throw new RuntimeException('Vous ne pouvez pas désactiver votre propre compte.');
            }
            $upd = $pdo->prepare('UPDATE utilisateurs SET actif = 1 - actif WHERE id = :id');
            $upd->execute([':id' => $targetId]);
            $_SESSION['adm_success'] = 'Le statut du compte a été mis à jour.';
        } elseif ($action === 'reset_password') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $newPassword = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
            if (mb_strlen($newPassword) < 8) {
                throw new InvalidArgumentException('Le nouveau mot de passe doit contenir au moins 8 caractères.');
            }
            $upd = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe_hash = :hash, doit_changer_mdp = 1 WHERE id = :id');
            $upd->execute([
                ':hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                ':id' => $targetId,
            ]);
            $_SESSION['adm_success'] = 'Mot de passe réinitialisé. L\'utilisateur devra le changer à sa prochaine connexion.';
        }
    } catch (PDOException $e) {
        error_log('[Vigie IUA Comptes] ' . $e->getMessage());
        $_SESSION['adm_error'] = 'Opération impossible pour le moment.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $_SESSION['adm_error'] = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[Vigie IUA Comptes] ' . $e->getMessage());
        $_SESSION['adm_error'] = 'Une erreur technique est survenue.';
    }

    header('Location: ' . app_url('/admin/comptes.php'));
    exit;
}

$users = $pdo->query(
    'SELECT u.id, u.nom_complet, u.email, u.role, u.telephone, u.actif, u.doit_changer_mdp, u.created_at
     FROM utilisateurs u
     ORDER BY FIELD(u.role, \'admin\', \'direction\', \'directrice_corniche\', \'surveillant_general\'), u.nom_complet ASC'
)->fetchAll();

$pageTitle = 'Gestion des comptes';
$noIndexMeta = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="mb-3">
    <h1 class="h3 fw-semibold text-iua-deep mb-1">Administration — Gestion des comptes</h1>
    <p class="text-muted mb-0">
        Création des comptes et réinitialisation des mots de passe (aucune inscription libre ni mot de passe oublié).
    </p>
</div>

<ul class="nav nav-pills mb-4 gap-2">
    <li class="nav-item">
        <a class="nav-link active" href="<?= e(app_url('/admin/comptes.php')) ?>">Gestion des comptes</a>
    </li>
    <li class="nav-item">
        <a class="nav-link bg-white border" href="<?= e(app_url('/admin/journal_connexions.php')) ?>">Journal des connexions</a>
    </li>
</ul>

<?php if ($flashSuccess !== null): ?>
    <div class="alert alert-success shadow-sm"><?= e((string) $flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null): ?>
    <div class="alert alert-danger shadow-sm"><?= e((string) $flashError) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="iua-card">
            <div class="iua-card-header">
                <h2 class="h6 fw-semibold text-iua-deep mb-0">Créer un nouveau compte</h2>
            </div>
            <div class="p-4">
                <form method="post" action="<?= e(app_url('/admin/comptes.php')) ?>">
                    <?= Csrf::input() ?>
                    <input type="hidden" name="action" value="creer_compte">

                    <div class="mb-3">
                        <label for="nom_complet" class="form-label fw-semibold">Nom complet</label>
                        <input type="text" class="form-control" id="nom_complet" name="nom_complet" required>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Adresse e-mail</label>
                        <input type="email" class="form-control" id="email" name="email" required>
                    </div>

                    <div class="mb-3">
                        <label for="role" class="form-label fw-semibold">Rôle</label>
                        <select class="form-select" id="role" name="role" required>
                            <option value="direction">Direction IUA</option>
                            <option value="directrice_corniche">Directrice de la Corniche</option>
                            <option value="surveillant_general" selected>Surveillant général</option>
                            <option value="admin">Administrateur</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="telephone" class="form-label fw-semibold">Téléphone <span class="text-muted fw-normal">(facultatif)</span></label>
                        <input type="text" class="form-control" id="telephone" name="telephone" maxlength="30">
                    </div>

                    <div class="mb-3">
                        <label for="mot_de_passe" class="form-label fw-semibold">Mot de passe initial</label>
                        <input type="password" class="form-control" id="mot_de_passe" name="mot_de_passe" minlength="8" required>
                        <div class="form-text">Minimum 8 caractères. Un changement sera exigé dès la première connexion.</div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-iua-primary">Créer le compte</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="iua-card overflow-hidden">
            <div class="iua-card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-semibold text-iua-deep mb-0">Comptes enregistrés</h2>
                <span class="badge text-bg-primary"><?= count($users) ?></span>
            </div>
            <div class="p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Nom &amp; E-mail</th>
                                <th>Rôle</th>
                                <th>Statut</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($u['nom_complet']) ?></div>
                                        <div class="small text-muted"><?= e($u['email']) ?></div>
                                        <?php if (!empty($u['telephone'])): ?>
                                            <div class="small text-muted"><?= e($u['telephone']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-secondary"><?= e(ROLE_LABELS[$u['role']] ?? $u['role']) ?></span>
                                    </td>
                                    <td>
                                        <?php if ((int) $u['actif'] === 1): ?>
                                            <span class="badge text-bg-success">Actif</span>
                                        <?php else: ?>
                                            <span class="badge text-bg-danger">Désactivé</span>
                                        <?php endif; ?>
                                        <?php if ((int) ($u['doit_changer_mdp'] ?? 0) === 1): ?>
                                            <div class="mt-1">
                                                <span class="badge text-bg-warning">Mdp à changer</span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column gap-2">
                                            <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                                                <form method="post" action="<?= e(app_url('/admin/comptes.php')) ?>">
                                                    <?= Csrf::input() ?>
                                                    <input type="hidden" name="action" value="toggle_actif">
                                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                                    <button type="submit" class="btn btn-sm <?= (int) $u['actif'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                        <?= (int) $u['actif'] === 1 ? 'Désactiver' : 'Réactiver' ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" action="<?= e(app_url('/admin/comptes.php')) ?>" class="input-group input-group-sm">
                                                <?= Csrf::input() ?>
                                                <input type="hidden" name="action" value="reset_password">
                                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                                <input type="password" name="nouveau_mot_de_passe" class="form-control" minlength="8" placeholder="Nouveau mdp (8+)" required>
                                                <button type="submit" class="btn btn-outline-primary">Maj</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
