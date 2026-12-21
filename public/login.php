<?php
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Csrf.php';
require_once __DIR__ . '/../src/LimiteConnexion.php';
require_once __DIR__ . '/../src/PatientService.php';

if (Auth::estConnecte()) {
    header('Location: ' . Auth::pageAccueil());
    exit;
}

$erreur = '';
$identifiant = '';

$messageBlocage = fn(int $secondes) => 'Trop de tentatives de connexion. Réessayez dans '
    . max(1, (int) ceil($secondes / 60)) . ' minute(s).';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifiant = trim($_POST['identifiant'] ?? '');
    $motDePasse  = $_POST['mot_de_passe'] ?? '';

    // Un numéro de téléphone saisi avec des espaces ou des tirets est normalisé
    $login = preg_match('/^[+\d\s.\-()]+$/', $identifiant)
        ? PatientService::normaliserTelephone($identifiant)
        : $identifiant;

    if (!Csrf::verifier()) {
        $erreur = 'Votre session a expiré. Rechargez la page et réessayez.';
    } elseif (($attente = LimiteConnexion::secondesRestantes()) > 0) {
        $erreur = $messageBlocage($attente);
    } elseif ($identifiant === '' || $motDePasse === '') {
        $erreur = 'Veuillez remplir tous les champs.';
    } else {
        try {
            if (Auth::connecter($login, $motDePasse)) {
                LimiteConnexion::reinitialiser();
                header('Location: ' . Auth::pageAccueil());
                exit;
            }

            LimiteConnexion::enregistrerEchec();
            $attente = LimiteConnexion::secondesRestantes();
            $erreur  = $attente > 0 ? $messageBlocage($attente) : 'Identifiant ou mot de passe incorrect.';
        } catch (PDOException $e) {
            $erreur = 'Une erreur est survenue. Veuillez réessayer.';
        }
    }
}

$titrePage  = 'Connexion';
$pageActive = 'login';
$cssPage    = 'login.css';
require __DIR__ . '/../src/header.php';
?>

    <main id="contenu" class="page-connexion">

        <div class="conteneur connexion-conteneur">

            <!-- Illustration / Présentation -->
            <section class="connexion-presentation">

                <div class="presentation-contenu">

                    <span class="presentation-surtitre">
                        Espace sécurisé
                    </span>

                    <h1>Bienvenue dans votre espace personnel</h1>

                    <p>
                        Connectez-vous pour accéder à votre espace et
                        retrouver les informations liées à votre compte
                        sur Clinique Santé Plus.
                    </p>

                    <div class="presentation-avantage">
                        <div class="avantage-icone">✓</div>
                        <div>
                            <h3>Un espace personnel</h3>
                            <p>Retrouvez vos informations en un seul endroit.</p>
                        </div>
                    </div>

                    <div class="presentation-avantage">
                        <div class="avantage-icone">✓</div>
                        <div>
                            <h3>Un accès simplifié</h3>
                            <p>Profitez d'une interface simple et pratique.</p>
                        </div>
                    </div>

                </div>

                <div class="presentation-decoration decoration-1"></div>
                <div class="presentation-decoration decoration-2"></div>

            </section>


            <!-- Formulaire de connexion -->
            <section class="connexion-formulaire">

                <div class="connexion-carte">

                    <div class="connexion-logo">
                        <span class="connexion-logo-icone">+</span>
                    </div>

                    <div class="connexion-titre">
                        <h2>Connexion</h2>
                        <p>Accédez à votre compte personnel.</p>
                    </div>

<?php if ($erreur !== ''): ?>
    <div class="alerte alerte-erreur" role="alert">
      <?= htmlspecialchars($erreur) ?>
    </div>
<?php endif; ?>

                    <form action="" method="POST">

                        <?= Csrf::champ() ?>

                        <div class="champ-connexion">
                            <label for="identifiant">Identifiant ou numéro de téléphone</label>
                            <input
                                type="text"
                                id="identifiant"
                                name="identifiant"
                                value="<?= htmlspecialchars($identifiant) ?>"
                                placeholder="Saisissez votre identifiant ou numéro de téléphone"
                                required
                            >
                        </div>

                        <div class="champ-connexion">
                            <div class="label-mot-de-passe">
                                <label for="mot_de_passe">Mot de passe</label>
                            </div>

                            <input
                                type="password"
                                id="mot_de_passe"
                                name="mot_de_passe"
                                placeholder="Saisissez votre mot de passe"
                                required
                            >
                        </div>

                        <button type="submit" class="btn btn-principal bouton-connexion">
                            Se connecter
                        </button>

                    </form>

                    <div class="connexion-separation">
                        <span>ou</span>
                    </div>

                <div class="acces-admin">
                <span class="acces-admin-icone">👤</span>
                <p>
                <strong>Pas encore de compte ?</strong>
                <span>
                Créez votre compte patient pour suivre vos rendez-vous.
                <a href="inscription.php">Créer un compte</a>
                </span>
                </p>
                </div>

                </div>

                <p class="connexion-retour">
                    <a href="index.php">← Retour à l'accueil</a>
                </p>

            </section>

        </div>

    </main>

<?php require __DIR__ . '/../src/footer.php'; ?>