<?php
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/PatientService.php';
require_once __DIR__ . '/../src/MedecinService.php';
require_once __DIR__ . '/../src/SalleService.php';
require_once __DIR__ . '/../src/RendezVousService.php';
require_once __DIR__ . '/../src/RendezVousListe.php';
require_once __DIR__ . '/../src/Csrf.php';

Auth::exigerConnexion();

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

// Listes déroulantes
$patients = [];
foreach (PatientService::lister('', 1000) as $p) {
    $patients[$p['id_patient']] = $p['patient_nom'] . ' ' . $p['patient_postnom'] . ' ' . $p['patient_prenom'] . ' (' . $p['patient_telephone'] . ')';
}
$medecins = [];
foreach (MedecinService::lister('', '', 1000) as $m) {
    $medecins[$m['id_medecin']] = 'Dr ' . $m['medecin_prenom'] . ' ' . $m['medecin_nom'] . ' ' . $m['medecin_postnom'];
}
$salles = [];
foreach (SalleService::lister('', '', 1000) as $s) {
    $salles[$s['id_salle']] = $s['salle_nom'];
}
$tranches = Database::getConnection()
    ->query('SELECT id_tranche, tranche_minutes FROM tranche_horaire ORDER BY tranche_minutes')
    ->fetchAll(PDO::FETCH_KEY_PAIR);

$succes = $_SESSION['succes'] ?? '';
unset($_SESSION['succes']);

$erreurs      = [];
$propositions = [];
$action       = $_POST['action'] ?? '';
$idReport     = $action === 'reporter' ? (int) ($_POST['id_rdv'] ?? 0) : (int) ($_GET['reporter'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Csrf::verifier()) {
    $erreurs[] = 'Votre session a expiré. Rechargez la page et réessayez.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        if ($action === 'confirmer') {
            RendezVousService::confirmer((int) ($_POST['id_rdv'] ?? 0));
            $_SESSION['succes'] = 'Le rendez-vous a été confirmé.';
        } elseif ($action === 'annuler') {
            RendezVousService::annuler((int) ($_POST['id_rdv'] ?? 0));
            $_SESSION['succes'] = 'Le rendez-vous a été annulé.';
        } elseif ($action === 'creer') {
            $statut = isset($_POST['confirmer_direct']) ? 'Confirmé' : 'En attente';
            RendezVousService::creer($_POST, $statut);
            $_SESSION['succes'] = $statut === 'Confirmé' ? 'Le rendez-vous a été enregistré et confirmé.' : 'Le rendez-vous a été enregistré (en attente).';
        } elseif ($action === 'reporter') {
            RendezVousService::reporter($idReport, [
                'rdv_date'        => $_POST['rdv_date'] ?? '',
                'rdv_heure_debut' => $_POST['rdv_heure_debut'] ?? '',
                'id_tranche'      => $_POST['id_tranche'] ?? 0,
                'id_salle'        => $_POST['id_salle'] ?? 0,
            ]);
            $_SESSION['succes'] = 'Le rendez-vous a été reporté. Il doit être confirmé à nouveau.';
        }
        header('Location: liste-rendez-vous.php');
        exit;
    } catch (RendezVousRefuse $ex) {
        $erreurs   = $ex->erreurs();
        $pourAlt   = [];
        if ($action === 'creer') {
            $pourAlt = $_POST;
        } elseif ($action === 'reporter' && ($rdvAlt = RendezVousService::trouver($idReport))) {
            $pourAlt = [
                'id_medecin' => $rdvAlt['id_medecin'],
                'id_salle'   => $_POST['id_salle'] ?? $rdvAlt['id_salle'],
                'id_tranche' => $_POST['id_tranche'] ?? $rdvAlt['id_tranche'],
                'rdv_date'   => $_POST['rdv_date'] ?? '',
            ];
        }
        if ($pourAlt) {
            $propositions = RendezVousService::alternatives($pourAlt);
        }
    } catch (RuntimeException $ex) {
        $erreurs[] = $ex->getMessage();
    }
}

// Valeurs affichées dans les formulaires (réaffichées après une erreur ou une proposition)
$creation = $action === 'creer' ? $_POST : ($idReport > 0 ? [] : $_GET);
$nouveau  = fn(string $cle, string $defaut = '') => (string) ($creation[$cle] ?? $defaut);

$rdvReport = $idReport > 0 ? RendezVousService::trouver($idReport) : null;
if ($rdvReport && !in_array($rdvReport['rdv_statut'], ['En attente', 'Confirmé', 'Reporté'], true)) {
    $rdvReport = null;
}
$report = $action === 'reporter' ? $_POST : $_GET;
$valeurReport = fn(string $cle) => (string) ($report[$cle] ?? ($rdvReport[$cle] ?? ''));

// Filtres, liste et pagination
$filtres = [
    'recherche'  => trim($_GET['recherche'] ?? ''),
    'id_medecin' => (int) ($_GET['f_medecin'] ?? 0),
    'id_salle'   => (int) ($_GET['f_salle'] ?? 0),
    'date'       => trim($_GET['f_date'] ?? ''),
    'statut'     => trim($_GET['f_statut'] ?? ''),
];
$parPage = 10;
$total   = RendezVousListe::compter($filtres);
$nbPages = max(1, (int) ceil($total / $parPage));
$page    = min(max(1, (int) ($_GET['page'] ?? 1)), $nbPages);
$liste   = RendezVousListe::lister($filtres, $parPage, ($page - 1) * $parPage);
$debut   = $total > 0 ? ($page - 1) * $parPage + 1 : 0;
$fin     = min($total, $page * $parPage);

$parStatut = RendezVousListe::parStatut();
$totalRdv  = array_sum($parStatut);

$classesStatut = ['En attente' => 'attente', 'Confirmé' => 'confirme', 'Reporté' => 'reporte', 'Annulé' => 'annule', 'Terminé' => 'termine'];
$couleurs      = ['', 'avatar-vert', 'avatar-orange', 'avatar-violet', 'avatar-rose', 'avatar-bleu'];
$petit         = 'padding: 0.3rem 0.7rem; font-size: 0.85rem;';

$titrePage  = 'Liste des rendez-vous';
$pageActive = 'rendez-vous';
$cssPage    = 'liste-rendez-vous.css';
require __DIR__ . '/../src/header.php';
?>

<main id="contenu" class="administration">
    <div class="conteneur">

        <section class="entete-page-admin">
            <div>
                <span class="surtitre-admin">Gestion des consultations</span>
                <h1>Liste des rendez-vous</h1>
                <p>Créez, confirmez, reportez et annulez les rendez-vous de la clinique.</p>
            </div>

            <a href="#nouveau" class="btn btn-principal">
                + Nouveau rendez-vous
            </a>
        </section>

        <?php if ($succes !== ''): ?>
            <div class="alerte alerte-succes" role="status"><?= e($succes) ?></div>
        <?php endif; ?>

        <?php if ($erreurs): ?>
            <div class="alerte alerte-erreur" role="alert">
                <strong>Action refusée.</strong>
                <ul>
                    <?php foreach ($erreurs as $erreur): ?>
                        <li><?= e($erreur) ?></li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($propositions): ?>
                    <p>Créneaux proposés (cliquez pour préremplir le formulaire) :</p>
                    <ul>
                        <?php foreach ($propositions as $p): ?>
                            <?php
                            if ($action === 'reporter') {
                                $lien = 'liste-rendez-vous.php?' . http_build_query([
                                    'reporter' => $idReport, 'rdv_date' => $p['date'], 'rdv_heure_debut' => $p['heure'],
                                    'id_salle' => $p['id_salle'], 'id_tranche' => $_POST['id_tranche'] ?? '',
                                ]) . '#reporter';
                            } else {
                                $lien = 'liste-rendez-vous.php?' . http_build_query([
                                    'id_patient' => $_POST['id_patient'] ?? '', 'id_medecin' => $_POST['id_medecin'] ?? '',
                                    'id_tranche' => $_POST['id_tranche'] ?? '', 'equipement_requis' => $_POST['equipement_requis'] ?? '',
                                    'rdv_date' => $p['date'], 'rdv_heure_debut' => $p['heure'], 'id_salle' => $p['id_salle'],
                                ]) . '#nouveau';
                            }
                            ?>
                            <li>
                                <a href="<?= e($lien) ?>">
                                    <?= e(date('d/m/Y', strtotime($p['date']))) ?> à <?= e($p['heure']) ?>, <?= e($p['salle']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>


        <!-- Résumé -->
        <section class="resume-rendez-vous">

            <article class="carte-resume-rdv">
                <div class="resume-rdv-icone bleu">▣</div>
                <div>
                    <p>Total des rendez-vous</p>
                    <h2><?= $totalRdv ?></h2>
                </div>
            </article>

            <article class="carte-resume-rdv">
                <div class="resume-rdv-icone orange">◷</div>
                <div>
                    <p>En attente</p>
                    <h2><?= $parStatut['En attente'] ?></h2>
                </div>
            </article>

            <article class="carte-resume-rdv">
                <div class="resume-rdv-icone vert">✓</div>
                <div>
                    <p>Confirmés</p>
                    <h2><?= $parStatut['Confirmé'] ?></h2>
                </div>
            </article>

            <article class="carte-resume-rdv">
                <div class="resume-rdv-icone rouge">×</div>
                <div>
                    <p>Annulés</p>
                    <h2><?= $parStatut['Annulé'] ?></h2>
                </div>
            </article>

        </section>


        <!-- Nouveau rendez-vous -->
        <section class="panneau" id="nouveau" style="margin-bottom: 2rem;">
            <h2>Nouveau rendez-vous</h2>

            <form class="formulaire" action="liste-rendez-vous.php#nouveau" method="post">
                <?= Csrf::champ() ?>
                <input type="hidden" name="action" value="creer">

                <div class="formulaire-grille">
                    <div class="champ">
                        <label for="id_patient">Patient *</label>
                        <select id="id_patient" name="id_patient" required>
                            <option value="">Choisir un patient</option>
                            <?php foreach ($patients as $id => $nom): ?>
                                <option value="<?= (int) $id ?>" <?= $nouveau('id_patient') === (string) $id ? 'selected' : '' ?>><?= e($nom) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="id_medecin">Médecin *</label>
                        <select id="id_medecin" name="id_medecin" required>
                            <option value="">Choisir un médecin</option>
                            <?php foreach ($medecins as $id => $nom): ?>
                                <option value="<?= (int) $id ?>" <?= $nouveau('id_medecin') === (string) $id ? 'selected' : '' ?>><?= e($nom) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="id_salle">Salle *</label>
                        <select id="id_salle" name="id_salle" required>
                            <option value="">Choisir une salle</option>
                            <?php foreach ($salles as $id => $nom): ?>
                                <option value="<?= (int) $id ?>" <?= $nouveau('id_salle') === (string) $id ? 'selected' : '' ?>><?= e($nom) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="rdv_date">Date *</label>
                        <input type="date" id="rdv_date" name="rdv_date" required min="<?= date('Y-m-d') ?>" value="<?= e($nouveau('rdv_date')) ?>">
                    </div>
                    <div class="champ">
                        <label for="rdv_heure_debut">Heure de début *</label>
                        <input type="time" id="rdv_heure_debut" name="rdv_heure_debut" required value="<?= e($nouveau('rdv_heure_debut')) ?>">
                    </div>
                    <div class="champ">
                        <label for="id_tranche">Durée *</label>
                        <select id="id_tranche" name="id_tranche" required>
                            <?php foreach ($tranches as $id => $minutes): ?>
                                <option value="<?= (int) $id ?>" <?= $nouveau('id_tranche') === (string) $id ? 'selected' : '' ?>><?= e(duree((int) $minutes)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="equipement_requis">Équipement requis</label>
                        <select id="equipement_requis" name="equipement_requis">
                            <option value="">Aucun</option>
                            <?php foreach (SalleService::equipements() as $eq): ?>
                                <option value="<?= e($eq) ?>" <?= $nouveau('equipement_requis') === $eq ? 'selected' : '' ?>><?= e($eq) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <label style="display: inline-flex; gap: 0.5rem; align-items: center;">
                    <input type="checkbox" name="confirmer_direct" value="1" style="width: auto;" <?= isset($creation['confirmer_direct']) ? 'checked' : '' ?>>
                    Confirmer immédiatement
                </label>

                <div class="formulaire-actions">
                    <button type="submit" class="btn btn-principal">Enregistrer le rendez-vous</button>
                </div>
            </form>
        </section>


        <!-- Report d'un rendez-vous -->
        <?php if ($rdvReport): ?>
            <section class="panneau" id="reporter" style="margin-bottom: 2rem;">
                <h2>Reporter le rendez-vous RDV-<?= str_pad($rdvReport['id_rdv'], 3, '0', STR_PAD_LEFT) ?></h2>
                <p class="texte-doux">
                    Actuellement le <?= e(date('d/m/Y', strtotime($rdvReport['rdv_date']))) ?> à <?= e(substr($rdvReport['rdv_heure_debut'], 0, 5)) ?>
                    (<?= e($medecins[$rdvReport['id_medecin']] ?? '') ?>).
                </p>

                <form class="formulaire" action="liste-rendez-vous.php?reporter=<?= (int) $rdvReport['id_rdv'] ?>#reporter" method="post">
                    <?= Csrf::champ() ?>
                    <input type="hidden" name="action" value="reporter">
                    <input type="hidden" name="id_rdv" value="<?= (int) $rdvReport['id_rdv'] ?>">

                    <div class="formulaire-grille">
                        <div class="champ">
                            <label for="r_date">Nouvelle date *</label>
                            <input type="date" id="r_date" name="rdv_date" required min="<?= date('Y-m-d') ?>" value="<?= e($valeurReport('rdv_date')) ?>">
                        </div>
                        <div class="champ">
                            <label for="r_heure">Nouvelle heure *</label>
                            <input type="time" id="r_heure" name="rdv_heure_debut" required value="<?= e(substr($valeurReport('rdv_heure_debut'), 0, 5)) ?>">
                        </div>
                        <div class="champ">
                            <label for="r_salle">Salle *</label>
                            <select id="r_salle" name="id_salle" required>
                                <?php foreach ($salles as $id => $nom): ?>
                                    <option value="<?= (int) $id ?>" <?= $valeurReport('id_salle') === (string) $id ? 'selected' : '' ?>><?= e($nom) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="champ">
                            <label for="r_tranche">Durée *</label>
                            <select id="r_tranche" name="id_tranche" required>
                                <?php foreach ($tranches as $id => $minutes): ?>
                                    <option value="<?= (int) $id ?>" <?= $valeurReport('id_tranche') === (string) $id ? 'selected' : '' ?>><?= e(duree((int) $minutes)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="formulaire-actions">
                        <button type="submit" class="btn btn-principal">Reporter</button>
                        <a href="liste-rendez-vous.php" class="btn btn-secondaire">Annuler</a>
                    </div>
                </form>
            </section>
        <?php endif; ?>


        <!-- Filtres -->
        <section class="section-liste-rdv">

            <div class="titre-section-admin">
                <div>
                    <h2>Tous les rendez-vous</h2>
                    <p>Filtrez par médecin, salle, date ou statut.</p>
                </div>
            </div>

            <form class="filtres-rdv" action="liste-rendez-vous.php" method="get">

                <div class="recherche-rdv">
                    <span>⌕</span>
                    <input type="search" name="recherche" placeholder="Rechercher un patient ou un médecin..."
                           aria-label="Rechercher" value="<?= e($filtres['recherche']) ?>">
                </div>

                <select name="f_medecin" aria-label="Filtrer par médecin">
                    <option value="">Tous les médecins</option>
                    <?php foreach ($medecins as $id => $nom): ?>
                        <option value="<?= (int) $id ?>" <?= $filtres['id_medecin'] === (int) $id ? 'selected' : '' ?>><?= e($nom) ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="f_salle" aria-label="Filtrer par salle">
                    <option value="">Toutes les salles</option>
                    <?php foreach ($salles as $id => $nom): ?>
                        <option value="<?= (int) $id ?>" <?= $filtres['id_salle'] === (int) $id ? 'selected' : '' ?>><?= e($nom) ?></option>
                    <?php endforeach; ?>
                </select>

                <input type="date" name="f_date" aria-label="Filtrer par date" value="<?= e($filtres['date']) ?>">

                <select name="f_statut" aria-label="Filtrer par statut">
                    <option value="">Tous les statuts</option>
                    <?php foreach (RendezVousService::STATUTS as $st): ?>
                        <option value="<?= e($st) ?>" <?= $filtres['statut'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn btn-secondaire">Filtrer</button>

            </form>


            <!-- Tableau -->
            <div class="tableau-rdv">
                <div class="tableau-defilant">
                    <table>
                        <thead>
                            <tr>
                                <th>Référence</th>
                                <th>Patient</th>
                                <th>Médecin</th>
                                <th>Salle</th>
                                <th>Date</th>
                                <th>Heure</th>
                                <th>Statut</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (!$liste): ?>
                                <tr><td colspan="8">Aucun rendez-vous trouvé.</td></tr>
                            <?php endif; ?>

                            <?php foreach ($liste as $i => $r): ?>
                                <?php
                                $nomPatient = $r['patient_nom'] . ' ' . $r['patient_postnom'] . ' ' . $r['patient_prenom'];
                                $initiales  = mb_strtoupper(mb_substr($r['patient_prenom'], 0, 1) . mb_substr($r['patient_nom'], 0, 1));
                                $actif      = in_array($r['rdv_statut'], ['En attente', 'Confirmé', 'Reporté'], true);
                                $confirmable = in_array($r['rdv_statut'], ['En attente', 'Reporté'], true);
                                ?>
                                <tr>
                                    <td>RDV-<?= str_pad($r['id_rdv'], 3, '0', STR_PAD_LEFT) ?></td>
                                    <td>
                                        <div class="patient-identite">
                                            <span class="avatar-rdv <?= $couleurs[$i % count($couleurs)] ?>"><?= e($initiales) ?></span>
                                            <strong><?= e($nomPatient) ?></strong>
                                        </div>
                                    </td>
                                    <td>Dr <?= e($r['medecin_prenom'] . ' ' . $r['medecin_nom']) ?></td>
                                    <td><?= e($r['salle_nom']) ?></td>
                                    <td><?= e(date('d/m/Y', strtotime($r['rdv_date']))) ?></td>
                                    <td><?= e(substr($r['rdv_heure_debut'], 0, 5)) ?> – <?= e(substr($r['rdv_heure_fin'], 0, 5)) ?></td>
                                    <td><span class="statut-rdv <?= $classesStatut[$r['rdv_statut']] ?>"><?= e($r['rdv_statut']) ?></span></td>
                                    <td>
                                        <?php if ($actif): ?>
                                            <div style="display: flex; flex-wrap: wrap; gap: 0.4rem;">
                                                <?php if ($confirmable): ?>
                                                    <form action="liste-rendez-vous.php" method="post">
                                                        <?= Csrf::champ() ?>
                                                        <input type="hidden" name="action" value="confirmer">
                                                        <input type="hidden" name="id_rdv" value="<?= (int) $r['id_rdv'] ?>">
                                                        <button type="submit" class="btn btn-principal" style="<?= $petit ?>">Confirmer</button>
                                                    </form>
                                                <?php endif; ?>

                                                <a href="liste-rendez-vous.php?reporter=<?= (int) $r['id_rdv'] ?>#reporter" class="btn btn-secondaire" style="<?= $petit ?>">Reporter</a>

                                                <form action="liste-rendez-vous.php" method="post" onsubmit="return confirm('Annuler ce rendez-vous ?');">
                                                    <?= Csrf::champ() ?>
                                                    <input type="hidden" name="action" value="annuler">
                                                    <input type="hidden" name="id_rdv" value="<?= (int) $r['id_rdv'] ?>">
                                                    <button type="submit" class="btn btn-danger" style="<?= $petit ?>">Annuler</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pagination-rdv">
                    <span>Affichage de <?= $debut ?> à <?= $fin ?> sur <?= $total ?> rendez-vous</span>

                    <div>
                        <form action="liste-rendez-vous.php" method="get" style="display: contents;">
                            <input type="hidden" name="recherche" value="<?= e($filtres['recherche']) ?>">
                            <input type="hidden" name="f_medecin" value="<?= (int) $filtres['id_medecin'] ?>">
                            <input type="hidden" name="f_salle" value="<?= (int) $filtres['id_salle'] ?>">
                            <input type="hidden" name="f_date" value="<?= e($filtres['date']) ?>">
                            <input type="hidden" name="f_statut" value="<?= e($filtres['statut']) ?>">
                            <button type="submit" name="page" value="<?= $page - 1 ?>" <?= $page <= 1 ? 'disabled' : '' ?>>Précédent</button>
                            <?php for ($n = max(1, $page - 2); $n <= min($nbPages, $page + 2); $n++): ?>
                                <button type="submit" name="page" value="<?= $n ?>" <?= $n === $page ? 'class="page-active"' : '' ?>><?= $n ?></button>
                            <?php endfor; ?>
                            <button type="submit" name="page" value="<?= $page + 1 ?>" <?= $page >= $nbPages ? 'disabled' : '' ?>>Suivant</button>
                        </form>
                    </div>
                </div>
            </div>

        </section>

    </div>
</main>

<?php require __DIR__ . '/../src/footer.php'; ?>