<?php
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Csrf.php';
require_once __DIR__ . '/../src/PatientService.php';
require_once __DIR__ . '/../src/RendezVousService.php';
require_once __DIR__ . '/../src/RendezVousListe.php';

Auth::exigerPatient();

function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

// Toujours lu dans la session : jamais dans l'adresse ni dans un formulaire
$idPatient = (int) Auth::idPatient();

$succes = $_SESSION['succes'] ?? '';
$erreur = $_SESSION['erreur'] ?? '';
unset($_SESSION['succes'], $_SESSION['erreur']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verifier()) {
        $_SESSION['erreur'] = 'Votre session a expiré. Rechargez la page et réessayez.';
    } else {
        try {
            RendezVousService::annulerPourPatient((int) ($_POST['id_rdv'] ?? 0), $idPatient);
            $_SESSION['succes'] = 'Votre rendez-vous a été annulé.';
        } catch (RuntimeException $ex) {
            $_SESSION['erreur'] = $ex->getMessage();
        }
    }
    header('Location: mes-rendez-vous.php');
    exit;
}

$patient    = PatientService::trouver($idPatient);
$fuseau     = new DateTimeZone('Africa/Kinshasa');
$maintenant = new DateTime('now', $fuseau);

// À venir : rendez-vous actifs pas encore passés ; le reste va dans l'historique
$aVenir     = [];
$historique = [];
foreach (RendezVousListe::duPatient($idPatient) as $r) {
    $debut = new DateTime($r['rdv_date'] . ' ' . $r['rdv_heure_debut'], $fuseau);
    $actif = in_array($r['rdv_statut'], ['En attente', 'Confirmé', 'Reporté'], true);

    if ($actif && $debut > $maintenant) {
        $aVenir[] = $r;
    } else {
        $historique[] = $r;
    }
}
$aVenir = array_reverse($aVenir); // le plus proche en premier

$classes = ['En attente' => 'badge-attente', 'Confirmé' => 'badge-confirme', 'Reporté' => 'badge-reporte',
            'Annulé' => 'badge-annule', 'Terminé' => 'badge-termine'];
$libelles = ['En attente' => 'En attente', 'Confirmé' => 'Confirmé', 'Reporté' => 'Reporté',
             'Annulé' => 'Annulé ou refusé', 'Terminé' => 'Terminé'];
$explications = [
    'En attente' => 'Votre demande est en cours d’examen par la clinique.',
    'Confirmé'   => 'Votre rendez-vous est confirmé.',
    'Reporté'    => 'La clinique a déplacé votre rendez-vous à cette nouvelle date. Il sera confirmé prochainement.',
    'Annulé'     => 'Ce rendez-vous a été annulé ou refusé. Vous pouvez faire une nouvelle demande.',
    'Terminé'    => 'Cette consultation a eu lieu.',
];

$sections = [
    ['titre' => 'Rendez-vous à venir', 'lignes' => $aVenir, 'actions' => true,
     'vide' => 'Vous n’avez aucun rendez-vous à venir.'],
    ['titre' => 'Historique', 'lignes' => $historique, 'actions' => false,
     'vide' => 'Aucun rendez-vous dans l’historique.'],
];

$petit = 'padding: 0.3rem 0.7rem; font-size: 0.85rem;';

$titrePage  = 'Mes rendez-vous';
$pageActive = 'mes-rendez-vous';
require __DIR__ . '/../src/header.php';
?>

    <main id="contenu" class="conteneur">

        <div class="page-entete" style="display: flex; flex-wrap: wrap; gap: 1rem; justify-content: space-between; align-items: end;">
            <div>
                <h1>Mes rendez-vous</h1>
                <p class="texte">Bonjour <?= e($patient['patient_prenom'] ?? '') ?>, suivez ici l’état de vos demandes et de vos rendez-vous.</p>
            </div>
            <a href="demande-rendez-vous.php" class="btn btn-principal">Prendre un nouveau rendez-vous</a>
        </div>

        <?php if ($succes !== ''): ?>
            <div class="alerte alerte-succes" role="status"><?= e($succes) ?></div>
        <?php endif; ?>

        <?php if ($erreur !== ''): ?>
            <div class="alerte alerte-erreur" role="alert"><?= e($erreur) ?></div>
        <?php endif; ?>

        <?php foreach ($sections as $section): ?>
            <section class="section-page" aria-label="<?= e($section['titre']) ?>">
                <h2><?= e($section['titre']) ?></h2>

                <?php if (!$section['lignes']): ?>
                    <p class="texte-doux"><?= e($section['vide']) ?></p>
                <?php else: ?>
                    <div class="tableau-defilant">
                        <table>
                            <thead>
                                <tr>
                                    <th>Référence</th>
                                    <th>Date</th>
                                    <th>Heure</th>
                                    <th>Médecin</th>
                                    <th>Salle</th>
                                    <th>Statut</th>
                                    <?php if ($section['actions']): ?><th>Action</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($section['lignes'] as $r): ?>
                                    <tr>
                                        <td>RDV-<?= str_pad($r['id_rdv'], 3, '0', STR_PAD_LEFT) ?></td>
                                        <td><?= e(date('d/m/Y', strtotime($r['rdv_date']))) ?></td>
                                        <td><?= e(substr($r['rdv_heure_debut'], 0, 5)) ?> – <?= e(substr($r['rdv_heure_fin'], 0, 5)) ?></td>
                                        <td>
                                            Dr <?= e($r['medecin_prenom'] . ' ' . $r['medecin_nom']) ?><br>
                                            <small class="texte-doux"><?= e($r['medecin_specialite']) ?></small>
                                        </td>
                                        <td><?= e($r['salle_nom']) ?></td>
                                        <td>
                                            <span class="badge <?= $classes[$r['rdv_statut']] ?>"><?= e($libelles[$r['rdv_statut']]) ?></span><br>
                                            <small class="texte-doux"><?= e($explications[$r['rdv_statut']]) ?></small>
                                        </td>
                                        <?php if ($section['actions']): ?>
                                            <td>
                                                <form action="mes-rendez-vous.php" method="post"
                                                      onsubmit="return confirm('Annuler ce rendez-vous ?');">
                                                    <?= Csrf::champ() ?>
                                                    <input type="hidden" name="id_rdv" value="<?= (int) $r['id_rdv'] ?>">
                                                    <button type="submit" class="btn btn-danger" style="<?= $petit ?>">Annuler</button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

    </main>

<?php require __DIR__ . '/../src/footer.php'; ?>