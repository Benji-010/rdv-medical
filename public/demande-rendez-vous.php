<?php
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/MedecinService.php';
require_once __DIR__ . '/../src/SalleService.php';
require_once __DIR__ . '/../src/DemandeRendezVous.php';
require_once __DIR__ . '/../src/Csrf.php';

Auth::demarrerSession();

// L'admin gère les rendez-vous depuis sa liste
if (Auth::estAdmin()) {
    header('Location: liste-rendez-vous.php#nouveau');
    exit;
}

$idPatient  = Auth::idPatient();
$estPatient = $idPatient !== null;
$patient    = $estPatient ? (PatientService::trouver($idPatient) ?? []) : [];

function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function duree(int $minutes): string
{
    if ($minutes < 60) {
        return $minutes . ' min';
    }
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return $m === 0 ? $h . ' h' : $h . ' h ' . $m;
}

$succes = $_SESSION['succes'] ?? '';
unset($_SESSION['succes']);

$erreurs      = [];
$propositions = [];
$donnees      = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Csrf::verifier()) {
    $donnees = $_POST;
    $erreurs[] = 'Votre session a expiré. Rechargez la page et réessayez.';
} else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $donnees = $_POST;

    // Champ piège caché : seul un robot le remplit, on feint d'accepter sans rien enregistrer
    if (!empty($_POST['site_web'])) {
        $_SESSION['succes'] = 'Votre demande a bien été envoyée.';
        header('Location: demande-rendez-vous.php');
        exit;
    }

    // Clic sur un créneau proposé : on remplace la date et l'heure puis on renvoie la demande
    if (preg_match('/^(\d{4}-\d{2}-\d{2})\|(\d{2}:\d{2})$/', $_POST['choix'] ?? '', $m)) {
        $donnees['rdv_date']        = $m[1];
        $donnees['rdv_heure_debut'] = $m[2];
    }

    $resultat = $estPatient
        ? DemandeRendezVous::soumettrePourPatient($idPatient, $donnees)
        : DemandeRendezVous::soumettre($donnees);

    if ($resultat['id']) {
        $reference = 'RDV-' . str_pad($resultat['id'], 3, '0', STR_PAD_LEFT);

        if ($estPatient) {
            $_SESSION['succes'] = "Votre demande a bien été envoyée (référence $reference). Suivez son état ici.";
            header('Location: mes-rendez-vous.php');
        } else {
            $_SESSION['succes'] = "Votre demande a bien été envoyée (référence $reference). La clinique la confirmera dans les meilleurs délais.";
            header('Location: demande-rendez-vous.php');
        }
        exit;
    }

    $erreurs      = $resultat['erreurs'];
    $propositions = $resultat['propositions'];
}

$val = fn(string $cle, string $defaut = '') => (string) ($donnees[$cle] ?? $defaut);

$medecins = MedecinService::lister('', '', 1000);
$tranches = Database::getConnection()
    ->query('SELECT id_tranche, tranche_minutes FROM tranche_horaire ORDER BY tranche_minutes')
    ->fetchAll(PDO::FETCH_KEY_PAIR);

$titrePage  = 'Prendre rendez-vous';
$pageActive = '';
$cssPage    = 'demande-rendez-vous.css';
require __DIR__ . '/../src/header.php';
?>

    <main id="contenu">

        <!-- Introduction -->
        <section class="intro-rendez-vous">
            <div class="conteneur">
                <span class="surtitre">Votre santé, notre priorité</span>

                <h1>Demande de rendez-vous</h1>

                <p>
                    Remplissez le formulaire ci-dessous pour effectuer une
                    demande de consultation auprès de l'un de nos médecins.
                </p>
            </div>
        </section>


        <!-- Formulaire -->
        <section class="section-rendez-vous">
            <div class="conteneur">

                <div class="formulaire-conteneur">

                    <div class="formulaire-entete">
                        <h2><?= $estPatient ? 'Votre rendez-vous' : 'Informations du patient' ?></h2>
                        <p>Les champs marqués d'un astérisque (*) sont obligatoires.</p>
                    </div>

                    <?php if ($succes !== ''): ?>
                        <div class="alerte alerte-succes" role="status"><?= e($succes) ?></div>
                    <?php endif; ?>

                    <?php if ($erreurs): ?>
                        <div class="alerte alerte-erreur" role="alert">
                            <ul>
                                <?php foreach ($erreurs as $erreur): ?>
                                    <li><?= e($erreur) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form class="formulaire-rendez-vous" action="demande-rendez-vous.php" method="POST">

                        <?= Csrf::champ() ?>

                        <div class="groupe-champs">
                            
                                <?php if ($estPatient): ?>
                            <div class="champ-rendez-vous champ-complet">
                                <p>
                                    Demande faite au nom de
                                    <strong><?= e(($patient['patient_prenom'] ?? '') . ' ' . ($patient['patient_nom'] ?? '')) ?></strong>
                                    (<?= e($patient['patient_telephone'] ?? '') ?>).
                                </p>
                            </div>
                           <?php else: ?>

                            <div class="champ-rendez-vous">
                            <label for="patient_nom">Nom *</label>
                                <input type="text" id="patient_nom" name="patient_nom" maxlength="100" required
                                       placeholder="Votre nom" value="<?= e($val('patient_nom')) ?>">
                            </div>

                            <div class="champ-rendez-vous">
                                <label for="patient_postnom">Postnom *</label>
                                <input type="text" id="patient_postnom" name="patient_postnom" maxlength="100" required
                                       placeholder="Votre postnom" value="<?= e($val('patient_postnom')) ?>">
                            </div>

                            <div class="champ-rendez-vous">
                                <label for="patient_prenom">Prénom *</label>
                                <input type="text" id="patient_prenom" name="patient_prenom" maxlength="100" required
                                       placeholder="Votre prénom" value="<?= e($val('patient_prenom')) ?>">
                            </div>

                            <div class="champ-rendez-vous">
                                <label for="patient_sexe">Sexe *</label>
                                <select id="patient_sexe" name="patient_sexe" required>
                                    <option value="">Choisissez</option>
                                    <option value="M" <?= $val('patient_sexe') === 'M' ? 'selected' : '' ?>>Masculin</option>
                                    <option value="F" <?= $val('patient_sexe') === 'F' ? 'selected' : '' ?>>Féminin</option>
                                </select>
                            </div>

                            <div class="champ-rendez-vous champ-complet">
                                <label for="patient_telephone">Téléphone *</label>
                                <input type="tel" id="patient_telephone" name="patient_telephone" maxlength="20" required
                                       placeholder="+243 ..." value="<?= e($val('patient_telephone')) ?>">
                            </div>

                            <?php endif; ?>

                            <div class="champ-rendez-vous champ-complet">
                                <label for="id_medecin">Médecin souhaité *</label>
                                <select id="id_medecin" name="id_medecin" required>
                                    <option value="">Choisissez un médecin</option>
                                    <?php foreach ($medecins as $m): ?>
                                        <option value="<?= (int) $m['id_medecin'] ?>" <?= $val('id_medecin') === (string) $m['id_medecin'] ? 'selected' : '' ?>>
                                            Dr <?= e($m['medecin_prenom'] . ' ' . $m['medecin_nom']) ?> — <?= e($m['medecin_specialite']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="champ-rendez-vous champ-complet">
                                <label for="equipement_requis">Type de consultation</label>
                                <select id="equipement_requis" name="equipement_requis">
                                    <option value="">Consultation générale</option>
                                    <?php foreach (SalleService::equipements() as $eq): ?>
                                        <option value="<?= e($eq) ?>" <?= $val('equipement_requis') === $eq ? 'selected' : '' ?>>Examen : <?= e($eq) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="champ-rendez-vous">
                                <label for="rdv_date">Date souhaitée *</label>
                                <input type="date" id="rdv_date" name="rdv_date" required min="<?= date('Y-m-d') ?>"
                                       value="<?= e($val('rdv_date')) ?>">
                            </div>

                            <div class="champ-rendez-vous">
                                <label for="rdv_heure_debut">Heure souhaitée *</label>
                                <select id="rdv_heure_debut" name="rdv_heure_debut" required>
                                    <option value="">Choisissez une heure</option>
                                    <?php for ($min = 8 * 60; $min <= 16 * 60 + 30; $min += 30): ?>
                                        <?php $h = sprintf('%02d:%02d', intdiv($min, 60), $min % 60); ?>
                                        <option value="<?= $h ?>" <?= substr($val('rdv_heure_debut'), 0, 5) === $h ? 'selected' : '' ?>><?= $h ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>

                            <div class="champ-rendez-vous champ-complet">
                                <label for="id_tranche">Durée *</label>
                                <select id="id_tranche" name="id_tranche" required>
                                    <?php foreach ($tranches as $id => $minutes): ?>
                                        <option value="<?= (int) $id ?>" <?= $val('id_tranche') === (string) $id ? 'selected' : '' ?>><?= e(duree((int) $minutes)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                        </div>

                        <!-- Champ piège contre les robots : laissé vide par les vrais visiteurs -->
                        <div style="position: absolute; left: -9999px;" aria-hidden="true">
                            <label>Ne pas remplir
                                <input type="text" name="site_web" tabindex="-1" autocomplete="off">
                            </label>
                        </div>

                        <?php if ($propositions): ?>
                            <div class="champ-rendez-vous champ-complet">
                                <p>Créneaux disponibles avec ce médecin (cliquez pour envoyer la demande) :</p>
                                <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
                                    <?php foreach ($propositions as $p): ?>
                                        <button type="submit" name="choix" value="<?= e($p['date'] . '|' . $p['heure']) ?>" class="btn btn-secondaire">
                                            <?= e(date('d/m/Y', strtotime($p['date']))) ?> à <?= e($p['heure']) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="actions-formulaire">
                            <a href="demande-rendez-vous.php" class="btn btn-secondaire">
                                Réinitialiser
                            </a>

                            <button type="submit" class="btn btn-principal">
                                Envoyer la demande
                            </button>
                        </div>

                    </form>

                </div>

            </div>
        </section>


        <!-- Informations complémentaires -->
        <section class="info-rendez-vous">
            <div class="conteneur info-rendez-vous-interieur">

                <div>
                    <h2>Besoin d'informations ?</h2>
                    <p>
                        Notre équipe est disponible pour vous renseigner
                        sur les consultations et les horaires.
                    </p>
                </div>

                <a href="disponibilites.php" class="btn btn-secondaire">
                    Voir les disponibilités
                </a>

            </div>
        </section>

    </main>

<?php require __DIR__ . '/../src/footer.php'; ?>