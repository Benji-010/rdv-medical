<?php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/PatientService.php';
require __DIR__ . '/../../src/RendezVousService.php';
require __DIR__ . '/../../src/RendezVousListe.php';

function verif(string $titre, bool $ok): void
{
    echo ($ok ? '[OK] ' : '[ÉCHEC] ') . $titre . "\n";
}

function refuse(callable $action): bool
{
    try {
        $action();
        return false;
    } catch (RuntimeException $e) {
        return true;
    }
}

function patient(string $prenom): int
{
    return PatientService::ajouter(['patient_nom' => 'Test', 'patient_postnom' => 'Essai', 'patient_prenom' => $prenom,
        'patient_sexe' => 'M', 'patient_telephone' => '+24383' . random_int(1000000, 9999999)]);
}

$pdo = Database::getConnection();
$m = (int) $pdo->query('SELECT MIN(id_medecin) FROM medecin')->fetchColumn();
$s = (int) $pdo->query('SELECT MIN(id_salle) FROM salle')->fetchColumn();
$t = (int) $pdo->query('SELECT MIN(id_tranche) FROM tranche_horaire')->fetchColumn();
if (!$m || !$s || !$t) {
    exit("Il faut au moins un médecin, une salle et les durées en base.\n");
}

function rdv(PDO $pdo, int $p, int $m, int $s, int $t, string $date): int
{
    $pdo->prepare("INSERT INTO rendez_vous (rdv_date, rdv_heure_debut, rdv_heure_fin, rdv_statut,
                       id_patient, id_medecin, id_salle, id_tranche)
                   VALUES (?, '09:00:00', '09:30:00', 'Confirmé', ?, ?, ?, ?)")
        ->execute([$date, $p, $m, $s, $t]);
    return (int) $pdo->lastInsertId();
}

$statut = fn(int $id) => RendezVousService::trouver($id)['rdv_statut'];

$a = patient('A');
$b = patient('B');

try {
    $futur  = rdv($pdo, $a, $m, $s, $t, date('Y-m-d', strtotime('+10 days')));
    $passe  = rdv($pdo, $a, $m, $s, $t, date('Y-m-d', strtotime('-10 days')));

    verif('Le patient A voit ses 2 rendez-vous', count(RendezVousListe::duPatient($a)) === 2);
    verif('Le patient B ne voit aucun rendez-vous', count(RendezVousListe::duPatient($b)) === 0);

    verif('B ne peut pas annuler le rendez-vous de A', refuse(fn() => RendezVousService::annulerPourPatient($futur, $b)));
    verif('Le rendez-vous de A est inchangé', $statut($futur) === 'Confirmé');

    verif('A ne peut pas annuler un rendez-vous déjà passé', refuse(fn() => RendezVousService::annulerPourPatient($passe, $a)));
    verif('A peut annuler son rendez-vous à venir', !refuse(fn() => RendezVousService::annulerPourPatient($futur, $a)));
    verif('Son statut est maintenant Annulé', $statut($futur) === 'Annulé');
    verif('A ne peut pas l’annuler une seconde fois', refuse(fn() => RendezVousService::annulerPourPatient($futur, $a)));
} finally {
    $pdo->prepare('DELETE FROM rendez_vous WHERE id_patient IN (?, ?)')->execute([$a, $b]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient IN (?, ?)')->execute([$a, $b]);
    echo "Nettoyé.\n";
}