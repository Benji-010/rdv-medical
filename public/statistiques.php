<?php
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Statistiques.php';

Auth::exigerConnexion();

function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function heures(int $minutes): string
{
    return str_replace('.', ',', (string) round($minutes / 60, 1)) . ' h';
}

[$du, $au, $cle] = Statistiques::bornes($_GET['periode'] ?? 'annee');
$periodes = Statistiques::periodes();

$totalPeriode = Statistiques::totalRendezVous($du, $au);
$parStatut    = Statistiques::parStatut($du, $au);
$mois         = Statistiques::parMois(6);
$medecins     = Statistiques::chargeMedecins($du, $au);
$salles       = Statistiques::occupationSalles($du, $au);

// Axe du graphique : multiple de 4 pour avoir des graduations entières
$maxMois = max(array_column($mois, 'total'));
$axe     = max(4, (int) (ceil($maxMois / 4) * 4));

// Anneau de répartition des statuts
$couleurs = ['Confirmé' => 'var(--vert)', 'En attente' => 'var(--orange)', 'Reporté' => 'var(--bleu)',
             'Terminé' => '#8a97ab', 'Annulé' => 'var(--rouge)'];
$segments = [];
$cumul    = 0;
foreach ($couleurs as $statut => $couleur) {
    $part = $totalPeriode > 0 ? $parStatut[$statut] / $totalPeriode * 100 : 0;
    if ($part > 0) {
        $segments[] = $couleur . ' ' . round($cumul, 2) . '% ' . round($cumul + $part, 2) . '%';
        $cumul += $part;
    }
}
$degrade = $segments ? 'conic-gradient(' . implode(', ', $segments) . ')' : 'conic-gradient(var(--bordure) 0 100%)';

$maxMinutes = max(1, max(array_column($medecins ?: [['minutes' => 0]], 'minutes')));

$titrePage  = 'Statistiques';
$pageActive = 'statistiques';
$cssPage    = 'statistiques.css';
require __DIR__ . '/../src/header.php';
?>

<main id="contenu" class="administration">
    <div class="conteneur">

        <section class="entete-page-admin">
            <div>
                <span class="surtitre-admin">Analyse de l'activité</span>
                <h1>Statistiques de la clinique</h1>
                <p>Suivez les performances et l'évolution de l'activité de votre clinique.</p>
            </div>

            <form action="statistiques.php" method="get">
                <select class="periode-statistiques" name="periode" aria-label="Période des statistiques" onchange="this.form.submit()">
                    <?php foreach ($periodes as $valeur => $libelle): ?>
                        <option value="<?= e($valeur) ?>" <?= $valeur === $cle ? 'selected' : '' ?>><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </section>


        <!-- Indicateurs -->
        <section class="statistiques-indicateurs">

            <article class="statistique-carte">
                <div class="statistique-carte-haut">
                    <span class="statistique-icone bleu">♙</span>
                    <span class="statistique-label">Patients</span>
                </div>
                <h2><?= Statistiques::nombrePatients() ?></h2>
                <p>Total des patients enregistrés</p>
            </article>

            <article class="statistique-carte">
                <div class="statistique-carte-haut">
                    <span class="statistique-icone vert">▣</span>
                    <span class="statistique-label">Rendez-vous</span>
                </div>
                <h2><?= $totalPeriode ?></h2>
                <p>Rendez-vous sur la période</p>
                <span class="statistique-evolution"><?= e($periodes[$cle]) ?></span>
            </article>

            <article class="statistique-carte">
                <div class="statistique-carte-haut">
                    <span class="statistique-icone orange">◷</span>
                    <span class="statistique-label">En attente</span>
                </div>
                <h2><?= Statistiques::enAttente() ?></h2>
                <p>Demandes à traiter</p>
                <span class="statistique-attention">À examiner</span>
            </article>

            <article class="statistique-carte">
                <div class="statistique-carte-haut">
                    <span class="statistique-icone violet">✚</span>
                    <span class="statistique-label">Médecins</span>
                </div>
                <h2><?= Statistiques::nombreMedecins() ?></h2>
                <p>Médecins enregistrés</p>
                <span class="statistique-evolution">Équipe médicale</span>
            </article>

        </section>


        <!-- Graphiques -->
        <section class="section-graphiques">

            <div class="graphique-carte graphique-evolution">
                <div class="graphique-entete">
                    <div>
                        <h2>Évolution des rendez-vous</h2>
                        <p>Rendez-vous non annulés des 6 derniers mois</p>
                    </div>
                    <span class="legende-graphique">
                        <span></span> Rendez-vous
                    </span>
                </div>

                <div class="graphique-barres">
                    <div class="axe-graphique">
                        <span><?= $axe ?></span>
                        <span><?= $axe * 3 / 4 ?></span>
                        <span><?= $axe / 2 ?></span>
                        <span><?= $axe / 4 ?></span>
                        <span>0</span>
                    </div>

                    <div class="zone-barres">
                        <div class="ligne-guide"><span></span></div>
                        <div class="ligne-guide"><span></span></div>
                        <div class="ligne-guide"><span></span></div>
                        <div class="ligne-guide"><span></span></div>
                        <div class="ligne-guide"><span></span></div>

                        <div class="colonnes">
                            <?php foreach ($mois as $m): ?>
                                <div class="colonne-groupe">
                                    <div class="colonne" style="height: <?= round($m['total'] / $axe * 100) ?>%;"
                                         title="<?= (int) $m['total'] ?> rendez-vous"></div>
                                    <span><?= e($m['libelle']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>


            <div class="graphique-carte graphique-repartition">
                <div class="graphique-entete">
                    <div>
                        <h2>État des rendez-vous</h2>
                        <p>Répartition sur la période</p>
                    </div>
                </div>

                <div class="repartition-visuel">
                    <div class="anneau-statistique" style="background: <?= $degrade ?>;">
                        <div>
                            <strong><?= $totalPeriode ?></strong>
                            <span>Total</span>
                        </div>
                    </div>
                </div>

                <div class="legende-repartition">
                    <?php foreach ($couleurs as $statut => $couleur): ?>
                        <div>
                            <span class="pastille" style="background: <?= $couleur ?>;"></span>
                            <span><?= e($statut) ?></span>
                            <strong><?= $parStatut[$statut] ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </section>


        <!-- Charge de travail des médecins -->
        <section class="section-activite-medicale">

            <div class="titre-section-admin">
                <div>
                    <h2>Charge de travail des médecins</h2>
                    <p>Rendez-vous non annulés et heures planifiées (les 10 médecins les plus chargés)</p>
                </div>
            </div>

            <div class="tableau-statistiques">
                <div class="tableau-defilant">
                    <table>
                        <thead>
                            <tr>
                                <th>Médecin</th>
                                <th>Spécialité</th>
                                <th>Rendez-vous</th>
                                <th>Heures</th>
                                <th>Activité</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (!$medecins): ?>
                                <tr><td colspan="5">Aucun médecin enregistré.</td></tr>
                            <?php endif; ?>

                            <?php foreach ($medecins as $m): ?>
                                <tr>
                                    <td>Dr <?= e($m['medecin_prenom'] . ' ' . $m['medecin_nom']) ?></td>
                                    <td><?= e($m['medecin_specialite']) ?></td>
                                    <td><?= $m['nb'] ?></td>
                                    <td><?= e(heures($m['minutes'])) ?></td>
                                    <td>
                                        <div class="barre-activite">
                                            <span style="width: <?= round($m['minutes'] / $maxMinutes * 100) ?>%;"></span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </section>


        <!-- Occupation des salles -->
        <section class="section-activite-medicale">

            <div class="titre-section-admin">
                <div>
                    <h2>Taux d'occupation des salles</h2>
                    <p>Heures planifiées par rapport aux heures d'ouverture (les 10 salles les plus occupées)</p>
                </div>
            </div>

            <div class="tableau-statistiques">
                <div class="tableau-defilant">
                    <table>
                        <thead>
                            <tr>
                                <th>Salle</th>
                                <th>Équipement</th>
                                <th>Rendez-vous</th>
                                <th>Heures planifiées / ouverture</th>
                                <th>Taux</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (!$salles): ?>
                                <tr><td colspan="5">Aucune salle enregistrée.</td></tr>
                            <?php endif; ?>

                            <?php foreach ($salles as $s): ?>
                                <tr>
                                    <td><?= e($s['salle_nom']) ?></td>
                                    <td><?= e($s['salle_equipement'] ?? 'Aucun') ?></td>
                                    <td><?= $s['nb'] ?></td>
                                    <td><?= e(heures($s['minutes'])) ?> / <?= e(heures($s['ouverture'])) ?></td>
                                    <td>
                                        <div class="barre-activite">
                                            <span style="width: <?= $s['taux'] ?>%;"></span>
                                        </div>
                                        <?= $s['taux'] ?> %
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </section>


        <div class="note-administration">
            <span class="note-icone">ℹ</span>
            <p>
                <strong>À savoir :</strong>
                les rendez-vous annulés ne comptent ni dans la charge des médecins
                ni dans l'occupation des salles. Les heures d'ouverture viennent des
                horaires enregistrés dans la gestion des disponibilités.
            </p>
        </div>

    </div>
</main>

<?php require __DIR__ . '/../src/footer.php'; ?>