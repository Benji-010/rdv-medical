<?php
require __DIR__ . '/../src/PatientService.php';
require __DIR__ . '/../src/MedecinService.php';
require __DIR__ . '/../src/SalleService.php';
require __DIR__ . '/../src/RendezVousService.php';

$pdo   = Database::getConnection();
$lundi = date('Y-m-d', strtotime('next monday'));
$du    = date('Y-m-d');
$au    = date('Y-m-d', strtotime('+1 year'));

function medecin(string $nom, string $du, string $au): int
{
    $id = MedecinService::ajouter(['medecin_nom' => $nom, 'medecin_postnom' => 'Test',
        'medecin_prenom' => 'Dr', 'medecin_specialite' => 'Test']);
    DisponibiliteService::ajouterHoraires('medecin', ['id_medecin' => $id, 'jours' => ['Lundi'],
        'heure_debut' => '08:00', 'heure_fin' => '14:00', 'valide_du' => $du, 'valide_au' => $au]);
    return $id;
}

function salle(string $nom, string $du, string $au): int
{
    $id = SalleService::ajouter(['salle_nom' => $nom, 'salle_equipement' => 'ECG']);
    DisponibiliteService::ajouterHoraires('salle', ['id_salle' => $id, 'jours' => ['Lundi'],
        'heure_debut' => '08:00', 'heure_fin' => '17:00', 'valide_du' => $du, 'valide_au' => $au]);
    return $id;
}

function cas(string $titre, bool $attenduOk, array $erreurs): void
{
    $reussi = ($erreurs === []) === $attenduOk;
    echo ($reussi ? '[OK] ' : '[ÉCHEC] ') . $titre;
    if ($erreurs) {
        echo ' : ' . implode(' | ', $erreurs);
    }
    echo '<br>';
}

$minutes30 = (int) $pdo->query('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = 30')->fetchColumn();
$minutes60 = (int) $pdo->query('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = 60')->fetchColumn();

$patient = PatientService::ajouter(['patient_nom' => 'Test', 'patient_postnom' => 'Essai', 'patient_prenom' => 'Pat',
    'patient_sexe' => 'M', 'patient_telephone' => '+24381' . random_int(1000000, 9999999)]);
$m1 = medecin('Test1', $du, $au);
$m2 = medecin('Test2', $du, $au);
$s1 = salle('Salle test ' . random_int(1000, 9999), $du, $au);
$s2 = salle('Salle test ' . random_int(1000, 9999), $du, $au);

try {
    // Rendez-vous existant : M1 + S1, lundi 09:00 à 10:00
    $pdo->prepare("INSERT INTO rendez_vous (rdv_date, rdv_heure_debut, rdv_heure_fin, rdv_statut,
                       id_patient, id_medecin, id_salle, id_tranche)
                   VALUES (?, '09:00:00', '10:00:00', 'Confirmé', ?, ?, ?, ?)")
        ->execute([$lundi, $patient, $m1, $s1, $minutes60]);

    DisponibiliteService::ajouterAbsence('salle', ['id_salle' => $s2, 'date_debut' => $lundi, 'date_fin' => $lundi,
        'heure_debut' => '12:00', 'heure_fin' => '13:00', 'motif' => 'Maintenance']);
    DisponibiliteService::ajouterAbsence('medecin', ['id_medecin' => $m2, 'date_debut' => $lundi, 'date_fin' => $lundi,
        'heure_debut' => '11:00', 'heure_fin' => '12:00', 'motif' => 'Réunion médicale']);

    $essai = fn(int $m, int $s, string $h) => RendezVousService::verifier([
        'id_patient' => $patient, 'id_medecin' => $m, 'id_salle' => $s, 'id_tranche' => $minutes30,
        'rdv_date' => $lundi, 'rdv_heure_debut' => $h]);

    cas('Test 1 : médecin libre et salle libre, accepté', true, $essai($m1, $s2, '10:00'));
    cas('Test 2 : médecin déjà occupé, refusé', false, $essai($m1, $s2, '09:30'));
    cas('Salle déjà occupée, refusé', false, $essai($m2, $s1, '09:30'));
    cas('Test 4 : même salle à une autre heure, accepté', true, $essai($m2, $s1, '10:00'));
    cas('Test 5 : salle en maintenance, refusé', false, $essai($m1, $s2, '12:15'));
    cas('Médecin en réunion, refusé', false, $essai($m2, $s1, '11:15'));
    cas('Test 6 : chevauchement partiel, refusé', false, $essai($m1, $s2, '09:45'));
    cas('Hors des horaires du médecin, refusé', false, $essai($m1, $s1, '15:00'));
} finally {
    $pdo->prepare('DELETE FROM rendez_vous WHERE id_patient = ?')->execute([$patient]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient = ?')->execute([$patient]);
    foreach ([$m1, $m2] as $id) {
        MedecinService::supprimer($id);
    }
    foreach ([$s1, $s2] as $id) {
        SalleService::supprimer($id);
    }
    echo 'Nettoyé.';
}