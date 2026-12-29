<?php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/PatientService.php';
require __DIR__ . '/../../src/MedecinService.php';
require __DIR__ . '/../../src/SalleService.php';
require __DIR__ . '/../../src/DemandeRendezVous.php';

function verif(string $titre, bool $ok): void
{
    echo ($ok ? '[OK] ' : '[ÉCHEC] ') . $titre . "\n";
}

function patient(string $prenom, string $nom = 'Test'): int
{
    return PatientService::ajouter(['patient_nom' => $nom, 'patient_postnom' => 'Essai', 'patient_prenom' => $prenom,
        'patient_sexe' => 'M', 'patient_telephone' => '+24384' . random_int(1000000, 9999999)]);
}

$pdo   = Database::getConnection();
$lundi = date('Y-m-d', strtotime('next monday'));
$du    = date('Y-m-d');
$au    = date('Y-m-d', strtotime('+1 year'));
$t30   = (int) $pdo->query('SELECT id_tranche FROM tranche_horaire WHERE tranche_minutes = 30')->fetchColumn();

$a = patient('A');
$b = patient('B');
$m = MedecinService::ajouter(['medecin_nom' => 'Test', 'medecin_postnom' => 'Essai',
    'medecin_prenom' => 'Dr', 'medecin_specialite' => 'Test']);
DisponibiliteService::ajouterHoraires('medecin', ['id_medecin' => $m, 'jours' => ['Lundi'],
    'heure_debut' => '08:00', 'heure_fin' => '14:00', 'valide_du' => $du, 'valide_au' => $au]);
$s = SalleService::ajouter(['salle_nom' => 'Salle test ' . random_int(1000, 9999), 'salle_equipement' => 'ECG']);
DisponibiliteService::ajouterHoraires('salle', ['id_salle' => $s, 'jours' => ['Lundi'],
    'heure_debut' => '08:00', 'heure_fin' => '17:00', 'valide_du' => $du, 'valide_au' => $au]);

try {
    // Le patient A est connecté ; le formulaire trafiqué prétend être B et un inconnu
    $r = DemandeRendezVous::soumettrePourPatient($a, [
        'id_patient' => $b, 'patient_nom' => 'Pirate', 'patient_telephone' => '+243000000000',
        'id_medecin' => $m, 'id_tranche' => $t30, 'rdv_date' => $lundi, 'rdv_heure_debut' => '09:00',
    ]);
    verif('La demande du patient A est acceptée', $r['id'] !== null);

    $rdv = $pdo->prepare('SELECT id_patient, rdv_statut FROM rendez_vous WHERE id_rdv = ?');
    $rdv->execute([$r['id']]);
    $ligne = $rdv->fetch();
    verif('Le rendez-vous est au nom de A, pas de B', (int) $ligne['id_patient'] === $a);
    verif('Son statut est « En attente »', $ligne['rdv_statut'] === 'En attente');

    $nb = $pdo->query("SELECT COUNT(*) FROM patient WHERE patient_nom = 'Pirate'")->fetchColumn();
    verif('Aucune fiche « Pirate » n’a été créée', (int) $nb === 0);

    $r2 = DemandeRendezVous::soumettrePourPatient($b, [
        'id_medecin' => $m, 'id_tranche' => $t30, 'rdv_date' => $lundi, 'rdv_heure_debut' => '09:00',
    ]);
    verif('Le même créneau est refusé à B', $r2['id'] === null && $r2['erreurs'] !== []);
    verif('Des créneaux sont proposés à B', count($r2['propositions']) > 0);

    $r3 = DemandeRendezVous::soumettrePourPatient($b, [
        'id_medecin' => $m, 'id_tranche' => $t30, 'rdv_date' => $lundi, 'rdv_heure_debut' => '10:00',
        'equipement_requis' => 'Scanner',
    ]);
    verif('Un équipement absent des salles est refusé', $r3['id'] === null);
} finally {
    $pdo->prepare('DELETE FROM rendez_vous WHERE id_patient IN (?, ?)')->execute([$a, $b]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient IN (?, ?)')->execute([$a, $b]);
    MedecinService::supprimer($m);
    SalleService::supprimer($s);
    echo "Nettoyé.\n";
}