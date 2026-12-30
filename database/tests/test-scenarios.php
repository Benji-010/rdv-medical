<?php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/PatientService.php';
require __DIR__ . '/../../src/MedecinService.php';
require __DIR__ . '/../../src/SalleService.php';
require __DIR__ . '/../../src/RendezVousService.php';

// Tente un rendez-vous et compare le résultat à ce qui est attendu
function essai(string $titre, bool $attenduAccepte, callable $action): void
{
    try {
        $id = $action();
        echo ($attenduAccepte ? '[OK] ' : '[ÉCHEC] ') . "$titre : accepté (rendez-vous n° $id)\n";
    } catch (RendezVousRefuse $e) {
        echo ($attenduAccepte ? '[ÉCHEC] ' : '[OK] ') . "$titre : refusé\n";
        foreach ($e->erreurs() as $message) {
            echo "       - $message\n";
        }
    }
}

function medecin(string $nom, string $du, string $au): int
{
    $id = MedecinService::ajouter(['medecin_nom' => $nom, 'medecin_postnom' => 'Test',
        'medecin_prenom' => 'Dr', 'medecin_specialite' => 'Test']);
    DisponibiliteService::ajouterHoraires('medecin', ['id_medecin' => $id, 'jours' => ['Lundi'],
        'heure_debut' => '08:00', 'heure_fin' => '14:00', 'valide_du' => $du, 'valide_au' => $au]);
    return $id;
}

function salle(string $du, string $au): int
{
    $id = SalleService::ajouter(['salle_nom' => 'Salle test ' . random_int(1000, 9999), 'salle_equipement' => 'ECG']);
    DisponibiliteService::ajouterHoraires('salle', ['id_salle' => $id, 'jours' => ['Lundi'],
        'heure_debut' => '08:00', 'heure_fin' => '17:00', 'valide_du' => $du, 'valide_au' => $au]);
    return $id;
}

$pdo   = Database::getConnection();
$lundi = date('Y-m-d', strtotime('next monday'));
$du    = date('Y-m-d');
$au    = date('Y-m-d', strtotime('+1 year'));
$t30   = (int) $pdo->query('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = 30')->fetchColumn();
$t60   = (int) $pdo->query('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = 60')->fetchColumn();

$patient = PatientService::ajouter(['patient_nom' => 'Test', 'patient_postnom' => 'Essai', 'patient_prenom' => 'Pat',
    'patient_sexe' => 'M', 'patient_telephone' => '+24385' . random_int(1000000, 9999999)]);
$m1 = medecin('Test1', $du, $au);
$m2 = medecin('Test2', $du, $au);
$s1 = salle($du, $au);
$s2 = salle($du, $au);

$demande = fn(int $m, int $s, string $heure, int $t) => [
    'id_patient' => $patient, 'id_medecin' => $m, 'id_salle' => $s, 'id_tranche' => $t,
    'rdv_date' => $lundi, 'rdv_heure_debut' => $heure,
];

echo "Date des essais : lundi $lundi\n";
echo "Situation de départ : le médecin 1 et la salle 1 ont un rendez-vous de 09:00 à 10:00 ; la salle 2 est en maintenance de 12:00 à 13:00.\n\n";

try {
    RendezVousService::creer($demande($m1, $s1, '09:00', $t60), 'Confirmé');
    DisponibiliteService::ajouterAbsence('salle', ['id_salle' => $s2, 'date_debut' => $lundi, 'date_fin' => $lundi,
        'heure_debut' => '12:00', 'heure_fin' => '13:00', 'motif' => 'Maintenance']);

    essai('Test 1 : médecin libre et salle libre (médecin 2, salle 2, 09:00)', true,
        fn() => RendezVousService::creer($demande($m2, $s2, '09:00', $t30)));

    essai('Test 2 : médecin déjà occupé (médecin 1, salle 2 libre, 09:30)', false,
        fn() => RendezVousService::creer($demande($m1, $s2, '09:30', $t30)));

    essai('Test 4 : même salle à une heure différente (médecin 2, salle 1, 10:00)', true,
        fn() => RendezVousService::creer($demande($m2, $s1, '10:00', $t30)));

    essai('Test 5 : salle en maintenance (médecin 1, salle 2, 12:15)', false,
        fn() => RendezVousService::creer($demande($m1, $s2, '12:15', $t30)));

    essai('Test 6 : chevauchement partiel (médecin 1, salle 2, 09:45 à 10:15)', false,
        fn() => RendezVousService::creer($demande($m1, $s2, '09:45', $t30)));
} finally {
    $pdo->prepare('DELETE FROM rendez_vous WHERE id_patient = ?')->execute([$patient]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient = ?')->execute([$patient]);
    foreach ([$m1, $m2] as $id) {
        MedecinService::supprimer($id);
    }
    foreach ([$s1, $s2] as $id) {
        SalleService::supprimer($id);
    }
    echo "\nDonnées de test supprimées.\n\n";
}

echo "=== Tests 3 et 7 : réservations simultanées (5 et 2 processus en parallèle) ===\n";
passthru('"' . PHP_BINARY . '" "' . __DIR__ . '/test-concurrence.php"');