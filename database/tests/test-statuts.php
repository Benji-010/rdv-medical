<?php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/PatientService.php';
require __DIR__ . '/../../src/MedecinService.php';
require __DIR__ . '/../../src/SalleService.php';
require __DIR__ . '/../../src/RendezVousService.php';

function essai(string $titre, bool $attendu, callable $action): void
{
    $message = '';
    try {
        $action();
        $reussi = true;
    } catch (RuntimeException $e) {
        $reussi = false;
        $message = $e->getMessage();
    }
    echo (($reussi === $attendu) ? '[OK] ' : '[ÉCHEC] ') . $titre . ($message !== '' ? " : $message" : '') . "\n";
}

$pdo   = Database::getConnection();
$lundi = date('Y-m-d', strtotime('next monday'));
$du    = date('Y-m-d');
$au    = date('Y-m-d', strtotime('+1 year'));
$tranche = (int) $pdo->query('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = 30')->fetchColumn();

$patient = PatientService::ajouter(['patient_nom' => 'Test', 'patient_postnom' => 'Essai', 'patient_prenom' => 'Pat',
    'patient_sexe' => 'M', 'patient_telephone' => '+24381' . random_int(1000000, 9999999)]);
$medecin = MedecinService::ajouter(['medecin_nom' => 'Test', 'medecin_postnom' => 'Essai',
    'medecin_prenom' => 'Dr', 'medecin_specialite' => 'Test']);
DisponibiliteService::ajouterHoraires('medecin', ['id_medecin' => $medecin, 'jours' => ['Lundi'],
    'heure_debut' => '08:00', 'heure_fin' => '14:00', 'valide_du' => $du, 'valide_au' => $au]);
$salle = SalleService::ajouter(['salle_nom' => 'Salle test ' . random_int(1000, 9999), 'salle_equipement' => 'ECG']);
DisponibiliteService::ajouterHoraires('salle', ['id_salle' => $salle, 'jours' => ['Lundi'],
    'heure_debut' => '08:00', 'heure_fin' => '17:00', 'valide_du' => $du, 'valide_au' => $au]);

$demande = fn(string $h) => ['id_patient' => $patient, 'id_medecin' => $medecin, 'id_salle' => $salle,
    'id_tranche' => $tranche, 'rdv_date' => $lundi, 'rdv_heure_debut' => $h];
$statut = fn(int $id) => RendezVousService::trouver($id)['rdv_statut'];

try {
    $id  = RendezVousService::creer($demande('09:00'));
    $id2 = RendezVousService::creer($demande('11:00'));
    echo 'Statut après création : ' . $statut($id) . " (attendu : En attente)\n";

    essai('Confirmer un rendez-vous en attente', true, fn() => RendezVousService::confirmer($id));
    echo 'Statut : ' . $statut($id) . " (attendu : Confirmé)\n";
    essai('Confirmer un rendez-vous déjà confirmé', false, fn() => RendezVousService::confirmer($id));

    essai('Reporter sur un créneau déjà pris', false,
        fn() => RendezVousService::reporter($id, ['rdv_date' => $lundi, 'rdv_heure_debut' => '11:00']));
    essai('Reporter sur un créneau libre', true,
        fn() => RendezVousService::reporter($id, ['rdv_date' => $lundi, 'rdv_heure_debut' => '12:00']));
    echo 'Statut : ' . $statut($id) . " (attendu : Reporté)\n";

    essai('Confirmer le rendez-vous reporté', true, fn() => RendezVousService::confirmer($id));
    essai('Annuler le rendez-vous', true, fn() => RendezVousService::annuler($id));
    echo 'Statut : ' . $statut($id) . " (attendu : Annulé)\n";
    essai('Annuler une seconde fois', false, fn() => RendezVousService::annuler($id));
    essai('Confirmer un rendez-vous annulé', false, fn() => RendezVousService::confirmer($id));
    essai('Reporter un rendez-vous annulé', false,
        fn() => RendezVousService::reporter($id, ['rdv_date' => $lundi, 'rdv_heure_debut' => '13:00']));
    essai('Le créneau annulé (12:00) est de nouveau libre', true, fn() => RendezVousService::creer($demande('12:00')));
} finally {
    $pdo->prepare('DELETE FROM rendez_vous WHERE id_patient = ?')->execute([$patient]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient = ?')->execute([$patient]);
    MedecinService::supprimer($medecin);
    SalleService::supprimer($salle);
    echo "Nettoyé.\n";
}