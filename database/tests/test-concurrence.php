<?php
// À lancer depuis le terminal : php.exe database/tests/test-concurrence.php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/PatientService.php';
require __DIR__ . '/../../src/MedecinService.php';
require __DIR__ . '/../../src/SalleService.php';
require __DIR__ . '/../../src/RendezVousService.php';

// Mode ouvrier : tente de créer UN rendez-vous à l'heure de départ donnée
if (($argv[1] ?? '') === 'ouvrier') {
    $donnees = json_decode(base64_decode($argv[2]), true);
    $depart  = (float) $argv[3];
    while (microtime(true) < $depart) {
        usleep(500);
    }
    try {
        $id = RendezVousService::creer($donnees, 'En attente', 600);
        echo "ACCEPTE $id";
    } catch (RendezVousRefuse $e) {
        echo 'REFUSE ' . $e->getMessage();
    }
    exit;
}

// Lance toutes les demandes en parallèle, au même instant, et renvoie leurs résultats
function lancer(array $demandes): array
{
    $depart    = microtime(true) + 2;
    $processus = [];

    foreach ($demandes as $i => $d) {
        $p = proc_open(
            [PHP_BINARY, __FILE__, 'ouvrier', base64_encode(json_encode($d)), (string) $depart],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $tubes
        );
        $processus[$i] = [$p, $tubes];
    }

    $sorties = [];
    foreach ($processus as $i => [$p, $tubes]) {
        $sorties[$i] = trim(stream_get_contents($tubes[1]) . stream_get_contents($tubes[2]));
        fclose($tubes[1]);
        fclose($tubes[2]);
        proc_close($p);
    }
    return $sorties;
}

function verdict(string $titre, array $sorties): void
{
    $acceptes = count(array_filter($sorties, fn($s) => str_contains($s, 'ACCEPTE')));
    echo ($acceptes === 1 ? '[OK] ' : '[ÉCHEC] ') . "$titre : $acceptes accepté(s) sur " . count($sorties) . "\n";
    foreach ($sorties as $s) {
        echo "      $s\n";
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

function salle(string $nom, string $du, string $au): int
{
    $id = SalleService::ajouter(['salle_nom' => $nom, 'salle_equipement' => 'ECG']);
    DisponibiliteService::ajouterHoraires('salle', ['id_salle' => $id, 'jours' => ['Lundi'],
        'heure_debut' => '08:00', 'heure_fin' => '17:00', 'valide_du' => $du, 'valide_au' => $au]);
    return $id;
}

$pdo   = Database::getConnection();
$lundi = date('Y-m-d', strtotime('next monday'));
$du    = date('Y-m-d');
$au    = date('Y-m-d', strtotime('+1 year'));
$tranche = (int) $pdo->query('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = 30')->fetchColumn();

$patient = PatientService::ajouter(['patient_nom' => 'Test', 'patient_postnom' => 'Essai', 'patient_prenom' => 'Pat',
    'patient_sexe' => 'M', 'patient_telephone' => '+24381' . random_int(1000000, 9999999)]);
$m1 = medecin('Test1', $du, $au);
$m2 = medecin('Test2', $du, $au);
$s1 = salle('Salle test ' . random_int(1000, 9999), $du, $au);
$s2 = salle('Salle test ' . random_int(1000, 9999), $du, $au);

$demande = fn(int $m, int $s, string $h) => [
    'id_patient' => $patient, 'id_medecin' => $m, 'id_salle' => $s, 'id_tranche' => $tranche,
    'rdv_date' => $lundi, 'rdv_heure_debut' => $h,
];

try {
    // Test 7 : 5 réservations simultanées du même créneau (même médecin, même salle)
    verdict('Test 7, même créneau demandé 5 fois en même temps',
        lancer(array_fill(0, 5, $demande($m1, $s1, '09:00'))));

    // Test 3 : une seule salle libre, deux médecins différents qui la demandent en même temps
    verdict('Test 3, une seule salle pour 2 demandes simultanées',
        lancer([$demande($m1, $s2, '10:00'), $demande($m2, $s2, '10:00')]));

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM rendez_vous WHERE id_patient = ?');
    $stmt->execute([$patient]);
    echo 'Rendez-vous réellement enregistrés : ' . $stmt->fetchColumn() . " (attendu : 2)\n";
} finally {
    $pdo->prepare('DELETE FROM rendez_vous WHERE id_patient = ?')->execute([$patient]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient = ?')->execute([$patient]);
    foreach ([$m1, $m2] as $id) {
        MedecinService::supprimer($id);
    }
    foreach ([$s1, $s2] as $id) {
        SalleService::supprimer($id);
    }
    echo "Nettoyé.\n";
}