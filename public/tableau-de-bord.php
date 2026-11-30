<?php
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Statistiques.php';
require_once __DIR__ . '/../src/RendezVousListe.php';

Auth::exigerConnexion();

function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

$aujourdhui = (new DateTime('today', new DateTimeZone('Africa/Kinshasa')))->format('Y-m-d');

$nbPatients = Statistiques::nombrePatients();
$nbMedecins = Statistiques::nombreMedecins();
$nbAujourdhui = Statistiques::totalRendezVous($aujourdhui, $aujourdhui);
$nbAttente  = Statistiques::enAttente();
$recents    = RendezVousListe::recents(5);

$classesBadge = ['En attente' => 'badge-en-attente', 'Confirmé' => 'badge-confirme', 'Reporté' => 'badge-reporte',
                 'Annulé' => 'badge-annule', 'Terminé' => 'badge-termine'];
$avatars = ['', 'avatar-2', 'avatar-3', 'avatar-4'];

$titrePage  = 'Tableau de bord';
$pageActive = 'tableau-de-bord';
$cssPage    = 'tableau-de-bord.css';
require __DIR__ . '/../src/header.php';
?>

    <main id="contenu" class="administration">

        <div class="conteneur">

            <!-- Bienvenue -->
            <section class="bienvenue-admin">
                <div>
                    <span class="surtitre-admin">Espace administration</span>
                    <h1>Bienvenue, <?= e($_SESSION['utilisateur_login'] ?? 'Administrateur') ?> !</h1>
                    <p>
                        Voici un aperçu de l'activité de votre clinique.
                        Gérez vos patients, vos médecins et vos rendez-vous
                        depuis cet espace.
                    </p>
                </div>

                <a href="liste-rendez-vous.php" class="btn btn-principal">
                    Voir les rendez-vous
                </a>
            </section>


            <!-- Indicateurs -->
            <section class="section-indicateurs">

                <div class="titre-section-admin">
                    <div>
                        <h2>Vue d'ensemble</h2>
                        <p>Quelques indicateurs de votre clinique</p>
                    </div>
                </div>

                <div class="grille-indicateurs">

                    <article class="carte-indicateur">
                        <div class="indicateur-haut">
                            <span class="indicateur-icone icone-patients">♙</span>
                            <span class="indicateur-evolution">Total</span>
                        </div>

                        <p class="indicateur-libelle">Patients enregistrés</p>
                        <h3><?= $nbPatients ?></h3>
                        <a href="patients.php">Voir les patients →</a>
                    </article>


                    <article class="carte-indicateur">
                        <div class="indicateur-haut">
                            <span class="indicateur-icone icone-medecins">✚</span>
                            <span class="indicateur-evolution">Équipe</span>
                        </div>

                        <p class="indicateur-libelle">Médecins</p>
                        <h3><?= $nbMedecins ?></h3>
                        <a href="gestion-medecins.php">Voir les médecins →</a>
                    </article>


                    <article class="carte-indicateur">
                        <div class="indicateur-haut">
                            <span class="indicateur-icone icone-rendez-vous">▣</span>
                            <span class="indicateur-evolution">Aujourd'hui</span>
                        </div>

                        <p class="indicateur-libelle">Rendez-vous</p>
                        <h3><?= $nbAujourdhui ?></h3>
                        <a href="liste-rendez-vous.php?f_date=<?= e($aujourdhui) ?>">Voir les rendez-vous →</a>
                    </article>


                    <article class="carte-indicateur">
                        <div class="indicateur-haut">
                            <span class="indicateur-icone icone-attente">◷</span>
                            <span class="indicateur-evolution">À traiter</span>
                        </div>

                        <p class="indicateur-libelle">Demandes en attente</p>
                        <h3><?= $nbAttente ?></h3>
                        <a href="liste-rendez-vous.php?f_statut=En+attente">Consulter les demandes →</a>
                    </article>

                </div>

            </section>


            <!-- Rendez-vous récents -->
            <section class="section-activite">

                <div class="titre-section-admin">
                    <div>
                        <h2>Rendez-vous récents</h2>
                        <p>Les derniers rendez-vous enregistrés</p>
                    </div>

                    <a href="liste-rendez-vous.php" class="lien-section">
                        Voir tout →
                    </a>
                </div>


                <div class="panneau tableau-admin">

                    <div class="tableau-defilant">
                        <table>
                            <thead>
                                <tr>
                                    <th>Patient</th>
                                    <th>Médecin</th>
                                    <th>Date</th>
                                    <th>Heure</th>
                                    <th>Statut</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (!$recents): ?>
                                    <tr><td colspan="5">Aucun rendez-vous enregistré pour le moment.</td></tr>
                                <?php endif; ?>

                                <?php foreach ($recents as $i => $r): ?>
                                    <?php $initiales = mb_strtoupper(mb_substr($r['patient_prenom'], 0, 1) . mb_substr($r['patient_nom'], 0, 1)); ?>
                                    <tr>
                                        <td>
                                            <div class="patient-tableau">
                                                <span class="avatar-patient <?= $avatars[$i % count($avatars)] ?>"><?= e($initiales) ?></span>
                                                <span><?= e($r['patient_prenom'] . ' ' . $r['patient_nom']) ?></span>
                                            </div>
                                        </td>
                                        <td>Dr <?= e($r['medecin_prenom'] . ' ' . $r['medecin_nom']) ?></td>
                                        <td><?= e(date('d/m/Y', strtotime($r['rdv_date']))) ?></td>
                                        <td><?= e(substr($r['rdv_heure_debut'], 0, 5)) ?></td>
                                        <td><span class="badge <?= $classesBadge[$r['rdv_statut']] ?>"><?= e($r['rdv_statut']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                </div>

            </section>


            <!-- Raccourcis -->
            <section class="section-raccourcis">

                <div class="titre-section-admin">
                    <div>
                        <h2>Accès rapide</h2>
                        <p>Accédez directement aux différentes fonctionnalités</p>
                    </div>
                </div>


                <div class="grille-raccourcis">

                    <a href="patients.php" class="carte-raccourci">
                        <span class="raccourci-icone">♙</span>
                        <div>
                            <h3>Gestion des patients</h3>
                            <p>Consulter et gérer les patients enregistrés.</p>
                        </div>
                        <span class="raccourci-fleche">→</span>
                    </a>


                    <a href="statistiques.php" class="carte-raccourci">
                        <span class="raccourci-icone raccourci-violet">▥</span>
                        <div>
                            <h3>Statistiques</h3>
                            <p>Consulter les données et l'activité de la clinique.</p>
                        </div>
                        <span class="raccourci-fleche">→</span>
                    </a>


                    <a href="liste-rendez-vous.php" class="carte-raccourci">
                        <span class="raccourci-icone raccourci-orange">▣</span>
                        <div>
                            <h3>Liste des rendez-vous</h3>
                            <p>Consulter et suivre les demandes de rendez-vous.</p>
                        </div>
                        <span class="raccourci-fleche">→</span>
                    </a>


                    <a href="gestion-medecins.php" class="carte-raccourci">
                        <span class="raccourci-icone raccourci-vert">✚</span>
                        <div>
                            <h3>Gestion des médecins</h3>
                            <p>Consulter les informations des médecins.</p>
                        </div>
                        <span class="raccourci-fleche">→</span>
                    </a>

                </div>

            </section>

        </div>

    </main>

<?php require __DIR__ . '/../src/footer.php'; ?>