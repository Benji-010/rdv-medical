<?php
if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance uniquement depuis le terminal.');
}

require __DIR__ . '/../../src/PatientService.php';
require __DIR__ . '/../../src/MedecinService.php';
require __DIR__ . '/../../src/SalleService.php';
require __DIR__ . '/../../src/RendezVousService.php';

function verif(string $titre, bool $ok): void
{
    echo ($ok ? '[OK] ' : '[ÉCHEC] ') . $titre . "\n";
}

function medecin(string $du, string $au): int
{
    $id = MedecinService::ajouter(['medecin_nom' => 'Test', 'medecin_postnom' => 'Essai',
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
    'patient_sexe' => 'M', 'patient_telephone' => '+24381' . random_int(1000000, 9999999)]);
$m  = medecin($du, $au);
$s1 = salle($du, $au);
$s2 = salle($du, $au);

try {
    // Rendez-vous existant : lundi 09:00 à 10:00
    $id = RendezVousService::creer(['id_patient' => $patient, 'id_medecin' => $m, 'id_salle' => $s1,
        'id_tranche' => $t60, 'rdv_date' => $lundi, 'rdv_heure_debut' => '09:00'], 'Confirmé');

    $libres = RendezVousService::creneauxLibres($m, $s1, $t30, $lundi);
    echo 'Créneaux libres (30 min) : ' . implode(', ', $libres) . "\n";
    verif('08:00 est libre', in_array('08:00', $libres, true));
    verif('09:00 et 09:30 sont pris', !in_array('09:00', $libres, true) && !in_array('09:30', $libres, true));
    verif('10:00 est libre', in_array('10:00', $libres, true));
    verif('13:30 est libre (fin à 14:00)', in_array('13:30', $libres, true));
    verif('14:00 n’est pas proposé (hors horaires)', !in_array('14:00', $libres, true));

    $libres60 = RendezVousService::creneauxLibres($m, $s1, $t60, $lundi);
    verif('Pour 1 h, 08:30 est refusé (il chevauche 09:00)', !in_array('08:30', $libres60, true));
    verif('Pour 1 h, 13:00 est libre, mais pas 13:30', in_array('13:00', $libres60, true) && !in_array('13:30', $libres60, true));

    $propositions = RendezVousService::alternatives(['id_medecin' => $m, 'id_salle' => $s1, 'id_tranche' => $t30,
        'rdv_date' => $lundi, 'rdv_heure_debut' => '09:00']);
    echo "Propositions après refus de 09:00 :\n";
    foreach ($propositions as $p) {
        echo "   {$p['date']} à {$p['heure']} ({$p['salle']})\n";
    }
    verif('Au moins une proposition', count($propositions) > 0);
    verif('Aucune proposition à 09:00 le jour demandé',
        !array_filter($propositions, fn($p) => $p['date'] === $lundi && $p['heure'] === '09:00'));
    verif('L’autre salle est aussi proposée', (bool) array_filter($propositions, fn($p) => $p['id_salle'] === $s2));

    RendezVousService::annuler($id);
    verif('Après annulation, 09:00 est de nouveau libre',
        in_array('09:00', RendezVousService::creneauxLibres($m, $s1, $t30, $lundi), true));
} finally {
    $pdo->prepare('DELETE FROM rendez_vous WHERE id_patient = ?')->execute([$patient]);
    $pdo->prepare('DELETE FROM patient WHERE id_patient = ?')->execute([$patient]);
    MedecinService::supprimer($m);
    SalleService::supprimer($s1);
    SalleService::supprimer($s2);
    echo "Nettoyé.\n";
}