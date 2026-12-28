<?php
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Csrf.php';
require_once __DIR__ . '/../src/Inscription.php';

if (Auth::estConnecte()) {
    header('Location: ' . Auth::pageAccueil());
    exit;
}

function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

$erreurs = [];
$donnees = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $donnees = $_POST;

    if (!empty($_POST['site_web'])) {
        // Champ piège rempli : c'est un robot
        header('Location: index.php');
        exit;
    }

    if (!Csrf::verifier()) {
        $erreurs[] = 'Votre session a expiré. Rechargez la page et réessayez.';
    } else {
        $erreurs = Inscription::valider($donnees);

        if (!$erreurs) {
            try {
                Inscription::creer($donnees);
                Auth::connecter(PatientService::normaliserTelephone($donnees['patient_telephone']), $donnees['mot_de_passe']);
                $_SESSION['succes'] = 'Votre compte a été créé. Bienvenue !';
                header('Location: ' . Auth::pageAccueil());
                exit;
            } catch (RuntimeException $ex) {
                $erreurs[] = $ex->getMessage();
            }
        }
    }
}

// Les mots de passe ne sont jamais réaffichés
$val = fn(string $cle) => (string) ($donnees[$cle] ?? '');

$titrePage  = 'Créer un compte';
$pageActive = '';
require __DIR__ . '/../src/header.php';
?>

    <main id="contenu" class="conteneur" style="max-width: 720px; margin-inline: auto;">

        <div class="page-entete">
            <h1>Créer un compte patient</h1>
            <p class="texte">Suivez vos rendez-vous (en attente, confirmés, reportés ou annulés) et réservez plus vite. Votre numéro de téléphone sera votre identifiant de connexion.</p>
        </div>

        <section class="panneau">

            <?php if ($erreurs): ?>
                <div class="alerte alerte-erreur" role="alert">
                    <ul>
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= e($erreur) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form class="formulaire" action="inscription.php" method="post">
                <?= Csrf::champ() ?>

                <div class="formulaire-grille">
                    <div class="champ">
                        <label for="patient_nom">Nom *</label>
                        <input type="text" id="patient_nom" name="patient_nom" maxlength="100" required value="<?= e($val('patient_nom')) ?>">
                    </div>
                    <div class="champ">
                        <label for="patient_postnom">Postnom *</label>
                        <input type="text" id="patient_postnom" name="patient_postnom" maxlength="100" required value="<?= e($val('patient_postnom')) ?>">
                    </div>
                    <div class="champ">
                        <label for="patient_prenom">Prénom *</label>
                        <input type="text" id="patient_prenom" name="patient_prenom" maxlength="100" required value="<?= e($val('patient_prenom')) ?>">
                    </div>
                    <div class="champ">
                        <label for="patient_sexe">Sexe *</label>
                        <select id="patient_sexe" name="patient_sexe" required>
                            <option value="">Choisir</option>
                            <option value="M" <?= $val('patient_sexe') === 'M' ? 'selected' : '' ?>>Masculin</option>
                            <option value="F" <?= $val('patient_sexe') === 'F' ? 'selected' : '' ?>>Féminin</option>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="patient_telephone">Téléphone *</label>
                        <input type="tel" id="patient_telephone" name="patient_telephone" maxlength="20" required
                               placeholder="+243 ..." autocomplete="tel" value="<?= e($val('patient_telephone')) ?>">
                    </div>
                    <div class="champ"></div>
                    <div class="champ">
                        <label for="mot_de_passe">Mot de passe *</label>
                        <input type="password" id="mot_de_passe" name="mot_de_passe" minlength="8" maxlength="72" required autocomplete="new-password">
                    </div>
                    <div class="champ">
                        <label for="mot_de_passe_confirmation">Confirmer le mot de passe *</label>
                        <input type="password" id="mot_de_passe_confirmation" name="mot_de_passe_confirmation" minlength="8" maxlength="72" required autocomplete="new-password">
                    </div>
                </div>

                <!-- Champ piège contre les robots : laissé vide par les vrais visiteurs -->
                <div style="position: absolute; left: -9999px;" aria-hidden="true">
                    <label>Ne pas remplir
                        <input type="text" name="site_web" tabindex="-1" autocomplete="off">
                    </label>
                </div>

                <p class="aide">Si votre numéro est déjà connu de la clinique (ancien patient ou demande précédente), contactez la clinique pour activer votre compte.</p>

                <div class="formulaire-actions">
                    <button type="submit" class="btn btn-principal">Créer mon compte</button>
                    <a href="login.php" class="btn btn-secondaire">J'ai déjà un compte</a>
                </div>
            </form>

        </section>

    </main>

<?php require __DIR__ . '/../src/footer.php'; ?>